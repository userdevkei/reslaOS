<?php

namespace App\Services\Dashboard;

use App\Models\User;
use App\Services\Access\AccessService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Dashboard charts (trends behind the KPI tiles). Each chart needs a permission, follows the branch filter
 * and is cached like the KPIs (config dashboard.cache_minutes).
 */
class ChartService
{
    public function __construct(private AccessService $access) {}

    /** @return array<int, array> charts the user may see, in display order */
    public function for(User $user, ?string $branch, bool $fresh = false): array
    {
        $can = fn (string $p) => $user->is_platform_admin || $this->access->allows($user, $p);
        $defs = [
            'sales_30d'  => ['insights.sales', 'Revenue, last 30 days', 'Invoiced excl. VAT, net of credit notes, per day', 'bar', 'money', 'insights.sales'],
            'cash_30d'   => ['insights.cash', 'Cash received, last 30 days', 'Posted receipts per day, all methods', 'bar', 'money', 'insights.cash'],
            'aging'      => ['collections.view', 'Receivables by age', 'Unpaid invoice balances by days past due', 'hbar', 'money', 'collections.aging'],
            'pipeline'   => ['quotations.view', 'Quotations, last 90 days', 'Value incl. VAT by status', 'hbar', 'money', 'quotations.index'],
            'stock_cat'  => ['stock.view', 'Stock value by category', 'Top categories at weighted-average cost (all branches)', 'hbar', 'money', 'stock.index'],
        ];
        $out = [];
        foreach ($defs as $key => [$perm, $title, $sub, $type, $unit, $route]) {
            if (! $can($perm) || ($key === 'stock_cat' && $branch)) {
                continue;
            }
            $ck = "dash.chart.{$key}." . ($branch ?: 'all');
            if ($fresh) {
                Cache::forget($ck);
            }
            try {
                $rows = Cache::remember($ck, now()->addMinutes((int) config('dashboard.cache_minutes', 5)), fn () => $this->{$this->method($key)}($branch));
            } catch (Throwable $e) {
                report($e);
                continue;
            }
            $out[] = ['key' => $key, 'title' => $title, 'sub' => $sub, 'type' => $type, 'unit' => $unit, 'rows' => $rows,
                'total' => array_sum(array_column($rows, 'value')), 'url' => rescue(fn () => route($route), null, false)];
        }

        return $out;
    }

    private function method(string $key): string
    {
        return lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $key))));
    }

    /** One row per day for the last 30 days (zeros included). */
    private function days(array $byDate): array
    {
        $rows = [];
        for ($d = today()->subDays(29); $d->lte(today()); $d->addDay()) {
            $k = $d->toDateString();
            $rows[] = ['label' => $d->format('d M'), 'short' => $d->format('j'), 'value' => round((float) ($byDate[$k] ?? 0), 2)];
        }

        return $rows;
    }

    private function sales30d(?string $b): array
    {
        $rows = DB::table('invoice_lines')->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->whereNotIn('invoices.status', ['draft', 'pending', 'cancelled'])->where('invoices.invoice_date', '>=', today()->subDays(29)->toDateString())
            ->when($b, fn ($q) => $q->where('invoices.branch_id', $b))
            ->groupBy('invoices.invoice_date')
            ->selectRaw("invoices.invoice_date d, SUM(CASE WHEN invoices.type = 'credit_note' THEN -invoice_lines.line_total ELSE invoice_lines.line_total END) v")
            ->pluck('v', 'd')->mapWithKeys(fn ($v, $d) => [Carbon::parse($d)->toDateString() => $v])->all();

        return $this->days($rows);
    }

    private function cash30d(?string $b): array
    {
        $rows = DB::table('payments')->where('status', 'posted')->where('received_on', '>=', today()->subDays(29)->toDateString())
            ->when($b, fn ($q) => $q->where('branch_id', $b))->groupBy('received_on')->selectRaw('received_on d, SUM(amount) v')
            ->pluck('v', 'd')->mapWithKeys(fn ($v, $d) => [Carbon::parse($d)->toDateString() => $v])->all();

        return $this->days($rows);
    }

    private function aging(?string $b): array
    {
        $buckets = ['Not yet due' => 0, '1–30 days' => 0, '31–60 days' => 0, '61–90 days' => 0, 'Over 90 days' => 0];
        $open = DB::table('invoices')->where('type', 'invoice')->whereNotIn('status', ['draft', 'pending', 'cancelled', 'paid'])->where('balance', '>', 0)
            ->when($b, fn ($q) => $q->where('branch_id', $b))->get(['due_date', 'balance']);
        foreach ($open as $i) {
            $late = $i->due_date ? (int) Carbon::parse($i->due_date)->startOfDay()->diffInDays(today(), false) : 0;
            $k = match (true) { $late <= 0 => 'Not yet due', $late <= 30 => '1–30 days', $late <= 60 => '31–60 days', $late <= 90 => '61–90 days', default => 'Over 90 days' };
            $buckets[$k] += (float) $i->balance;
        }
        $tone = ['Not yet due' => 'ok', '1–30 days' => 'neutral', '31–60 days' => 'warn', '61–90 days' => 'bad', 'Over 90 days' => 'bad'];

        return collect($buckets)->map(fn ($v, $k) => ['label' => $k, 'value' => round($v, 2), 'tone' => $tone[$k]])->values()->all();
    }

    private function pipeline(?string $b): array
    {
        $names = ['draft' => 'Draft', 'pending_approval' => 'Pending approval', 'approved' => 'Ready to send', 'sent' => 'Sent', 'partially_accepted' => 'Partly accepted',
            'accepted' => 'Accepted', 'declined' => 'Declined', 'expired' => 'Expired'];
        $tone = ['accepted' => 'ok', 'partially_accepted' => 'ok', 'declined' => 'bad', 'expired' => 'warn'];
        $rows = DB::table('quotations')->where('quote_date', '>=', today()->subDays(90)->toDateString())->whereIn('status', array_keys($names))
            ->when($b, fn ($q) => $q->where('branch_id', $b))->groupBy('status')->selectRaw('status, SUM(total) v, COUNT(*) n')->get()->keyBy('status');

        return collect($names)->filter(fn ($n, $s) => isset($rows[$s]))
            ->map(fn ($n, $s) => ['label' => $n, 'value' => round((float) $rows[$s]->v, 2), 'note' => $rows[$s]->n . ' quote' . ($rows[$s]->n == 1 ? '' : 's'), 'tone' => $tone[$s] ?? 'neutral'])
            ->values()->all();
    }

    private function stockCat(?string $b): array
    {
        $cats = DB::table('categories')->get(['id', 'parent_id', 'name'])->keyBy('id');
        $root = function (?string $id) use ($cats) {
            for ($i = 0; $id && $i < 10 && ($c = $cats[$id] ?? null); $i++) {
                if (! $c->parent_id) {
                    return $c->name;
                }
                $id = $c->parent_id;
            }

            return 'Uncategorised';
        };
        $sum = [];
        foreach (DB::table('product_costs')->join('products', 'products.id', '=', 'product_costs.product_id')->where('product_costs.value', '>', 0)
            ->groupBy('products.category_id')->selectRaw('products.category_id c, SUM(product_costs.value) v')->get() as $r) {
            $name = $root($r->c);
            $sum[$name] = ($sum[$name] ?? 0) + (float) $r->v;
        }
        arsort($sum);
        $top = array_slice($sum, 0, 7, true);
        if (count($sum) > 7) {
            $top['Other'] = array_sum(array_slice($sum, 7));
        }

        return collect($top)->map(fn ($v, $k) => ['label' => $k, 'value' => round($v, 2)])->values()->all();
    }
}
