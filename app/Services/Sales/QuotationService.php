<?php

namespace App\Services\Sales;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationAcceptance;
use App\Models\QuotationLine;
use App\Models\TaxClass;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Access\AccessService;
use App\Services\Catalogue\SupersessionService;
use App\Services\Files\EvidenceService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Pricing\PricingService;
use App\Services\Stock\Qty;
use App\Services\Stock\StockService;
use App\Services\Workflow\Flow;
use App\Services\Workflow\WorkflowEngine;
use App\Support\SystemUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * M007 quotations.
 *  - Draft lines are priced from M013 (customer price → customer list → branch list → default) with floor check.
 *  - Discount vs reference price within the user's own quotations.discount limit needs no approval; beyond it,
 *    or any price below floor, goes through approval (levels by discount KES).
 *  - Sending freezes the version (snapshot + SHA-256). Lines never change after that; only their acceptance status.
 *  - Acceptance is per line with evidence; accepted lines become a sales order; the rest stay pending/deferred
 *    until accepted later, closed, declined or expired. Revising creates a new version and keeps the old one.
 */
class QuotationService
{
    public function __construct(
        private PricingService $pricing,
        private StockService $stock,
        private AccessService $access,
        private SupersessionService $chain,
        private WorkflowEngine $engine,
    ) {}

    public function create(array $header, User $by): Quotation
    {
        $customer = Customer::findOrFail($header['customer_id']);
        if ($customer->status === 'blocked') {
            throw ValidationException::withMessages(['customer_id' => "{$customer->name} is blocked: {$customer->status_reason}"]);
        }
        $warehouse = Warehouse::findOrFail($header['warehouse_id']);

        return DB::transaction(fn () => Quotation::create($this->headerData($header, $customer, $warehouse) + [
            'number' => DocumentNumber::next(config('sales.quotation.prefix', 'QTN')), 'version' => 1, 'status' => 'draft',
            'quote_date' => today(), 'currency' => 'KES', 'terms' => config('sales.quotation.default_terms'), 'created_by' => $by->id,
        ]));
    }

    /**
     * Save header + lines of a draft.
     * $lines: [{product_id, description?, quantity, unit_price?, discount_percent?, tax_class_id?, lead_time?, alternative_of?}]
     * (unit_price blank = reference price; alternative_of = line number this line is an alternative to)
     */
    public function update(Quotation $quote, array $header, array $lines, User $by): Quotation
    {
        $this->assertDraft($quote);
        $customer  = Customer::findOrFail($header['customer_id'] ?? $quote->customer_id);
        $warehouse = Warehouse::findOrFail($header['warehouse_id'] ?? $quote->warehouse_id);

        $products = Product::with(['taxClass', 'baseUnit'])->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $taxes    = TaxClass::all()->keyBy('id');
        $errors   = [];
        $rows     = [];

        foreach (array_values($lines) as $i => $line) {
            $p = $products->get($line['product_id'] ?? null);
            if (! $p) {
                $errors["lines.{$i}.product_id"] = 'Choose a product.';
                continue;
            }
            if (! $p->isSellable()) {
                $s = $this->chain->suggestion($p);
                $errors["lines.{$i}.product_id"] = "{$p->sku} is " . strtolower($p->statusLabel()) . '.' . (($s['sell'] ?? null) && ! $s['sell']->is($p) ? " Quote {$s['sell']->sku} instead." : '');
                continue;
            }
            $qty   = round((float) $line['quantity'], 4);
            $price = $this->pricing->resolve($p, $customer, $quote->branch_id, $qty);
            $unit  = filled($line['unit_price'] ?? null) ? round((float) $line['unit_price'], 4) : $price['reference_price'];
            if ($unit === null) {
                $errors["lines.{$i}.unit_price"] = "No price list price for {$p->sku} — enter a price.";
                continue;
            }
            $disc = round((float) ($line['discount_percent'] ?? 0), 2);
            $net  = round($unit * (1 - $disc / 100), 4);
            $tax  = $taxes->get($line['tax_class_id'] ?? null) ?? $p->taxClass;
            $available = $this->stock->availableQty($p, $warehouse->id);

            $rows[] = [
                'line_no' => $i + 1, 'product_id' => $p->id,
                'description' => filled($line['description'] ?? null) ? mb_substr($line['description'], 0, 255) : null,
                'quantity' => $qty, 'reference_price' => $price['reference_price'] ?? $unit,
                'price_source' => $price['reference_price'] !== null ? $price['source'] : 'manual',
                'unit_price' => $unit, 'discount_percent' => $disc, 'net_price' => $net,
                'floor_price' => $price['floor'], 'below_floor' => $price['floor'] !== null && $net + 0.00005 < $price['floor'],
                'tax_class_id' => $tax->id, 'tax_rate' => $tax->rate, 'line_total' => round($net * $qty, 2),
                'tax_amount' => round(round($net * $qty, 2) * (float) $tax->rate / 100, 2),
                'gross_total' => round(round($net * $qty, 2) + round(round($net * $qty, 2) * (float) $tax->rate / 100, 2), 2),
                'valid_until' => filled($line['valid_until'] ?? null) ? $line['valid_until'] : null,
                'available_at_quote' => $available,
                'lead_time' => filled($line['lead_time'] ?? null) ? mb_substr($line['lead_time'], 0, 60) : $this->defaultLeadTime($available, $qty),
                'alt' => filled($line['alternative_of'] ?? null) ? (int) $line['alternative_of'] : null,
            ];
        }
        foreach ($rows as $i => $r) {
            if ($r['alt'] !== null && ($r['alt'] === $r['line_no'] || $r['alt'] < 1 || $r['alt'] > count($rows))) {
                $errors["lines.{$i}.alternative_of"] = 'Pick another line number.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($quote, $header, $customer, $warehouse, $rows) {
            $quote->fill($this->headerData($header, $customer, $warehouse))->save();
            $quote->lines()->get()->each->delete();

            $ids = [];
            foreach ($rows as $r) {
                $alt = $r['alt'];
                unset($r['alt']);
                $ids[$r['line_no']] = [QuotationLine::create($r + ['quotation_id' => $quote->id, 'status' => 'pending'])->id, $alt];
            }
            foreach ($ids as [$id, $alt]) {
                if ($alt) {
                    QuotationLine::whereKey($id)->update(['alternative_of_id' => $ids[$alt][0]]);
                }
            }

            return $this->recalculate($quote);
        });
    }

    public function recalculate(Quotation $quote): Quotation
    {
        $lines = $quote->lines()->get();
        $main  = $lines->whereNull('alternative_of_id');   // alternatives are options, not in the totals
        $sub   = round((float) $main->sum('line_total'), 2);
        $tax   = round((float) $main->sum('tax_amount'), 2);   // BR07/X-02: lines sum exactly to the document

        $quote->forceFill([
            'subtotal' => $sub, 'tax_total' => $tax, 'total' => round($sub + $tax, 2),
            'discount_total' => round($lines->sum(fn (QuotationLine $l) => $l->discountValue()), 2),
            'below_floor' => $lines->contains('below_floor', true),
        ])->save();

        return $quote;
    }

    /* ============================ guards (workflow) ============================ */

    /** Why this draft needs price approval (null = the user may finalise it themselves). */
    public function approvalReason(Quotation $quote, User $user): ?string
    {
        if ($user->is_platform_admin) {
            return null;
        }
        if ($quote->below_floor) {
            return 'Some prices are below the floor price.';
        }
        $discount = (float) $quote->discount_total;
        if ($discount > 0 && ! $this->access->allows($user, 'quotations.discount', $discount)) {
            return 'Discount of KES ' . number_format($discount, 2) . ' is above your own discount limit.';
        }

        return null;
    }

    public function finaliseBlocker(Quotation $quote, User $user): ?string
    {
        return $this->basicBlocker($quote) ?? (($r = $this->approvalReason($quote, $user)) ? $r . ' Submit it for approval.' : null);
    }

    public function submitBlocker(Quotation $quote, User $user): ?string
    {
        return $this->basicBlocker($quote) ?? ($this->approvalReason($quote, $user) === null ? 'No approval needed — finalise it.' : null);
    }

    public function approveBlocker(Quotation $quote, User $user): ?string
    {
        if ($quote->below_floor && ! $user->is_platform_admin && Gate::forUser($user)->denies('pricing.below_floor')) {
            return 'Prices below the floor need someone with the "Sell below floor price" permission.';
        }

        return null;
    }

    public function approvalAmount(Quotation $quote): float
    {
        return (float) $quote->discount_total;
    }

    public function sendBlocker(Quotation $quote, User $user): ?string
    {
        if ($quote->valid_until->endOfDay()->isPast()) {
            return 'The validity date has passed — revise the quotation.';
        }

        return $quote->customer->status === 'blocked' ? "{$quote->customer->name} is blocked." : null;
    }

    private function basicBlocker(Quotation $quote): ?string
    {
        if (! $quote->lines()->exists()) {
            return 'Add at least one line.';
        }
        if ($quote->customer->status === 'blocked') {
            return "{$quote->customer->name} is blocked: {$quote->customer->status_reason}";
        }
        if ($quote->valid_until->lt(today())) {
            return 'The validity date is in the past.';
        }

        return null;
    }

    /* ============================ hooks ============================ */

    /** send → freeze the version exactly as the customer received it. */
    /** Workflow hook (send): freeze the sent version, then email it to the customer with the PDF. */
    public function onSent(Quotation $quote, User $user): void
    {
        $this->freeze($quote, $user);
        \App\Jobs\SendCustomerDocument::trigger('quotation_sent', $quote->id);
    }

    public function freeze(Quotation $quote, User $user): void
    {
        $quote->load(['lines.product:id,sku,name,oem_number', 'customer:id,code,name,kra_pin']);
        $snapshot = [
            'number' => $quote->number, 'version' => $quote->version, 'customer' => $quote->customer->only(['id', 'code', 'name', 'kra_pin']),
            'quote_date' => $quote->quote_date->toDateString(), 'valid_until' => $quote->valid_until->toDateString(),
            'totals' => $quote->only(['subtotal', 'discount_total', 'tax_total', 'total']), 'terms' => $quote->terms, 'notes' => $quote->notes,
            'lines' => $quote->lines->map(fn (QuotationLine $l) => [
                'id' => $l->id, 'line_no' => $l->line_no, 'sku' => $l->product->sku, 'name' => $l->product->name, 'description' => $l->description,
                'quantity' => (string) $l->quantity, 'unit_price' => (string) $l->unit_price, 'discount_percent' => (string) $l->discount_percent,
                'net_price' => (string) $l->net_price, 'tax_rate' => (string) $l->tax_rate, 'line_total' => (string) $l->line_total,
                'tax_amount' => (string) $l->tax_amount, 'gross_total' => (string) $l->gross_total,
                'valid_until' => $l->validUntil()->toDateString(),
                'lead_time' => $l->lead_time, 'alternative_of_id' => $l->alternative_of_id,
            ])->all(),
        ];
        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $quote->forceFill(['snapshot' => $snapshot, 'snapshot_sha256' => hash('sha256', $json), 'sent_at' => now(), 'sent_by' => $user->id])->save();
    }

    /** close / decline / expire → the lines still open are closed (kept, never deleted). */
    public function closeRemaining(Quotation $quote, User $user, ?string $note = null, ?string $from = null, ?string $to = null, array $context = []): void
    {
        $status = ($to === 'expired' || ($context['reason'] ?? null) === 'expired') ? 'expired' : 'rejected';
        $ids = $quote->lines()->whereIn('status', ['pending', 'deferred'])->pluck('id');
        QuotationLine::whereIn('id', $ids)->update(['status' => $status, 'decided_at' => now(), 'decision_note' => $note ? mb_substr($note, 0, 255) : null]);
        // M027: lines the customer did not take are unmet demand.
        app(\App\Services\Crm\LostSaleService::class)->fromQuotationLines(QuotationLine::with('quotation.customer')->whereIn('id', $ids)->get(),
            $status === 'expired' ? 'quote_expired' : 'customer_declined', $user);
    }

    /* ============================ acceptance ============================ */

    /**
     * Record the customer's decision per line and create the sales order for the accepted lines.
     *
     * @param array<string, string> $decisions line id => accepted | deferred | rejected (lines not listed keep their status)
     * @param array{accepted_by_name:string, channel:string, reference?:?string, accepted_at?:?string, notes?:?string} $data
     * @param array{warehouse_id?:string, required_date?:?string, customer_reference?:?string, delivery_address?:?string, confirm?:bool} $order
     */
    public function accept(Quotation $quote, array $decisions, array $data, ?UploadedFile $evidence, array $order, User $by): QuotationAcceptance
    {
        // BR06: a retried submit (double click, network retry) returns the acceptance and order already made — never a second order.
        $key = filled($data['idempotency_key'] ?? null) ? mb_substr((string) $data['idempotency_key'], 0, 64) : null;
        if ($key && ($done = QuotationAcceptance::where('idempotency_key', $key)->first())) {
            if ($done->quotation_id !== $quote->id) {
                throw ValidationException::withMessages(['quotation' => 'This form was already used for another quotation. Reload the page.']);
            }

            return $done;
        }
        if (! $quote->isOpenForAcceptance()) {
            throw ValidationException::withMessages(['quotation' => $quote->valid_until->endOfDay()->isPast() ? 'This quotation has expired — revise it.' : 'Only sent quotations can be accepted.']);
        }
        if ($quote->customer->status === 'blocked') {
            throw ValidationException::withMessages(['quotation' => "{$quote->customer->name} is blocked: {$quote->customer->status_reason}"]);
        }

        $lines    = $quote->lines()->get()->keyBy('id');
        $accepted = collect($decisions)->filter(fn ($d) => $d === 'accepted')->keys();
        if ($accepted->isEmpty()) {
            throw ValidationException::withMessages(['decisions' => 'Tick at least one accepted line.']);
        }
        foreach ($decisions as $id => $d) {
            $line = $lines->get($id);
            if (! $line || ! in_array($d, ['accepted', 'deferred', 'rejected', 'pending'], true)) {
                throw ValidationException::withMessages(['decisions' => 'Unknown line.']);
            }
            if ($d !== $line->status && ! $line->isOpen()) {
                throw ValidationException::withMessages(['decisions' => "Line {$line->line_no} was already {$line->status}."]);
            }
            // BR16 rule for a line whose own validity ends: it can no longer be accepted; it must be re-quoted (revise).
            if ($d === 'accepted' && $line->isExpired()) {
                throw ValidationException::withMessages(['decisions' => "Line {$line->line_no} was valid until " . $line->validUntil()->format('d M Y') . ' and has expired. Revise the quotation to re-price it.']);
            }
        }
        // FR-08/BR07: acceptance is by line AND quantity — the customer may take fewer than quoted, never more.
        $quantities = [];
        foreach ($accepted as $id) {
            $line = $lines[$id];
            $want = $data['quantities'][$id] ?? null;
            $qty  = filled($want) ? round((float) $want, 4) : (float) $line->quantity;
            if ($qty <= 0 || $qty > (float) $line->quantity + 0.00005) {
                throw ValidationException::withMessages(["quantities.{$id}" => "Line {$line->line_no}: accept between 1 and " . Qty::show($line->quantity) . ' (the quantity quoted).']);
            }
            $quantities[$id] = min($qty, (float) $line->quantity);
        }
        // A line and its alternatives are either/or (group = the main line).
        $group  = fn (QuotationLine $l) => $l->alternative_of_id ?? $l->id;
        $chosen = $lines->filter(fn (QuotationLine $l) => $accepted->contains($l->id) || $l->status === 'accepted');
        if ($clash = $chosen->groupBy($group)->first(fn ($g) => $g->count() > 1)) {
            throw ValidationException::withMessages(['decisions' => 'Lines ' . $clash->pluck('line_no')->implode(' and ') . ' are alternatives — accept only one.']);
        }

        return DB::transaction(function () use ($quote, $decisions, $data, $evidence, $order, $by, $lines, $accepted, $group, $key, $quantities) {
            $acceptance = QuotationAcceptance::create([
                'quotation_id' => $quote->id, 'idempotency_key' => $key, 'accepted_by_name' => $data['accepted_by_name'], 'channel' => $data['channel'],
                'reference' => $data['reference'] ?? null, 'accepted_at' => $data['accepted_at'] ?? now(), 'notes' => $data['notes'] ?? null,
                'recorded_by' => $by->id,
            ]);
            if ($evidence) {
                $file = app(EvidenceService::class)->store($evidence, 'quotation_acceptance', $acceptance, $by);
                $acceptance->forceFill(['evidence_file_id' => $file->id])->save();
            }

            foreach ($decisions as $id => $d) {
                $line = $lines[$id];
                if ($d === $line->status || $d === 'pending') {
                    continue;
                }
                $part = $d === 'accepted' && $quantities[$id] + 0.00005 < (float) $line->quantity;
                $line->forceFill(['status' => $d, 'decided_at' => now(), 'acceptance_id' => $d === 'accepted' ? $acceptance->id : $line->acceptance_id,
                                  'accepted_quantity' => $d === 'accepted' ? $quantities[$id] : null,
                                  'decision_note' => $d === 'deferred' ? 'Deferred by customer'
                                      : ($d === 'rejected' ? 'Not taken' : ($part ? 'Took ' . Qty::show($quantities[$id]) . ' of ' . Qty::show($line->quantity) : null))])->save();
            }

            // Alternatives of accepted lines are no longer needed.
            $acceptedLines = QuotationLine::whereIn('id', $accepted)->get();
            $groups = $acceptedLines->map($group)->all();
            QuotationLine::where('quotation_id', $quote->id)->whereIn('status', ['pending', 'deferred'])
                ->where(fn ($q) => $q->whereIn('id', $groups)->orWhereIn('alternative_of_id', $groups))
                ->update(['status' => 'rejected', 'decided_at' => now(), 'decision_note' => 'Alternative accepted instead']);

            $stillOpen = QuotationLine::where('quotation_id', $quote->id)->whereIn('status', ['pending', 'deferred'])->exists();
            $this->engine->apply($quote, 'quotation', $stillOpen ? 'accept_partial' : 'accept', $by,
                $acceptedLines->count() . ' of ' . $lines->count() . ' line(s) accepted by ' . $data['accepted_by_name'] . ' (' . config("sales.quotation.acceptance_channels.{$data['channel']}", $data['channel']) . ')');

            $salesOrder = app(SalesOrderService::class)->createFromAcceptance($quote->refresh(), $acceptance, $acceptedLines, $order, $by);
            $acceptance->forceFill(['sales_order_id' => $salesOrder->id])->save();

            // M027: lines marked "not taken" now, and the part of a line the customer did not take; M012: the linked lead is won.
            $lost = app(\App\Services\Crm\LostSaleService::class);
            $lost->fromQuotationLines(
                QuotationLine::with('quotation.customer')->whereIn('id', collect($decisions)->filter(fn ($d) => $d === 'rejected')->keys())->get(), 'customer_declined', $by);
            $lost->fromShortAcceptance($acceptedLines->filter(fn (QuotationLine $l) => (float) $l->accepted_quantity + 0.00005 < (float) $l->quantity), $by);

            // J03: the lines still open are tracked to a decision before the quotation expires.
            if ($stillOpen) {
                $this->followUpOpenLines($quote, $by);
            }
            app(\App\Services\Crm\LeadService::class)->quotationAccepted($quote->lead_id, $by, $quote->reference());

            audit('quotation.accepted', "{$quote->reference()}: {$acceptedLines->count()} line(s) accepted → {$salesOrder->number}", $quote, [], [],
                ['acceptance_id' => $acceptance->id, 'lines' => $acceptedLines->pluck('line_no')->all(), 'order_id' => $salesOrder->id, 'customer_id' => $quote->customer_id]);

            return $acceptance;
        });
    }

    /** J03: one follow-up task for the open (pending / deferred) lines left after a partial acceptance. */
    public function followUpOpenLines(Quotation $quote, User $by): void
    {
        $open = $quote->lines()->whereIn('status', ['pending', 'deferred'])->orderBy('line_no')->get();
        if ($open->isEmpty()) {
            return;
        }
        $due = $quote->valid_until->copy()->subDays(2);
        Flow::task([
            'type' => 'quote_open_lines', 'unique' => true, 'priority' => 'normal',
            'title' => "{$quote->reference()}: {$open->count()} line(s) still awaiting the customer's decision",
            'body'  => $open->map(fn (QuotationLine $l) => "#{$l->line_no} " . ($l->product?->sku ?? '') . ' ' . QuotationLine::STATUSES[$l->status][0]
                        . ' · valid until ' . $l->validUntil()->format('d M'))->implode("\n"),
            'subject' => $quote, 'url' => route('quotations.show', $quote), 'assignee_id' => $quote->created_by,
            'assignee_permission' => $quote->created_by ? null : 'quotations.create', 'branch_id' => $quote->branch_id,
            'due_at' => $due->isPast() ? now()->addHours(4) : $due->setTime(10, 0),
        ], $by);
    }

    /* ============================ versions ============================ */

    /** New draft version (same number, version + 1) with the same lines; the old version is kept as "Revised". */
    public function revise(Quotation $quote, User $by, ?string $note = null): Quotation
    {
        if (Quotation::where('number', $quote->number)->where('version', '>', $quote->version)->exists()) {
            throw ValidationException::withMessages(['quotation' => 'A newer version exists — revise that one.']);
        }

        return DB::transaction(function () use ($quote, $by, $note) {
            $this->engine->apply($quote, 'quotation', 'revise', $by, $note ?: 'New version created');

            $new = $quote->replicate(['status', 'snapshot', 'snapshot_sha256', 'sent_at', 'sent_by', 'created_at', 'updated_at']);
            $new->fill([
                'version' => $quote->version + 1, 'previous_id' => $quote->id, 'status' => 'draft', 'quote_date' => today(),
                'valid_until' => today()->addDays((int) config('sales.quotation.validity_days', 14)), 'created_by' => $by->id,
            ])->save();

            $map = [];
            foreach ($quote->lines()->get() as $l) {
                $copy = $l->replicate(['status', 'acceptance_id', 'decided_at', 'decision_note', 'alternative_of_id', 'accepted_quantity', 'valid_until', 'created_at', 'updated_at']);
                $copy->fill(['quotation_id' => $new->id, 'status' => 'pending'])->save();
                $map[$l->id] = [$copy->id, $l->alternative_of_id];
            }
            foreach ($map as [$id, $alt]) {
                if ($alt && isset($map[$alt])) {
                    QuotationLine::whereKey($id)->update(['alternative_of_id' => $map[$alt][0]]);
                }
            }
            Flow::event('quotation.revised', $new, ['previous_id' => $quote->id, 'version' => $new->version]);

            return $this->recalculate($new);
        });
    }

    /* ============================ scheduled ============================ */

    /** Expire quotations past validity; partly accepted ones are closed with their open lines marked expired. */
    public function expireDue(): int
    {
        $count = 0;
        $system = SystemUser::get();
        Quotation::whereIn('status', ['approved', 'sent', 'pending_approval', 'partially_accepted'])->whereDate('valid_until', '<', today())
            ->orderBy('valid_until')->limit(500)->get()
            ->each(function (Quotation $q) use ($system, &$count) {
                try {
                    $q->status === 'partially_accepted'
                        ? $this->engine->apply($q, 'quotation', 'close', $system, 'Validity ended', ['reason' => 'expired'])
                        : $this->engine->apply($q, 'quotation', 'expire', $system, 'Validity ended');
                    $count++;
                } catch (\Throwable $e) {
                    report($e);
                }
            });

        // BR07: open lines with their own, shorter validity expire on their own date; the unmet demand is kept as a lost sale.
        $lines = QuotationLine::with('quotation.customer')->whereIn('status', ['pending', 'deferred'])
            ->whereNotNull('valid_until')->whereDate('valid_until', '<', today())->limit(1000)->get();
        foreach ($lines as $l) {
            $l->forceFill(['status' => 'expired', 'decided_at' => now(), 'decision_note' => 'Line validity ended ' . $l->valid_until->format('d M Y')])->save();
        }
        if ($lines->isNotEmpty()) {
            app(\App\Services\Crm\LostSaleService::class)->fromQuotationLines($lines, 'quote_expired', $system);
            foreach ($lines->groupBy('quotation_id') as $group) {
                $q = $group->first()->quotation;
                audit('quotation.lines_expired', "{$q->reference()}: line(s) " . $group->pluck('line_no')->implode(', ') . ' expired', $q, [], [], ['lines' => $group->pluck('id')->all()]);
                // nothing left open on a partly accepted quote → close it
                if ($q->status === 'partially_accepted' && ! $q->lines()->whereIn('status', ['pending', 'deferred'])->exists()) {
                    try { $this->engine->apply($q, 'quotation', 'close', $system, 'All open lines expired', ['reason' => 'expired']); } catch (\Throwable $e) { report($e); }
                }
            }
        }

        return $count;
    }

    /** J03: every quote line still waiting for the customer, oldest validity first. */
    public function openLines(?string $branchId = null): Collection
    {
        return QuotationLine::with(['quotation:id,number,version,customer_id,branch_id,valid_until,status,created_by', 'quotation.customer:id,name', 'quotation.creator:id,first_name,last_name', 'product:id,sku,name'])
            ->whereIn('status', ['pending', 'deferred'])
            ->whereHas('quotation', fn ($q) => $q->whereIn('status', ['sent', 'approved', 'partially_accepted'])->when($branchId, fn ($q) => $q->where('branch_id', $branchId)))
            ->get()->sortBy(fn (QuotationLine $l) => $l->validUntil()->timestamp)->values();
    }

    /* ============================ helpers ============================ */

    /** Live price + stock for the line editor. */
    public function lookup(Product $product, ?Customer $customer, string $branchId, string $warehouseId, float $qty): array
    {
        $price = $this->pricing->resolve($product, $customer, $branchId, $qty);
        $available = $this->stock->availableQty($product, $warehouseId);

        return $price + [
            'available' => $available, 'lead_time' => $this->defaultLeadTime($available, $qty),
            'unit' => $product->baseUnit?->code, 'sellable' => $product->isSellable(), 'tax_class_id' => $product->tax_class_id,
        ];
    }

    private function defaultLeadTime(float $available, float $qty): string
    {
        return $available + 0.00005 >= $qty ? 'Ex-stock' : ($available > 0 ? Qty::show($available) . ' ex-stock, balance to order' : 'To order');
    }

    private function headerData(array $h, Customer $customer, Warehouse $warehouse): array
    {
        $validity = (int) config('sales.quotation.validity_days', 14);

        return [
            'customer_id' => $customer->id, 'vehicle_id' => $h['vehicle_id'] ?? null,
            'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id,
            'price_list_id' => $customer->price_list_id ?? collect($this->pricing->candidateLists($customer, $warehouse->branch_id))->first()?->id,
            'valid_until' => $h['valid_until'] ?? today()->addDays($validity)->toDateString(),
            'customer_reference' => $h['customer_reference'] ?? null, 'contact_name' => $h['contact_name'] ?? null,
            'terms' => array_key_exists('terms', $h) ? $h['terms'] : config('sales.quotation.default_terms'),
            'notes' => $h['notes'] ?? null, 'internal_notes' => $h['internal_notes'] ?? null,
        ] + (array_key_exists('lead_id', $h) && $h['lead_id'] ? ['lead_id' => $h['lead_id']] : []);   // M012 link kept once set
    }

    private function assertDraft(Quotation $quote): void
    {
        if (! $quote->isEditable()) {
            throw ValidationException::withMessages(['quotation' => "{$quote->reference()} is " . strtolower(config("workflows.definitions.quotation.states.{$quote->status}.label", $quote->status)) . ' and can no longer be edited. Revise it to change prices or lines.']);
        }
    }
}
