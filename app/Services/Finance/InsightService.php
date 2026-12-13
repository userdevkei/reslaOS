<?php

namespace App\Services\Finance;

use App\Models\BankLine;
use App\Models\CollectionNote;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\MpesaTransaction;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\SalesOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M001 Cash Today and M002 Sales analytics — read-only figures from invoices, receipts, M-Pesa, the stock ledger.
 * Revenue = issued invoices − issued credit notes, excluding VAT, by invoice date. Cost = sale moves in the stock ledger
 * (weighted average cost at issue), so margin is what the goods actually cost, not today's price list.
 */
class InsightService
{
    public function cashToday(Carbon $day, ?string $branchId): array
    {
        $b = fn ($q) => $q->when($branchId, fn ($w) => $w->where('branch_id', $branchId));
        $receipts = $b(Payment::where('status', 'posted')->whereDate('received_on', $day))->selectRaw('method, SUM(amount) s, COUNT(*) n')->groupBy('method')->pluck('s', 'method')->map(fn ($v) => (float) $v);
        $yesterday = (float) $b(Payment::where('status', 'posted')->whereDate('received_on', $day->copy()->subDay()))->sum('amount');
        $invoiced = (float) $b(Invoice::where('type', 'invoice')->whereNotIn('status', ['draft', 'pending', 'cancelled'])->whereDate('invoice_date', $day))->sum('total');
        $credited = (float) $b(Invoice::where('type', 'credit_note')->whereNotIn('status', ['draft', 'pending', 'cancelled'])->whereDate('invoice_date', $day))->sum('total');
        $orders = $b(SalesOrder::whereIn('status', ['confirmed', 'completed'])->whereDate('confirmed_at', $day));
        $mpesaIn = (float) MpesaTransaction::where('status', 'completed')->whereDate('transaction_time', $day)->sum(DB::raw('COALESCE(paid_amount, amount)'));
        $open = $b(Invoice::open());

        return [
            'receipts' => $receipts, 'receipts_total' => (float) $receipts->sum(), 'yesterday' => $yesterday,
            'invoiced' => $invoiced, 'credited' => $credited,
            'orders' => (float) (clone $orders)->sum('total'), 'orders_n' => (clone $orders)->count(),
            'counter' => (float) (clone $orders)->where('source', 'counter')->sum('total'), 'counter_n' => (clone $orders)->where('source', 'counter')->count(),
            'mpesa_in' => $mpesaIn, 'mpesa_unmatched' => app(PaymentService::class)->unmatchedMpesa()->count(),
            'receivable' => (float) (clone $open)->sum('balance'), 'overdue' => (float) (clone $open)->whereDate('due_date', '<', $day)->sum('balance'),
            'due_today' => (float) (clone $open)->whereDate('due_date', $day)->sum('balance'),
            'promises_today' => CollectionNote::where('promise_status', 'open')->whereDate('promise_date', $day)->with('customer:id,name')->get(),
            'on_account' => (float) $b(Payment::where('status', 'posted'))->sum('unallocated'),
            'attention' => [
                ['eTIMS: invoices not yet signed', Invoice::whereIn('etims_status', ['manual', 'failed', 'pending'])->where('status', '!=', 'cancelled')->count(), route('invoices.index'), 'invoices.view'],
                ['Credit notes awaiting approval', Invoice::where('type', 'credit_note')->where('status', 'pending')->count(), route('invoices.index'), 'invoices.view'],
                ['M-Pesa payments not receipted', app(PaymentService::class)->unmatchedMpesa()->count(), route('payments.mpesa'), 'payments.view'],
                ['Bank / M-Pesa statement lines unmatched', BankLine::where('status', 'unmatched')->count(), route('bank.index'), 'bank.view'],
                ['Orders awaiting credit approval', SalesOrder::where('status', 'pending_approval')->count(), route('orders.index'), 'orders.view'],
                ['Workshop: vehicles ready, not collected', \App\Models\ServiceJob::where('status', 'ready')->count(), route('workshop.jobs.index'), 'workshop.view'],
                ['Workshop: estimates waiting for the customer', \App\Models\ServiceJob::where('status', 'awaiting_authorisation')->count(), route('workshop.jobs.index'), 'workshop.view'],
                ['Orders with backorders', SalesOrder::where('status', 'confirmed')->whereIn('fulfilment', ['unallocated', 'partially_allocated'])->count(), route('orders.index'), 'orders.view'],
            ],
            'recent' => $b(Payment::where('status', 'posted')->whereDate('received_on', $day))->with('customer:id,name')->latest()->limit(12)->get(),
        ];
    }

    public function sales(Carbon $from, Carbon $to, ?string $branchId, ?string $sellerId): array
    {
        $base = fn () => InvoiceLine::query()->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->whereNotIn('invoices.status', ['draft', 'pending', 'cancelled'])->whereBetween('invoices.invoice_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId, fn ($q) => $q->where('invoices.branch_id', $branchId))
            ->when($sellerId, fn ($q) => $q->whereIn('invoices.sales_order_id', SalesOrder::where('created_by', $sellerId)->select('id')));
        $signed = "CASE WHEN invoices.type = 'credit_note' THEN -invoice_lines.line_total ELSE invoice_lines.line_total END";

        $revenue = (float) $base()->sum(DB::raw($signed));
        $byMonth = $base()->selectRaw("DATE_FORMAT(invoices.invoice_date, '%Y-%m') k, SUM({$signed}) v")->groupBy('k')->orderBy('k')->pluck('v', 'k')->map(fn ($v) => (float) $v);
        $byDay = $from->diffInDays($to) <= 62 ? $base()->selectRaw("invoices.invoice_date k, SUM({$signed}) v")->groupBy('k')->orderBy('k')->pluck('v', 'k')->map(fn ($v) => (float) $v) : collect();
        $byProduct = $base()->leftJoin('products', 'products.id', '=', 'invoice_lines.product_id')
            ->selectRaw("invoice_lines.product_id, MAX(products.sku) sku, MAX(products.name) name, SUM(CASE WHEN invoices.type = 'credit_note' THEN -invoice_lines.quantity ELSE invoice_lines.quantity END) qty, SUM({$signed}) v")
            ->groupBy('invoice_lines.product_id')->orderByDesc('v')->limit(25)->get();
        $byCustomer = $base()->selectRaw("invoices.customer_id, MAX(invoices.customer_name) name, SUM({$signed}) v, COUNT(DISTINCT invoices.id) n")
            ->groupBy('invoices.customer_id')->orderByDesc('v')->limit(20)->get();
        $byBranch = $base()->leftJoin('branches', 'branches.id', '=', 'invoices.branch_id')->selectRaw("MAX(branches.name) name, SUM({$signed}) v")
            ->groupBy('invoices.branch_id')->orderByDesc('v')->get();
        $bySeller = $base()->join('sales_orders', 'sales_orders.id', '=', 'invoices.sales_order_id')->leftJoin('users', 'users.id', '=', 'sales_orders.created_by')
            ->selectRaw("sales_orders.created_by uid, MAX(CONCAT(users.first_name, ' ', users.last_name)) name, SUM({$signed}) v")->groupBy('sales_orders.created_by')->orderByDesc('v')->get();

        // Cost of goods sold from the stock ledger: sale moves in the period (value is negative on issue).
        $cogsQ = DB::table('stock_moves')->whereIn('move_type', ['sale', 'workshop'])->whereBetween('occurred_on', [$from->toDateString(), $to->toDateString()])
            ->when($branchId, fn ($q) => $q->whereIn('warehouse_id', DB::table('warehouses')->where('branch_id', $branchId)->select('id')));
        $cogs = $sellerId ? null : -(float) (clone $cogsQ)->sum('value');
        $cogsByProduct = $sellerId ? collect() : (clone $cogsQ)->selectRaw('product_id, -SUM(value) c')->groupBy('product_id')->pluck('c', 'product_id')->map(fn ($v) => (float) $v);

        // Pipeline and conversion
        $quotes = Quotation::whereBetween('quote_date', [$from->toDateString(), $to->toDateString()])->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($sellerId, fn ($q) => $q->where('created_by', $sellerId))->where('status', '!=', 'superseded');
        $sent = (clone $quotes)->whereIn('status', ['sent', 'partially_accepted', 'accepted', 'closed', 'declined', 'expired'])->count();
        $won = (clone $quotes)->whereIn('status', ['partially_accepted', 'accepted', 'closed'])->count();
        $lost = DB::table('lost_sales')->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->sum('estimated_value');

        return [
            'revenue' => $revenue, 'cogs' => $cogs, 'margin' => $cogs !== null ? $revenue - $cogs : null, 'margin_pct' => $cogs !== null && $revenue > 0 ? ($revenue - $cogs) / $revenue * 100 : null,
            'invoices' => (int) $base()->count(DB::raw('DISTINCT invoices.id')),
            'by_month' => $byMonth, 'by_day' => $byDay, 'by_product' => $byProduct, 'cogs_by_product' => $cogsByProduct, 'by_customer' => $byCustomer,
            'by_branch' => $byBranch, 'by_seller' => $bySeller, 'quotes' => (clone $quotes)->count(), 'quotes_sent' => $sent, 'quotes_won' => $won,
            'quote_conversion' => $sent ? $won / $sent * 100 : null, 'pipeline' => (float) Quotation::whereIn('status', ['approved', 'sent', 'partially_accepted'])->sum('total'),
            'lost_value' => (float) $lost, 'forecast' => $this->forecast(),
        ];
    }

    /**
     * Next three months: least-squares trend on the last 12 complete months, scaled by each calendar month's index when
     * at least 24 months exist. A planning aid, not a promise — shown with the history it came from.
     */
    public function forecast(): array
    {
        $start = now()->startOfMonth()->subMonths(24);
        $hist = Invoice::whereNotIn('status', ['draft', 'pending', 'cancelled'])->where('invoice_date', '>=', $start)->where('invoice_date', '<', now()->startOfMonth())
            ->selectRaw("DATE_FORMAT(invoice_date, '%Y-%m') k, SUM(CASE WHEN type = 'credit_note' THEN -subtotal ELSE subtotal END) v")->groupBy('k')->orderBy('k')->pluck('v', 'k')->map(fn ($v) => (float) $v);
        $last12 = $hist->slice(-12);
        $n = $last12->count();
        if ($n < 3) {
            return ['history' => $hist, 'next' => [], 'note' => 'Needs at least 3 months of invoices.'];
        }
        $ys = $last12->values()->all();
        $xbar = ($n - 1) / 2;
        $ybar = array_sum($ys) / $n;
        $sxy = $sxx = 0.0;
        foreach ($ys as $i => $y) {
            $sxy += ($i - $xbar) * ($y - $ybar);
            $sxx += ($i - $xbar) ** 2;
        }
        $slope = $sxx ? $sxy / $sxx : 0;
        $seasonal = $hist->count() >= 24;
        $avg = $hist->avg() ?: 1;
        $next = [];
        for ($h = 1; $h <= 3; $h++) {
            $m = now()->startOfMonth()->addMonths($h - 1);
            $v = max(0, $ybar + $slope * ($n - 1 + $h - $xbar));
            if ($seasonal) {
                $same = $hist->filter(fn ($val, $k) => substr($k, 5, 2) === $m->format('m'));
                $v *= $same->isNotEmpty() ? max(0.5, min(1.5, $same->avg() / $avg)) : 1;
            }
            $next[$m->format('Y-m')] = round($v, 0);
        }

        return ['history' => $hist, 'next' => $next, 'note' => $seasonal ? 'Trend × seasonal index (24 months of history).' : 'Linear trend of the last ' . $n . ' months.'];
    }
}
