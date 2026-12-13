<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Finance\InsightService;
use App\Support\SimpleSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** M001 Cash today and M002 Sales analytics. */
class InsightController extends Controller
{
    public function __construct(private InsightService $insights) {}

    public function cash(Request $request)
    {
        $day = $this->date($request->query('date')) ?? today();
        $day = $day->isFuture() ? today() : $day;
        $branch = $request->query('branch') ?: null;

        return view('insights.cash', ['day' => $day, 'branch' => $branch, 'd' => $this->insights->cashToday($day, $branch),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'), 'methods' => config('finance.payments.methods')]);
    }

    public function sales(Request $request)
    {
        $user = $request->user();
        $preset = $request->query('period', 'this_month');
        [$from, $to] = match ($preset) {
            'last_month'   => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => [now()->startOfQuarter(), today()],
            'ytd'          => [now()->startOfYear(), today()],
            'last_12'      => [now()->subMonths(11)->startOfMonth(), today()],
            'custom'       => [$this->date($request->query('from')) ?? now()->startOfMonth(), $this->date($request->query('to')) ?? today()],
            default        => [now()->startOfMonth(), today()],
        };
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $allSellers = app(AccessService::class)->allows($user, 'insights.all_sellers');
        $seller = $allSellers ? ($request->query('seller') ?: null) : $user->id;
        $branch = $request->query('branch') ?: null;
        $d = $this->insights->sales($from, $to, $branch, $seller);

        if ($request->query('export')) {
            return SimpleSheet::download('sales-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.xlsx', 'Products', ['SKU', 'Product', 'Qty', 'Revenue (excl. VAT)', 'Cost', 'Margin', 'Margin %'],
                $d['by_product']->map(function ($r) use ($d) {
                    $c = $d['cogs_by_product'][$r->product_id] ?? null;

                    return [$r->sku, $r->name, round((float) $r->qty, 2), round((float) $r->v, 2), $c !== null ? round($c, 2) : '', $c !== null ? round($r->v - $c, 2) : '', $c !== null && $r->v > 0 ? round(($r->v - $c) / $r->v * 100, 1) : ''];
                })->all(), ['Sales ' . $from->format('d M Y') . ' – ' . $to->format('d M Y') . ' · top 25 products']);
        }

        return view('insights.sales', ['d' => $d, 'from' => $from, 'to' => $to, 'preset' => $preset, 'branch' => $branch, 'seller' => $seller, 'allSellers' => $allSellers,
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'sellers' => $allSellers ? User::whereIn('id', SalesOrder::whereNotNull('created_by')->distinct()->pluck('created_by'))->get()->sortBy('name')->pluck('name', 'id') : collect()]);
    }

    private function date(?string $v): ?Carbon
    {
        try {
            return $v ? Carbon::parse($v)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
