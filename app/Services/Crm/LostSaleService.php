<?php

namespace App\Services\Crm;

use App\Models\LostSale;
use App\Models\Product;
use App\Models\QuotationLine;
use App\Models\User;
use App\Services\Stock\StockService;
use App\Services\Workflow\Flow;
use App\Services\Workflow\TaskService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M027 lost-sale capture: unmet demand with reason, competitor/price gap, lead time and follow-up permission.
 *  - Captured at the counter/phone in seconds, or automatically from quotation lines the customer did not take.
 *  - Customers who agreed to be called are flagged to the salesperson as soon as the part is in stock again.
 *  - Reports feed purchasing (top missing parts) and pricing (price gaps).
 */
class LostSaleService
{
    public function capture(array $data, User $by): LostSale
    {
        $product = filled($data['product_id'] ?? null) ? Product::find($data['product_id']) : null;
        $qty = (float) ($data['quantity'] ?? 1) ?: 1;
        $value = (float) ($data['estimated_value'] ?? 0) ?: ((float) ($data['our_price'] ?? 0) * $qty);

        $sale = LostSale::create([
            'occurred_at' => $data['occurred_at'] ?? now(), 'branch_id' => $data['branch_id'] ?? null, 'customer_id' => $data['customer_id'] ?? null,
            'lead_id' => $data['lead_id'] ?? null, 'contact_name' => $data['contact_name'] ?? null, 'phone' => $data['phone'] ?? null,
            'product_id' => $product?->id, 'part_number' => $data['part_number'] ?? $product?->oem_number, 'description' => $data['description'] ?? null,
            'vehicle_model_id' => $data['vehicle_model_id'] ?? null, 'quantity' => $qty, 'reason' => $data['reason'],
            'competitor' => $data['competitor'] ?? null, 'competitor_price' => $data['competitor_price'] ?? null, 'our_price' => $data['our_price'] ?? null,
            'estimated_value' => round($value, 2), 'lead_time_days' => $data['lead_time_days'] ?? null, 'follow_up' => (bool) ($data['follow_up'] ?? false),
            'follow_up_channel' => ! empty($data['follow_up']) ? (in_array($data['follow_up_channel'] ?? null, ['call', 'sms', 'whatsapp', 'email'], true) ? $data['follow_up_channel'] : 'call') : null,
            'status' => 'open', 'source' => $data['source'] ?? 'counter', 'quotation_line_id' => $data['quotation_line_id'] ?? null, 'captured_by' => $by->id,
        ]);
        // RC-27: the customer's permission to be contacted about this part is a service consent on the chosen channel (M039).
        if ($sale->follow_up && $sale->customer_id && ($party = \App\Models\Customer::find($sale->customer_id)?->party)) {
            app(ConsentService::class)->record($party, 'service', $sale->follow_up_channel, 'granted', 'verbal', $by,
                ['notes' => 'Call-back when available: ' . ($product?->sku ?? $sale->part_number ?? 'part')]);
        }
        Flow::event('lost_sale.captured', $sale, ['reason' => $sale->reason, 'product_id' => $sale->product_id, 'value' => (float) $sale->estimated_value]);

        return $sale;
    }

    /** M007 hook: quote lines not taken (declined, closed, expired) become lost-sale records. */
    public function fromQuotationLines(Collection $lines, string $reason, ?User $by): int
    {
        $n = 0;
        foreach ($lines as $l) {
            /** @var QuotationLine $l */
            if (LostSale::where('quotation_line_id', $l->id)->exists() || $l->alternative_of_id) {
                continue;   // alternatives were options, not demand
            }
            $q = $l->quotation;
            $this->capture([
                'occurred_at' => now(), 'branch_id' => $q->branch_id, 'customer_id' => $q->customer_id, 'lead_id' => $q->lead_id,
                'contact_name' => $q->contact_name ?? $q->customer?->name, 'phone' => $q->customer?->phone, 'product_id' => $l->product_id,
                'quantity' => (float) $l->quantity, 'our_price' => (float) $l->net_price, 'estimated_value' => (float) $l->line_total,
                'reason' => $reason, 'source' => 'quotation', 'quotation_line_id' => $l->id,
                'description' => "{$q->reference()} line {$l->line_no}" . ($l->decision_note ? " — {$l->decision_note}" : ''),
            ], $by ?? \App\Support\SystemUser::get());
            $n++;
        }

        return $n;
    }

    /**
     * RC-27: unmet demand per product over the last $days — feeds reorder (stock), pricing (price gap) and the product page.
     * @return Collection<string, object{qty:float, value:float, count:int, price_gap_count:int, avg_gap_pct:?float}>
     */
    public function demand(?array $productIds = null, int $days = 90): Collection
    {
        return DB::table('lost_sales')->whereNotNull('product_id')->where('occurred_at', '>=', now()->subDays($days))
            ->when($productIds !== null, fn ($q) => $q->whereIn('product_id', $productIds ?: ['-']))
            ->groupBy('product_id')
            ->selectRaw("product_id, SUM(quantity) as qty, SUM(estimated_value) as value, COUNT(*) as cnt,
                         SUM(CASE WHEN reason = 'price' THEN 1 ELSE 0 END) as price_cnt,
                         AVG(CASE WHEN reason = 'price' AND competitor_price > 0 AND our_price > 0 THEN (our_price - competitor_price) / our_price * 100 END) as gap_pct")
            ->get()->keyBy('product_id')
            ->map(fn ($r) => (object) ['qty' => round((float) $r->qty, 4), 'value' => round((float) $r->value, 2), 'count' => (int) $r->cnt,
                                       'price_gap_count' => (int) $r->price_cnt, 'avg_gap_pct' => $r->gap_pct !== null ? round((float) $r->gap_pct, 1) : null]);
    }

    /** The part of an accepted line the customer did not take (accepted 3 of 5 → 2 lost). Recorded once per line. */
    public function fromShortAcceptance(Collection $lines, ?User $by): int
    {
        $n = 0;
        foreach ($lines as $l) {
            /** @var QuotationLine $l */
            $short = round((float) $l->quantity - (float) $l->accepted_quantity, 4);
            if ($short <= 0 || LostSale::where('quotation_line_id', $l->id)->exists()) {
                continue;
            }
            $q = $l->quotation;
            $this->capture([
                'occurred_at' => now(), 'branch_id' => $q->branch_id, 'customer_id' => $q->customer_id, 'lead_id' => $q->lead_id,
                'contact_name' => $q->contact_name ?? $q->customer?->name, 'phone' => $q->customer?->phone, 'product_id' => $l->product_id,
                'quantity' => $short, 'our_price' => (float) $l->net_price, 'estimated_value' => round((float) $l->net_price * $short, 2),
                'reason' => 'customer_declined', 'source' => 'quotation', 'quotation_line_id' => $l->id,
                'description' => "{$q->reference()} line {$l->line_no} — took " . \App\Services\Stock\Qty::show($l->accepted_quantity) . ' of ' . \App\Services\Stock\Qty::show($l->quantity),
            ], $by ?? \App\Support\SystemUser::get());
            $n++;
        }

        return $n;
    }

    /** Scheduled: customers waiting for a part that is now available → task for whoever captured it. */
    public function notifyRestocked(): int
    {
        $n = 0;
        LostSale::with(['product', 'branch'])->where('follow_up', true)->where('status', 'open')->whereNotNull('product_id')
            ->where('occurred_at', '>', now()->subDays(90))->get()
            ->groupBy('product_id')
            ->each(function (Collection $group) use (&$n) {
                $product = $group->first()->product;
                $available = DB::table('stock_balances')->where(['product_id' => $product->id, 'state' => 'available'])->sum('quantity');
                if ($available <= 0) {
                    return;
                }
                foreach ($group as $s) {
                    app(TaskService::class)->open([
                        'type' => 'follow_up', 'title' => "Back in stock: {$product->sku} — call " . ($s->contact_name ?? 'the customer'),
                        'body' => ($s->phone ? "Phone {$s->phone}. " : '') . 'Asked for ' . (float) $s->quantity . ' on ' . $s->occurred_at->format('d M') . ' (' . $s->reasonLabel() . ').',
                        'subject' => $s, 'url' => route('lost-sales.index'), 'assignee_id' => $s->captured_by, 'branch_id' => $s->branch_id, 'priority' => 'high',
                    ]);
                    $s->forceFill(['status' => 'notified', 'notified_at' => now()])->save();
                    $n++;
                }
            });

        return $n;
    }

    /** Summary for the report: by reason, top missing items, price gaps. */
    public function summary(\Illuminate\Support\Carbon $from, \Illuminate\Support\Carbon $to, ?string $branchId = null): array
    {
        $base = fn () => LostSale::whereBetween('occurred_at', [$from, $to])->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        return [
            'count'      => $base()->count(),
            'value'      => (float) $base()->sum('estimated_value'),
            'recovered'  => $base()->where('status', 'recovered')->count(),
            'by_reason'  => $base()->selectRaw('reason, COUNT(*) as n, SUM(estimated_value) as v')->groupBy('reason')->orderByDesc('v')->get(),
            'top_items'  => $base()->selectRaw("COALESCE(MAX(product_id), '') as pid, MAX(part_number) as part_number, MAX(description) as description, COUNT(*) as n, SUM(quantity) as qty, SUM(estimated_value) as v")
                ->groupByRaw("COALESCE(product_id, ''), CASE WHEN product_id IS NULL THEN COALESCE(part_number, description) ELSE '' END")->orderByDesc('n')->limit(20)->get()
                ->map(function ($r) { $r->product = $r->pid ? Product::find($r->pid, ['id', 'sku', 'name']) : null; return $r; }),
            'price_gaps' => $base()->where('reason', 'price_too_high')->whereNotNull('competitor_price')->whereNotNull('our_price')
                ->with('product:id,sku,name')->latest('occurred_at')->limit(20)->get(),
        ];
    }
}
