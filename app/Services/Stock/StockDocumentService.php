<?php

namespace App\Services\Stock;

use App\Models\Bin;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\StockDocument;
use App\Models\StockDocumentLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Access\AccessService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Workflow\Flow;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Lifecycle of stock operation documents (config/stock_documents.php) and how each turns into ledger lines.
 *
 *   opening     +qty available at entered cost                       (approve)
 *   receipt     +qty available|quarantine at LPO/entered cost        (post)      updates LPO received quantities
 *   adjustment  ±qty in a state, or state A → state B                (approve)   value ceiling: stock.adjust_approve
 *   issue       −qty available at average cost                       (post)
 *   transfer    dispatch: −available at source, +in_transit at destination; receive: −in_transit, +available
 *   count       counted − frozen system qty → count_gain / count_loss (approve)
 */
class StockDocumentService
{
    public function __construct(
        private StockLedger $ledger,
        private AccessService $access,
        private PurchaseOrderService $orders,
    ) {}

    /** Can this user approve this document right now (type, status, permission, maker-checker)? */
    public function canApprove(StockDocument $doc, User $by): bool
    {
        $permission = $doc->typeConfig()['permissions']['approve'] ?? null;
        if (! $permission || ! Gate::forUser($by)->allows($permission)) {
            return false;
        }
        if ($by->is_platform_admin) {
            return in_array($doc->status, ['draft', 'counting', 'submitted'], true)
                && ($doc->status !== 'draft' || $doc->type !== 'count');   // a count must be started first
        }

        return $doc->status === 'submitted' && ! in_array($by->id, array_filter([$doc->created_by, $doc->submitted_by]), true);
    }

    /* ============================ Create ============================ */

    public function create(string $type, array $header, User $by): StockDocument
    {
        $cfg = config("stock_documents.types.{$type}") ?? throw ValidationException::withMessages(['type' => 'Unknown document type.']);
        if ($type === 'opening' && ! config('inventory.opening_stock_enabled')) {
            throw ValidationException::withMessages(['type' => 'Opening stock is closed (go-live done). Use a receipt or an adjustment.']);
        }

        $warehouse = Warehouse::where('is_active', true)->findOrFail($header['warehouse_id']);
        $data = [
            'type'          => $type,
            'status'        => 'draft',
            'warehouse_id'  => $warehouse->id,
            'document_date' => $header['document_date'] ?? now()->toDateString(),
            'reference'     => $header['reference'] ?? null,
            'reason'        => $header['reason'] ?? null,
            'notes'         => $header['notes'] ?? null,
            'created_by'    => $by->id,
        ];

        if ($type === 'transfer') {
            $to = Warehouse::where('is_active', true)->findOrFail($header['to_warehouse_id'] ?? null);
            if ($to->is($warehouse)) {
                throw ValidationException::withMessages(['to_warehouse_id' => 'Choose a different destination warehouse.']);
            }
            $data['to_warehouse_id'] = $to->id;
        }
        if ($type === 'receipt') {
            $data['supplier_id']   = $header['supplier_id'];
            $data['exchange_rate'] = 1;
            if (! Gate::forUser($by)->allows('stock.receive_without_po') || ! config('inventory.receipt_without_po_allowed')) {
                throw ValidationException::withMessages(['supplier_id' => 'Receiving without an LPO is not allowed for you. Open the approved LPO and choose "Receive goods".']);
            }
            if (blank($data['reason'] ?? null) && blank($data['notes'])) {
                throw ValidationException::withMessages(['notes' => 'Say why these goods are received without an LPO.']);
            }
        }
        if ($type === 'count') {
            $data['blind'] = (bool) ($header['blind'] ?? false);
        }

        return DB::transaction(fn () => StockDocument::create($data + ['number' => DocumentNumber::next($cfg['prefix'])]));
    }

    /** GRN pre-filled with everything still outstanding on an approved LPO. */
    public function createReceiptFromOrder(PurchaseOrder $po, User $by): StockDocument
    {
        if (! $po->isReceivable()) {
            throw ValidationException::withMessages(['po' => "{$po->number} is not approved for receiving."]);
        }
        if ($draft = $po->receipts()->where('status', 'draft')->first()) {
            return $draft; // continue the open one instead of creating a second
        }

        return DB::transaction(function () use ($po, $by) {
            $doc = StockDocument::create([
                'type' => 'receipt', 'status' => 'draft', 'number' => DocumentNumber::next('GRN'),
                'warehouse_id' => $po->warehouse_id, 'supplier_id' => $po->supplier_id, 'purchase_order_id' => $po->id,
                'exchange_rate' => $po->exchange_rate, 'document_date' => now()->toDateString(), 'created_by' => $by->id,
            ]);

            $n = 0;
            foreach ($po->lines()->with('product')->get() as $line) {
                if ($line->outstanding() <= 0) {
                    continue;
                }
                StockDocumentLine::create([
                    'stock_document_id'      => $doc->id,
                    'line_no'                => ++$n,
                    'product_id'             => $line->product_id,
                    'purchase_order_line_id' => $line->id,
                    'state'                  => 'available',
                    'quantity'               => $line->outstanding(),
                    'unit_cost'              => round($line->netUnitPrice() * (float) $po->exchange_rate, 4),
                ]);
            }

            return $doc;
        });
    }

    /* ============================ Lines ============================ */

    /**
     * Replace the lines of an editable document.
     * Row keys: product_id, bin_id, to_bin_id, lot, state, from_state, mode (adjustment: increase|decrease|status),
     *           quantity, unit_cost, purchase_order_line_id, notes
     */
    public function saveLines(StockDocument $doc, array $rows, User $by): void
    {
        $this->assertStatus($doc, ['draft'], 'edited');
        if ($doc->type === 'count') {
            throw ValidationException::withMessages(['lines' => 'Use the count sheet to record counted quantities.']);
        }

        $rows   = array_values(array_filter($rows, fn ($r) => filled($r['product_id'] ?? null) || filled($r['quantity'] ?? null)));
        $lines  = [];
        $errors = [];
        $ctx    = $this->context($doc, array_column($rows, 'product_id'));

        foreach ($rows as $i => $row) {
            try {
                $lines[] = $this->normaliseLine($doc, $row, $ctx) + ['line_no' => $i + 1];
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $errors["lines.{$i}.{$field}"] = 'Line ' . ($i + 1) . ': ' . $messages[0];
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($doc, $lines) {
            $doc->lines()->get()->each->delete();
            foreach ($lines as $line) {
                StockDocumentLine::create($line + ['stock_document_id' => $doc->id]);
            }
            $doc->touch();
        });
    }

    /** Count sheet: counted quantities for existing lines (by id) and "found" lines not on the sheet. */
    public function saveCounts(StockDocument $doc, array $counted, array $found, User $by): void
    {
        $this->assertType($doc, 'count');
        $this->assertStatus($doc, ['counting'], 'counted');

        $ctx    = $this->context($doc, array_column($found, 'product_id'));
        $errors = [];
        $new    = [];
        foreach (array_values(array_filter($found, fn ($r) => filled($r['product_id'] ?? null))) as $i => $row) {
            try {
                $row['quantity'] = $row['counted_quantity'] ?? 0;
                $line = $this->normaliseLine($doc, $row + ['mode' => 'found'], $ctx);
                $new[] = $line;
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $errors["found.{$i}.{$field}"] = 'Found line ' . ($i + 1) . ': ' . $messages[0];
                }
            }
        }
        foreach ($counted as $id => $value) {
            if ($value !== null && $value !== '' && (! is_numeric($value) || (float) $value < 0)) {
                $errors["counted.{$id}"] = 'Counted quantities must be zero or more.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($doc, $counted, $new) {
            $lines = $doc->lines()->get()->keyBy('id');
            foreach ($counted as $id => $value) {
                if ($line = $lines->get($id)) {
                    $line->counted_quantity = $value === null || $value === '' ? null : round((float) $value, 4);
                    $line->save();
                }
            }
            $n = (int) $doc->lines()->max('line_no');
            foreach ($new as $line) {
                $existing = $lines->first(fn ($l) => $l->product_id === $line['product_id'] && $l->bin_id === $line['bin_id'] && (string) $l->lot === (string) $line['lot']);
                if ($existing) {
                    $existing->counted_quantity = Qty::fmt(Qty::add(Qty::fmt($existing->counted_quantity ?? 0), Qty::fmt($line['quantity'])));
                    $existing->save();
                    continue;
                }
                StockDocumentLine::create([
                    'stock_document_id' => $doc->id, 'line_no' => ++$n, 'product_id' => $line['product_id'], 'bin_id' => $line['bin_id'],
                    'lot' => $line['lot'], 'state' => 'available', 'quantity' => 0, 'system_quantity' => 0,
                    'counted_quantity' => $line['quantity'], 'notes' => 'Found during count',
                ]);
            }
            $doc->touch();
        });
    }

    /* ============================ Transitions ============================ */

    /** Submit for approval. A super admin's document needs no second approval: it is approved (and posted) in the same step. */
    public function submit(StockDocument $doc, User $by, bool $autoApprove = true): void
    {
        $this->assertWorkflow($doc, ['approve', 'count']);
        $this->assertStatus($doc, $doc->type === 'count' ? ['counting'] : ['draft'], 'submitted');
        $this->assertHasLines($doc);
        if ($doc->type === 'count' && ! $doc->lines()->whereNotNull('counted_quantity')->exists()) {
            throw ValidationException::withMessages(['document' => 'Enter at least one counted quantity before submitting.']);
        }
        if ($doc->type === 'adjustment' && blank($doc->reason)) {
            throw ValidationException::withMessages(['reason' => 'Choose the reason for this adjustment.']);
        }

        $doc->forceFill(['status' => 'submitted', 'submitted_by' => $by->id, 'submitted_at' => now(), 'value' => $this->estimateValue($doc)])->save();

        if (! ($autoApprove && $by->is_platform_admin)) {
            Flow::task([
                'type' => 'approval', 'title' => "Approve {$doc->typeLabel()} {$doc->number}",
                'body' => "{$doc->warehouse->code} · KES " . number_format(abs((float) $doc->value), 2) . " · prepared by {$by->name}",
                'subject' => $doc, 'url' => route('stock.documents.show', $doc), 'assignee_permission' => $doc->typeConfig()['permissions']['approve'] ?? null,
                'branch_id' => $doc->warehouse->branch_id, 'amount' => $doc->type === 'adjustment' ? abs((float) $doc->value) : null,
            ], $by);
        }

        if ($autoApprove && $by->is_platform_admin) {
            $this->approve($doc, $by);
        }
    }

    /** Maker-checker approval; posts to the ledger. A super admin is exempt and may approve straight from draft/counting. */
    public function approve(StockDocument $doc, User $by): void
    {
        $this->assertWorkflow($doc, ['approve', 'count']);
        if ($by->is_platform_admin && in_array($doc->status, ['draft', 'counting'], true)) {
            $this->submit($doc, $by, false);
            $doc->refresh();
        }
        $this->assertStatus($doc, ['submitted'], 'approved');

        if (! $by->is_platform_admin && in_array($by->id, array_filter([$doc->created_by, $doc->submitted_by]), true)) {
            throw ValidationException::withMessages(['document' => 'Maker-checker: the person who prepared or submitted this document cannot approve it.']);
        }
        if ($doc->type === 'adjustment') {
            $value = abs($this->estimateValue($doc));
            if (! $this->access->allows($by, 'stock.adjust_approve', $value)) {
                $limit = $this->access->grants($by)['stock.adjust_approve']['limit'] ?? 0;
                throw ValidationException::withMessages(['document' => 'This adjustment (KES ' . number_format($value, 2) . ') is above your approval limit of KES ' . number_format((float) $limit, 2) . '.']);
            }
        }
        if ($doc->type === 'opening' && ! config('inventory.opening_stock_enabled')) {
            throw ValidationException::withMessages(['document' => 'Opening stock is closed (go-live done).']);
        }

        DB::transaction(function () use ($doc, $by) {
            $doc->forceFill(['approved_by' => $by->id, 'approved_at' => now()])->save();
            $this->postDocument($doc, $by, $doc->type);
            Flow::done($doc, 'approval', 'done', $by, 'Approved and posted');
            Flow::notify($doc->created_by, "{$doc->number} approved", "Approved and posted by {$by->name}.", route('stock.documents.show', $doc), 'success');
        });
    }

    public function reject(StockDocument $doc, User $by, string $note): void
    {
        $this->assertStatus($doc, ['submitted'], 'returned');
        if (! $by->is_platform_admin && in_array($by->id, array_filter([$doc->created_by, $doc->submitted_by]), true)) {
            throw ValidationException::withMessages(['document' => 'Maker-checker: another approver must return it (or cancel it).']);
        }

        $doc->forceFill([
            'status'       => $doc->type === 'count' ? 'counting' : 'draft',
            'submitted_by' => null,
            'submitted_at' => null,
            'notes'        => trim(($doc->notes ? $doc->notes . "\n" : '') . 'Returned by ' . $by->name . ' (' . now()->format('d M Y H:i') . '): ' . $note),
        ])->save();
        Flow::done($doc, 'approval', 'done', $by, 'Returned: ' . $note);
        Flow::event('stock_document.returned', $doc, ['note' => $note]);
        Flow::notify($doc->created_by, "{$doc->number} returned", $note, route('stock.documents.show', $doc), 'warning');
    }

    /**
     * Direct posting (receipt, issue).
     * $closeOrder (receipts against an LPO): nothing more will come — short-close the LPO after posting.
     */
    public function post(StockDocument $doc, User $by, bool $closeOrder = false): void
    {
        $this->assertWorkflow($doc, ['post']);
        $this->assertStatus($doc, ['draft'], 'posted');
        $this->assertHasLines($doc);
        if ($doc->type === 'issue' && blank($doc->reason)) {
            throw ValidationException::withMessages(['reason' => 'Choose what the stock is issued for.']);
        }

        DB::transaction(function () use ($doc, $by, $closeOrder) {
            $this->postDocument($doc, $by, $doc->type);

            if ($closeOrder && $doc->type === 'receipt' && $doc->purchase_order_id) {
                $po = $doc->purchaseOrder()->first();
                if (in_array($po->status, ['approved', 'partially_received'], true)) {
                    $this->orders->close($po, $by, "Closed on {$doc->number}: the remaining quantity will not be delivered.");
                }
            }
        });
    }

    public function dispatch(StockDocument $doc, User $by): void
    {
        $this->assertType($doc, 'transfer');
        $this->assertStatus($doc, ['draft'], 'dispatched');
        $this->assertHasLines($doc);

        DB::transaction(function () use ($doc, $by) {
            $this->ledger->post($this->postingHeader($doc, $by, 'dispatch'), $this->ledgerLines($doc, 'dispatch'));
            $doc->forceFill(['status' => 'dispatched', 'posted_by' => $by->id, 'posted_at' => now()])->save();
            $to = $doc->toWarehouse()->first();
            Flow::event('transfer.dispatched', $doc, ['from' => $doc->warehouse_id, 'to' => $doc->to_warehouse_id]);
            Flow::task([
                'type' => 'receive_transfer', 'title' => "Receive transfer {$doc->number} at {$to->code}",
                'body' => "From {$doc->warehouse->code}, dispatched by {$by->name}. Confirm what arrived.",
                'subject' => $doc, 'url' => route('stock.documents.show', $doc), 'assignee_permission' => 'stock.transfer_receive',
                'branch_id' => $to->branch_id,
            ], $by);
        });
    }

    /** $received: [line_id => quantity]. Blank = everything dispatched arrived. */
    public function receiveTransfer(StockDocument $doc, array $received, User $by): void
    {
        $this->assertType($doc, 'transfer');
        $this->assertStatus($doc, ['dispatched'], 'received');

        DB::transaction(function () use ($doc, $received, $by) {
            $short = false;
            foreach ($doc->lines()->with('product')->get() as $line) {
                $raw = $received[$line->id] ?? null;
                $qty = $raw === null || $raw === '' ? (float) $line->quantity : round((float) $raw, 4);
                if ($qty < 0 || $qty > (float) $line->quantity + 0.00005) {
                    throw ValidationException::withMessages(["received.{$line->id}" => "Line {$line->line_no}: received must be between 0 and " . Qty::show($line->quantity) . '.']);
                }
                if ($line->product->tracking === 'serial' && $qty > 0 && abs($qty - (float) $line->quantity) > 0.00005) {
                    throw ValidationException::withMessages(["received.{$line->id}" => "Line {$line->line_no}: serial-tracked items are confirmed all or nothing per line (split the line by serial if only some arrived)."]);
                }
                $short = $short || $qty + 0.00005 < (float) $line->quantity;
                $line->received_quantity = $qty;
                $line->save();
            }

            $lines = $this->ledgerLines($doc->fresh(), 'receive');
            if ($lines) {
                $this->ledger->post($this->postingHeader($doc, $by, 'receive'), $lines);
            }
            $doc->forceFill(['status' => $short ? 'short' : 'received', 'received_by' => $by->id, 'received_at' => now()])->save();
            Flow::done($doc, 'receive_transfer', 'done', $by, $short ? 'Received short' : 'Received in full');
            Flow::event('transfer.' . ($short ? 'received_short' : 'received'), $doc);
            if ($short) {
                Flow::notify($doc->posted_by, "{$doc->number} received short", "Confirmed by {$by->name}. The missing quantity is in transit for investigation.", route('stock.documents.show', $doc), 'warning');
            }
        });
    }

    /** Freeze system quantities and create the count sheet. Filters: category_id, bin_id, include_zero */
    public function startCount(StockDocument $doc, array $filters, User $by): int
    {
        $this->assertType($doc, 'count');
        $this->assertStatus($doc, ['draft'], 'started');

        return DB::transaction(function () use ($doc, $filters) {
            DB::table('stock_chain')->where('id', 'main')->lockForUpdate()->first(); // consistent snapshot

            $categoryIds = null;
            if (! empty($filters['category_id']) && $cat = \App\Models\Category::find($filters['category_id'])) {
                $categoryIds = array_merge([$cat->id], $cat->descendantIds());
            }

            $slots = DB::table('stock_balances as b')
                ->join('products as p', 'p.id', '=', 'b.product_id')
                ->where('b.warehouse_id', $doc->warehouse_id)
                ->whereIn('b.state', ['available', 'reserved'])          // physically on the shelf
                ->when($categoryIds, fn ($q) => $q->whereIn('p.category_id', $categoryIds))
                ->when($filters['bin_id'] ?? null, fn ($q, $bin) => $q->where('b.bin_key', $bin))
                ->groupBy('b.product_id', 'b.bin_id', 'b.lot', 'p.sku')
                ->selectRaw('b.product_id, b.bin_id, b.lot, SUM(b.quantity) as qty')
                ->havingRaw(empty($filters['include_zero']) ? 'SUM(b.quantity) <> 0' : '1 = 1')
                ->orderBy('b.bin_id')->orderBy('p.sku')
                ->get();

            $doc->lines()->get()->each->delete();
            $n = 0;
            foreach ($slots as $slot) {
                StockDocumentLine::create([
                    'stock_document_id' => $doc->id, 'line_no' => ++$n, 'product_id' => $slot->product_id,
                    'bin_id' => $slot->bin_id, 'lot' => $slot->lot !== '' ? $slot->lot : null, 'state' => 'available',
                    'quantity' => 0, 'system_quantity' => Qty::fmt($slot->qty),
                ]);
            }

            $doc->forceFill(['status' => 'counting', 'notes' => trim(($doc->notes ?? '') . "\nSnapshot taken " . now()->format('d M Y H:i') . " ({$n} lines).")])->save();

            return $n;
        });
    }

    public function cancel(StockDocument $doc, User $by, string $reason): void
    {
        $this->assertStatus($doc, ['draft', 'submitted', 'counting'], 'cancelled');

        $doc->forceFill(['status' => 'cancelled', 'cancelled_by' => $by->id, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
        Flow::done($doc, null, 'cancelled', $by, 'Cancelled: ' . $reason);
        Flow::event('stock_document.cancelled', $doc, ['reason' => $reason]);
    }

    /* ============================ Posting ============================ */

    private function postDocument(StockDocument $doc, User $by, string $phase): void
    {
        if ($doc->type === 'receipt' && $doc->purchase_order_id) {
            $this->applyToOrder($doc);
        }

        $lines = $this->ledgerLines($doc, $phase);
        if ($lines === []) {
            // e.g. a count without variances: nothing moves, but the document is still closed and audited.
            $doc->forceFill(['status' => 'posted', 'posted_by' => $by->id, 'posted_at' => now(), 'value' => 0])->save();

            return;
        }

        $posting = $this->ledger->post($this->postingHeader($doc, $by, $phase), $lines);
        $value   = (float) DB::table('stock_moves')->where('posting_id', $posting->id)
            ->whereNotIn('move_type', ['state_change', 'reserve', 'release', 'transfer_out', 'transfer_transit', 'transfer_in'])->sum('value');

        $doc->forceFill(['status' => 'posted', 'posted_by' => $by->id, 'posted_at' => now(), 'value' => round($value, 2)])->save();
        Flow::event('stock_document.posted', $doc, ['type' => $doc->type, 'value' => round($value, 2), 'warehouse_id' => $doc->warehouse_id]);

        if ($doc->type === 'receipt' && $doc->purchase_order_id) {
            $this->orders->refreshReceiptStatus($doc->purchaseOrder()->first());
        }
    }

    /** Check receipt quantities against the LPO and record them as received. */
    private function applyToOrder(StockDocument $doc): void
    {
        $po = PurchaseOrder::lockForUpdate()->findOrFail($doc->purchase_order_id);
        if (! $po->isReceivable()) {
            throw ValidationException::withMessages(['document' => "{$po->number} is " . strtolower(PurchaseOrder::STATUSES[$po->status][0]) . ' — it can no longer be received.']);
        }

        $tolerance   = config('inventory.receipt_over_tolerance_percent');     // null = no ceiling
        $needsNote   = (bool) config('inventory.receipt_over_requires_note', true);
        $byLine      = $doc->lines()->get()->groupBy('purchase_order_line_id');
        $overs       = [];

        foreach ($byLine as $poLineId => $lines) {
            if (! $poLineId) {
                throw ValidationException::withMessages(['document' => 'Every line of a receipt against an LPO must belong to an LPO line.']);
            }
            $poLine = PurchaseOrderLine::lockForUpdate()->with('product:id,sku')->findOrFail($poLineId);
            if ($poLine->purchase_order_id !== $po->id) {
                throw ValidationException::withMessages(['document' => 'A line does not belong to this LPO.']);
            }

            $qty         = round((float) $lines->sum('quantity'), 4);
            $outstanding = $poLine->outstanding();
            $over        = round($qty - $outstanding, 4);

            if ($over > 0.00005) {
                // More than ordered: allowed (within the optional ceiling) but must be explained.
                if ($tolerance !== null) {
                    $ceiling = round($outstanding + (float) $poLine->quantity * (float) $tolerance / 100, 4);
                    if ($qty > $ceiling + 0.00005) {
                        throw ValidationException::withMessages(['document' => "LPO line {$poLine->line_no} ({$poLine->product->sku}): receiving " . Qty::show($qty)
                            . ' is more than the ' . Qty::show($ceiling) . " allowed ({$tolerance}% over-delivery tolerance)."]);
                    }
                }
                if ($needsNote && $lines->every(fn ($l) => blank($l->notes))) {
                    throw ValidationException::withMessages(['document' => "LPO line {$poLine->line_no} ({$poLine->product->sku}): receiving " . Qty::show($qty)
                        . ' but only ' . Qty::show($outstanding) . ' is outstanding. Add a note on the line explaining the extra ' . Qty::show($over) . '.']);
                }
                $overs[] = ['line' => $poLine->line_no, 'sku' => $poLine->product->sku, 'outstanding' => $outstanding, 'received' => $qty, 'over' => $over];
            }

            $poLine->quantity_received = Qty::add(Qty::fmt($poLine->quantity_received), Qty::fmt($qty));
            $poLine->save();
        }

        if ($overs) {
            audit('updated', "{$doc->number}: received more than ordered on {$po->number}", $po, [], [], ['over_receipts' => $overs, 'grn' => $doc->number]);
        }
    }

    private function postingHeader(StockDocument $doc, User $by, string $phase): array
    {
        return [
            'key'         => "stock_document:{$doc->id}:{$phase}",
            'type'        => $doc->type . ($phase !== $doc->type ? ':' . $phase : ''),
            'source_type' => 'stock_document',
            'source_id'   => $doc->id,
            'reference'   => $doc->number,
            'occurred_on' => $doc->document_date->toDateString(),
            'user_id'     => $by->id,
        ];
    }

    /** Ledger lines for a document phase. Serial lists ("S1, S2, S3") are expanded to one line per serial. */
    public function ledgerLines(StockDocument $doc, string $phase): array
    {
        $out = [];
        foreach ($doc->lines()->get() as $line) {
            $base = ['product_id' => $line->product_id, 'warehouse_id' => $doc->warehouse_id, 'bin_id' => $line->bin_id,
                     'lot' => $line->lot, 'notes' => $line->notes];
            $qty  = Qty::fmt($line->quantity);

            $lines = match ($doc->type) {
                'opening' => [$base + ['move_type' => 'opening', 'state' => 'available', 'quantity' => $qty, 'valuation' => 'in', 'unit_cost' => $line->unit_cost]],
                'receipt' => [$base + ['move_type' => 'receipt', 'state' => $line->state, 'quantity' => $qty, 'valuation' => 'in', 'unit_cost' => $line->unit_cost]],
                'issue'   => [$base + ['move_type' => 'issue', 'state' => 'available', 'quantity' => Qty::neg($qty), 'valuation' => 'out']],
                'adjustment' => $line->from_state
                    ? [$base + ['move_type' => 'state_change', 'state' => $line->from_state, 'quantity' => Qty::neg($qty), 'valuation' => 'neutral'],
                       $base + ['move_type' => 'state_change', 'state' => $line->state, 'quantity' => $qty, 'valuation' => 'neutral']]
                    : [$base + ['move_type' => Qty::isNeg($qty) ? 'adjustment_out' : 'adjustment_in', 'state' => $line->state, 'quantity' => $qty,
                                'valuation' => Qty::isNeg($qty) ? 'out' : 'in', 'unit_cost' => $line->unit_cost]],
                'count' => $this->countLines($line, $base),
                'transfer' => $phase === 'dispatch'
                    ? [$base + ['move_type' => 'transfer_out', 'state' => 'available', 'quantity' => Qty::neg($qty), 'valuation' => 'neutral'],
                       ['warehouse_id' => $doc->to_warehouse_id, 'bin_id' => null] + $base + ['move_type' => 'transfer_transit', 'state' => 'in_transit', 'quantity' => $qty, 'valuation' => 'neutral']]
                    : $this->transferInLines($doc, $line, $base),
                default => [],
            };

            foreach ($lines as $l) {
                array_push($out, ...$this->expandSerials($l));
            }
        }

        return $out;
    }

    private function countLines(StockDocumentLine $line, array $base): array
    {
        $variance = $line->variance();
        if ($variance === null || abs($variance) < 0.00005) {
            return [];
        }

        return [$base + ['move_type' => $variance > 0 ? 'count_gain' : 'count_loss', 'state' => 'available',
                         'quantity' => Qty::fmt($variance), 'valuation' => $variance > 0 ? 'in' : 'out', 'unit_cost' => null]];
    }

    private function transferInLines(StockDocument $doc, StockDocumentLine $line, array $base): array
    {
        $qty = Qty::fmt($line->received_quantity ?? 0);
        if (Qty::isZero($qty)) {
            return [];
        }
        $dest = ['warehouse_id' => $doc->to_warehouse_id];

        return [
            $dest + ['bin_id' => null] + $base + ['move_type' => 'transfer_transit', 'state' => 'in_transit', 'quantity' => Qty::neg($qty), 'valuation' => 'neutral'],
            $dest + ['bin_id' => $line->to_bin_id] + $base + ['move_type' => 'transfer_in', 'state' => 'available', 'quantity' => $qty, 'valuation' => 'neutral'],
        ];
    }

    /** "S1, S2" with quantity ±2 → two lines of ±1. */
    private function expandSerials(array $line): array
    {
        $serials = self::splitLots($line['lot'] ?? null);
        if (count($serials) <= 1) {
            return [$line];
        }
        $sign = Qty::isNeg(Qty::fmt($line['quantity'])) ? '-1.0000' : '1.0000';

        return array_map(fn ($s) => ['lot' => $s, 'quantity' => $sign] + $line, $serials);
    }

    public static function splitLots(?string $lot): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\n\r]+/', (string) $lot)), fn ($s) => $s !== ''));
    }

    /* ============================ Validation ============================ */

    private function context(StockDocument $doc, array $productIds): array
    {
        $warehouseIds = array_filter([$doc->warehouse_id, $doc->to_warehouse_id]);

        return [
            'products'   => Product::with('baseUnit')->whereIn('id', array_filter($productIds))->get()->keyBy('id'),
            'bins'       => Bin::whereIn('warehouse_id', $warehouseIds)->where('is_active', true)->get()->keyBy('id'),
            'warehouses' => Warehouse::whereIn('id', $warehouseIds)->get()->keyBy('id'),
            'poLines'    => $doc->purchase_order_id ? PurchaseOrderLine::where('purchase_order_id', $doc->purchase_order_id)->get()->keyBy('id') : collect(),
        ];
    }

    private function normaliseLine(StockDocument $doc, array $row, array $ctx): array
    {
        $fail = fn (string $field, string $message) => throw ValidationException::withMessages([$field => $message]);

        /** @var Product|null $product */
        $product = $ctx['products']->get($row['product_id'] ?? '') ?? $fail('product_id', 'Choose a product.');
        if ($product->product_type === 'service') {
            $fail('product_id', "{$product->sku} is a service and holds no stock.");
        }
        if (in_array($doc->type, ['opening', 'receipt'], true) && in_array($product->status, ['discontinued', 'superseded'], true) && ! ($row['purchase_order_line_id'] ?? null)) {
            $fail('product_id', "{$product->sku} is " . strtolower($product->statusLabel()) . '.');
        }

        $mode = $row['mode'] ?? null;
        if (! is_numeric($row['quantity'] ?? null)) {
            $fail('quantity', 'Enter a quantity.');
        }
        $qty = round((float) $row['quantity'], 4);
        if ($mode === 'found' ? $qty < 0 : $qty <= 0) {
            $fail('quantity', 'Quantity must be greater than zero.');
        }
        $decimals = (int) ($product->baseUnit?->decimals ?? 4);
        if (round($qty, $decimals) != $qty) {
            $fail('quantity', "{$product->sku} is counted in " . ($product->baseUnit?->code ?? 'units') . " — at most {$decimals} decimal place(s).");
        }

        // Bins: required when the warehouse tracks bins.
        $warehouse = $ctx['warehouses']->get($doc->warehouse_id);
        $binId     = filled($row['bin_id'] ?? null) ? $row['bin_id'] : null;
        if ($binId && ! ($ctx['bins']->get($binId)?->warehouse_id === $doc->warehouse_id)) {
            $fail('bin_id', 'Choose a bin of ' . $warehouse->code . '.');
        }
        $toBinId = null;
        if ($doc->type === 'transfer') {
            $toWarehouse = $ctx['warehouses']->get($doc->to_warehouse_id);
            $toBinId = filled($row['to_bin_id'] ?? null) ? $row['to_bin_id'] : null;
            if ($toBinId && ! ($ctx['bins']->get($toBinId)?->warehouse_id === $doc->to_warehouse_id)) {
                $fail('to_bin_id', 'Choose a bin of ' . $toWarehouse->code . '.');
            }
            if (! $toBinId && $toWarehouse->uses_bins) {
                $fail('to_bin_id', "{$toWarehouse->code} tracks bins — choose the destination bin.");
            }
        }

        // Lots / serials.
        $lot = filled($row['lot'] ?? null) ? mb_substr(trim($row['lot']), 0, 60) : null;
        if ($product->tracking !== 'none' && ! $lot) {
            $fail('lot', "{$product->sku} is tracked by " . ($product->tracking === 'serial' ? 'serial number' : 'batch') . ' — enter it.');
        }
        if ($product->tracking === 'serial') {
            $serials = self::splitLots($lot);
            if (count($serials) !== (int) $qty || (float) (int) $qty !== $qty) {
                $fail('lot', "{$product->sku} is serial-tracked: enter exactly " . Qty::show($qty) . ' serial number(s), separated by commas.');
            }
            if (count(array_unique($serials)) !== count($serials)) {
                $fail('lot', 'A serial number is repeated.');
            }
        } elseif ($lot && $product->tracking === 'none') {
            $lot = null; // ignore lots on untracked products
        }

        $states   = array_keys(config('inventory.stock_states'));
        $state    = 'available';
        $fromState = null;
        $unitCost = filled($row['unit_cost'] ?? null) ? round((float) $row['unit_cost'], 4) : null;
        if ($unitCost !== null && $unitCost < 0) {
            $fail('unit_cost', 'Cost cannot be negative.');
        }

        switch ($doc->type) {
            case 'opening':
                if ($unitCost === null) {
                    $fail('unit_cost', 'Enter the unit cost (KES, excl. VAT).');
                }
                break;
            case 'receipt':
                $state = in_array($row['state'] ?? 'available', ['available', 'quarantine'], true) ? ($row['state'] ?? 'available') : 'available';
                if ($unitCost === null) {
                    $fail('unit_cost', 'Enter the unit cost (KES, excl. VAT).');
                }
                if ($doc->purchase_order_id) {
                    $poLine = $ctx['poLines']->get($row['purchase_order_line_id'] ?? '');
                    if (! $poLine || $poLine->product_id !== $product->id) {
                        $fail('product_id', 'Receipts against an LPO can only contain that LPO\'s lines.');
                    }
                }
                break;
            case 'adjustment':
                if (! in_array($mode, ['increase', 'decrease', 'status'], true)) {
                    $fail('mode', 'Choose increase, decrease or status change.');
                }
                $state = in_array($row['state'] ?? null, $states, true) ? $row['state'] : $fail('state', 'Choose the stock status.');
                if ($state === 'reserved') {
                    $fail('state', 'Reserved stock changes through reservations, not adjustments.');
                }
                if ($mode === 'status') {
                    $fromState = in_array($row['from_state'] ?? null, $states, true) ? $row['from_state'] : $fail('from_state', 'Choose the current status.');
                    if ($fromState === $state) {
                        $fail('state', 'Choose a different new status.');
                    }
                    if (in_array('reserved', [$fromState], true)) {
                        $fail('from_state', 'Reserved stock changes through reservations, not adjustments.');
                    }
                    $unitCost = null;
                } elseif ($mode === 'decrease') {
                    $qty = -$qty;
                    $unitCost = null;
                }
                break;
            case 'issue':
            case 'transfer':
                $unitCost = null;
                break;
        }

        // Stock in transit has no bin; everything else in a bin-tracked warehouse needs one.
        if (in_array('in_transit', [$state, $fromState], true)) {
            $binId = null;
        } elseif (! $binId && $warehouse->uses_bins && $mode !== 'found') {
            $fail('bin_id', "{$warehouse->code} tracks bins — choose one.");
        }

        return [
            'product_id'             => $product->id,
            'bin_id'                 => $binId,
            'to_bin_id'              => $toBinId,
            'lot'                    => $lot,
            'state'                  => $state,
            'from_state'             => $fromState,
            'quantity'               => Qty::fmt($qty),
            'unit_cost'              => $unitCost === null ? null : Qty::fmt($unitCost),
            'purchase_order_line_id' => $doc->type === 'receipt' && $doc->purchase_order_id ? ($row['purchase_order_line_id'] ?? null) : null,
            'notes'                  => filled($row['notes'] ?? null) ? mb_substr($row['notes'], 0, 255) : null,
        ];
    }

    /** Value at stake (KES) for approval limits: |qty| × cost (entered, else current average). */
    public function estimateValue(StockDocument $doc): float
    {
        $avg = DB::table('product_costs')->whereIn('product_id', $doc->lines()->pluck('product_id'))->pluck('avg_cost', 'product_id');
        $sum = 0.0;
        foreach ($doc->lines()->get() as $line) {
            if ($line->from_state) {
                continue; // status changes move no value
            }
            $qty  = $doc->type === 'count' ? (float) ($line->variance() ?? 0) : (float) $line->quantity;
            $cost = $line->unit_cost !== null ? (float) $line->unit_cost : (float) ($avg[$line->product_id] ?? 0);
            $sum += $qty * $cost;
        }

        return round($sum, 2);
    }

    /* ============================ Guards ============================ */

    private function assertStatus(StockDocument $doc, array $allowed, string $action): void
    {
        if (! in_array($doc->status, $allowed, true)) {
            throw ValidationException::withMessages(['document' => "{$doc->number} is " . strtolower(StockDocument::STATUSES[$doc->status][0] ?? $doc->status) . " and cannot be {$action}."]);
        }
    }

    private function assertWorkflow(StockDocument $doc, array $workflows): void
    {
        if (! in_array($doc->typeConfig()['workflow'] ?? '', $workflows, true)) {
            throw ValidationException::withMessages(['document' => 'That action does not apply to a ' . strtolower($doc->typeLabel()) . '.']);
        }
    }

    private function assertType(StockDocument $doc, string $type): void
    {
        if ($doc->type !== $type) {
            throw ValidationException::withMessages(['document' => 'That action does not apply to a ' . strtolower($doc->typeLabel()) . '.']);
        }
    }

    private function assertHasLines(StockDocument $doc): void
    {
        if (! $doc->lines()->exists()) {
            throw ValidationException::withMessages(['document' => 'Add at least one line first.']);
        }
    }
}
