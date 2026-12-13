<?php

namespace App\Services\Suppliers;

use App\Models\Supplier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M006 supplier scorecard from LPOs and posted goods receipts (GRNs) over a period:
 * spend, on-time delivery (first receipt ≤ expected date), fill rate (received ÷ ordered on closed/received LPOs),
 * average lead time (order date → first receipt), over-deliveries and the review average.
 */
class SupplierPerformance
{
    public function for(Supplier $supplier, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $from ??= now()->subMonths(12)->startOfDay();
        $to   ??= now()->endOfDay();

        $orders = DB::table('purchase_orders')->where('supplier_id', $supplier->id)
            ->whereBetween('order_date', [$from->toDateString(), $to->toDateString()])
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->get(['id', 'number', 'order_date', 'expected_date', 'status', 'total_base']);

        $ids = $orders->pluck('id');
        $firstReceipt = $ids->isEmpty() ? collect() : DB::table('stock_documents')->where('type', 'receipt')->where('status', 'posted')
            ->whereIn('purchase_order_id', $ids)->groupBy('purchase_order_id')
            ->selectRaw('purchase_order_id, MIN(document_date) as first_date')->pluck('first_date', 'purchase_order_id');

        $lines = $ids->isEmpty() ? collect() : DB::table('purchase_order_lines')->whereIn('purchase_order_id', $ids)
            ->groupBy('purchase_order_id')->selectRaw('purchase_order_id, SUM(quantity) as ordered, SUM(quantity_received) as received,
                SUM(CASE WHEN quantity_received > quantity THEN 1 ELSE 0 END) as over_lines')->get()->keyBy('purchase_order_id');

        $onTime = $late = 0;
        $leadDays = [];
        $finished = $orders->whereIn('status', ['received', 'closed']);
        foreach ($orders as $o) {
            $first = $firstReceipt[$o->id] ?? null;
            if (! $first) {
                continue;
            }
            $leadDays[] = Carbon::parse($o->order_date)->diffInDays(Carbon::parse($first));
            if ($o->expected_date) {
                Carbon::parse($first)->lte(Carbon::parse($o->expected_date)) ? $onTime++ : $late++;
            }
        }
        $ordered  = (float) $finished->sum(fn ($o) => (float) ($lines[$o->id]->ordered ?? 0));
        $received = (float) $finished->sum(fn ($o) => min((float) ($lines[$o->id]->received ?? 0), (float) ($lines[$o->id]->ordered ?? 0)));

        $spend = (float) DB::table('stock_documents')->where('supplier_id', $supplier->id)->where('type', 'receipt')->where('status', 'posted')
            ->whereBetween('document_date', [$from->toDateString(), $to->toDateString()])->sum('value');

        $reviews = $supplier->reviews()->whereBetween('period_end', [$from->toDateString(), $to->toDateString()])->get();

        return [
            'from'            => $from,
            'to'              => $to,
            'orders'          => $orders->count(),
            'ordered_value'   => (float) $orders->sum('total_base'),
            'spend'           => $spend,                                       // KES received (GRN value)
            'open_orders'     => $orders->whereIn('status', ['submitted', 'approved', 'partially_received'])->count(),
            'on_time_percent' => ($onTime + $late) ? round($onTime / ($onTime + $late) * 100, 1) : null,
            'late'            => $late,
            'fill_percent'    => $ordered > 0 ? round($received / $ordered * 100, 1) : null,
            'lead_days'       => $leadDays ? round(array_sum($leadDays) / count($leadDays), 1) : null,
            'quoted_lead'     => $supplier->lead_time_days,
            'over_deliveries' => (int) $lines->sum('over_lines'),
            'review_average'  => $reviews->isNotEmpty() ? round($reviews->avg(fn ($r) => $r->average()), 2) : null,
            'reviews'         => $reviews->count(),
        ];
    }
}
