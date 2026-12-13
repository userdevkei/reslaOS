<?php

namespace App\Services\Dashboard;

use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Finance\PaymentService;
use App\Services\Settings\SettingsService;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Governed KPI layer for the role-based dashboard. One formula per KPI (config/dashboard.php), computed here only, cached
 * for a few minutes per branch, returned with its definition, owner, target, alert state, refresh time and drill-down.
 * A KPI that fails to compute shows as unavailable; it never takes the dashboard down.
 */
class KpiService
{
    public function __construct(private AccessService $access, private SettingsService $settings) {}

    /** KPI definitions this user may see, with owner-set targets applied. */
    public function visible(User $user): array
    {
        $out = [];
        foreach (config('dashboard.kpis') as $key => $k) {
            if ($user->is_platform_admin || $this->access->allows($user, $k['permission'])) {
                $out[$key] = $this->definition($key, $k);
            }
        }

        return $out;
    }

    public function definition(string $key, array $k): array
    {
        $o = $this->overrides()[$key] ?? [];
        if (array_key_exists('target', $o)) {
            $k['target'] = $o['target'];
        }
        if (! empty($o['alert_op']) && isset($o['alert_value']) && $o['alert_value'] !== '') {
            $k['alert'] = [$o['alert_op'], (float) $o['alert_value']];
        } elseif (array_key_exists('alert_op', $o) && $o['alert_op'] === '') {
            unset($k['alert']);
        }

        return $k + ['key' => $key, 'target' => null, 'alert' => null];
    }

    public function overrides(): array
    {
        $raw = $this->settings->get('kpi.targets');
        $a = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($a) ? $a : [];
    }

    /**
     * Values for the given definitions.
     *
     * @return array<string, array{value: float|null, status: string, at: Carbon|null, url: string|null}>
     */
    public function values(array $defs, ?string $branchId, bool $fresh = false): array
    {
        $ttl = now()->addMinutes((int) config('dashboard.cache_minutes', 5));
        $out = [];
        foreach ($defs as $key => $k) {
            $ck = 'kpi:' . $key . ':' . ($branchId ?? 'all');
            if ($fresh) {
                Cache::forget($ck);
            }
            $row = Cache::remember($ck, $ttl, function () use ($key, $branchId) {
                try {
                    return ['value' => $this->compute($key, $branchId), 'at' => now()->toIso8601String()];
                } catch (Throwable $e) {
                    Log::warning("KPI {$key} failed: " . $e->getMessage());

                    return ['value' => null, 'at' => now()->toIso8601String()];
                }
            });
            $out[$key] = ['value' => $row['value'], 'at' => Carbon::parse($row['at']), 'status' => $this->status($row['value'], $k['alert'] ?? null), 'url' => $this->url($k['drill'] ?? null, $branchId)];
        }

        return $out;
    }

    public function status(?float $v, ?array $alert): string
    {
        if ($v === null) {
            return 'na';
        }
        if (! $alert) {
            return 'neutral';
        }
        [$op, $n] = $alert;
        $n = (float) $n;
        if ($op === '>') {
            return $v > $n ? 'bad' : ($n > 0 && $v > $n * 0.9 ? 'warn' : 'ok');
        }

        return $v < $n ? 'bad' : ($v < $n * 1.1 ? 'warn' : 'ok');
    }

    private function url(?array $drill, ?string $branchId): ?string
    {
        if (! $drill || ! Route::has($drill[0])) {
            return null;
        }
        try {
            return route($drill[0], ($drill[1] ?? []) + array_filter(['branch' => $branchId]));
        } catch (Throwable) {
            return null;
        }
    }

    /* ---------------- formulas ---------------- */

    private function compute(string $key, ?string $b): ?float
    {
        $t = today();
        $by = fn ($q, string $col = 'branch_id') => $q->when($b, fn ($w) => $w->where($col, $b));
        $t_ = fn (string $table) => $by(DB::table($table));
        $openLeads = fn () => $t_('leads')->whereNotIn('stage', ['won', 'lost']);
        $awaitingDelivery = fn () => $t_('sales_orders')->where('status', 'confirmed')->where('fulfilment', '!=', 'delivered');
        $openInv = fn () => $t_('invoices')->where('type', 'invoice')->whereNotIn('status', ['draft', 'pending', 'cancelled', 'paid'])->where('balance', '>', 0);
        $whBranch = fn ($q, string $col = 'warehouse_id') => $q->when($b, fn ($w) => $w->whereIn($col, DB::table('warehouses')->where('branch_id', $b)->select('id')));
        $available = fn () => $whBranch(DB::table('stock_balances'))->where('state', 'available')->groupBy('product_id')->selectRaw('product_id, SUM(quantity) q');
        $stocked = fn () => DB::table('products')->where('product_type', 'stock')->where('status', 'active');

        return match ($key) {
            'sales.leads_open'       => $openLeads()->count(),
            'sales.leads_stale'      => $openLeads()->where(fn ($q) => $q->whereNull('owner_id')->orWhere('next_action_at', '<', now()))->count(),
            'sales.quotes_open'      => (float) $t_('quotations')->whereIn('status', ['approved', 'sent', 'partially_accepted'])->whereDate('valid_until', '>=', $t)->sum('total'),
            'sales.quote_conversion' => $this->pct(
                $t_('quotations')->where('quote_date', '>=', $t->copy()->subDays(30))->whereIn('status', ['partially_accepted', 'accepted', 'closed'])->count(),
                $t_('quotations')->where('quote_date', '>=', $t->copy()->subDays(30))->whereIn('status', ['sent', 'partially_accepted', 'accepted', 'closed', 'declined', 'expired'])->count()),
            'sales.orders_today'     => (float) $t_('sales_orders')->whereIn('status', ['confirmed', 'completed'])->whereDate('confirmed_at', $t)->sum('total'),
            'sales.lost_30d'         => (float) $t_('lost_sales')->where('occurred_at', '>=', $t->copy()->subDays(30))->sum('estimated_value'),
            'sales.vehicle_deals'    => $t_('vehicle_deals')->whereNotIn('stage', ['handed_over', 'lost'])->count(),

            'profit.revenue_mtd'     => $this->revenue($t->copy()->startOfMonth(), $t, $b),
            'profit.margin_mtd'      => $this->marginPct($t->copy()->startOfMonth(), $t, $b),
            'profit.discount_mtd'    => (float) $t_('sales_orders')->whereIn('status', ['confirmed', 'completed'])->where('confirmed_at', '>=', $t->copy()->startOfMonth())->sum('discount_total'),
            'profit.below_floor_30d' => $t_('quotations')->where('below_floor', true)->where('quote_date', '>=', $t->copy()->subDays(30))->count(),

            'cash.received_today'    => (float) $t_('payments')->where('status', 'posted')->whereDate('received_on', $t)->sum('amount'),
            'cash.receivable'        => (float) $openInv()->sum('balance'),
            'cash.overdue_pct'       => $this->pct((float) $openInv()->whereDate('due_date', '<', $t)->sum('balance'), (float) $openInv()->sum('balance')),
            'cash.unreconciled'      => DB::table('bank_lines')->where('status', 'unmatched')
                                            ->when($b, fn ($q) => $q->whereIn('bank_account_id', DB::table('bank_accounts')->where(fn ($w) => $w->where('branch_id', $b)->orWhereNull('branch_id'))->select('id')))->count(),
            'cash.mpesa_unreceipted' => app(PaymentService::class)->unmatchedMpesa()->count(),
            'cash.on_account'        => (float) $t_('payments')->where('status', 'posted')->sum('unallocated'),

            'stock.stockouts'        => $stocked()->where('reorder_level', '>', 0)
                                            ->leftJoinSub($available(), 'a', 'a.product_id', '=', 'products.id')->whereRaw('COALESCE(a.q, 0) <= 0')->count(),
            'stock.below_reorder'    => $stocked()->where('reorder_level', '>', 0)
                                            ->leftJoinSub($available(), 'a', 'a.product_id', '=', 'products.id')->whereRaw('COALESCE(a.q, 0) < products.reorder_level')->count(),
            'stock.quarantine'       => $whBranch(DB::table('stock_balances'))->whereIn('state', ['quarantine', 'damaged'])->where('quantity', '>', 0)->count(),
            'stock.dead_value'       => $b ? null : (float) DB::table('product_costs')->where('quantity', '>', 0)
                                            ->where(fn ($q) => $q->whereNull('last_issued_at')->orWhere('last_issued_at', '<', now()->subDays(180)))
                                            ->where(fn ($q) => $q->whereNull('last_received_at')->orWhere('last_received_at', '<', now()->subDays(180)))->sum('value'),
            'stock.value'            => $b ? null : (float) DB::table('product_costs')->sum('value'),

            'sourcing.po_pending'    => $whBranch(DB::table('purchase_orders'))->where('status', 'submitted')->count(),
            'sourcing.po_late'       => $whBranch(DB::table('purchase_orders'))->whereIn('status', ['approved', 'partially_received'])->whereDate('expected_date', '<', $t)->count(),
            'sourcing.commitments'   => (float) $whBranch(DB::table('purchase_orders'))->whereIn('status', ['approved', 'partially_received'])->sum('total_base'),
            'sourcing.rfqs_open'     => $t_('partner_rfqs')->where('status', 'open')->count(),
            'sourcing.oem_late'      => DB::table('oem_orders')->whereDate('eta', '<', $t)->whereNotIn('status', ['received', 'cancelled', 'closed'])->count(),

            'delivery.awaiting'      => $awaitingDelivery()->count(),
            'delivery.late'          => $awaitingDelivery()->whereDate('required_date', '<', $t)->count(),
            'delivery.custody_exceptions' => $t_('gate_movements')->where('override', true)->where('occurred_at', '>=', now()->subDays(7))->count(),
            'delivery.on_site'       => app(\App\Services\Workshop\GateService::class)->onSite($b)->count(),

            'workshop.wip'           => $t_('service_jobs')->whereIn('status', ['in_progress', 'on_hold', 'quality_check'])->count(),
            'workshop.utilisation'   => $this->pct(
                $t_('workshop_bays')->where('is_active', true)->whereIn('id', DB::table('service_jobs')->whereIn('status', ['in_progress', 'on_hold', 'quality_check'])->whereNotNull('bay_id')->select('bay_id'))->count(),
                $t_('workshop_bays')->where('is_active', true)->count()),
            'workshop.blocked'       => $t_('service_jobs')->whereIn('status', ['awaiting_authorisation', 'on_hold'])->count(),
            'workshop.ready'         => $t_('service_jobs')->where('status', 'ready')->count(),
            'workshop.late'          => $t_('service_jobs')->whereIn('status', ['troubleshooting', 'estimating', 'awaiting_authorisation', 'authorised', 'in_progress', 'on_hold', 'quality_check'])->where('promised_at', '<', now())->count(),
            'workshop.qc_fail'       => $this->qcFail($b),
            'workshop.efficiency'    => $this->efficiency($b),

            'people.headcount'       => $t_('employees')->where('status', 'active')->count(),
            'people.on_leave'        => $t_('leave_requests')->where('status', 'approved')->whereDate('start_date', '<=', $t)->whereDate('end_date', '>=', $t)->count(),
            'people.absent'          => DB::table('attendance_records')->whereDate('date', $t)->where('status', 'absent')
                                            ->when($b, fn ($q) => $q->whereIn('employee_id', DB::table('employees')->where('branch_id', $b)->select('id')))->count(),
            'people.leave_pending'   => $t_('leave_requests')->where('status', 'pending')->count(),
            'people.docs_expiring'   => DB::table('employee_documents')->whereNotNull('expires_on')->whereDate('expires_on', '<=', $t->copy()->addDays(30))
                                            ->whereIn('employee_id', $t_('employees')->where('status', 'active')->select('id'))->count(),
            'people.probation'       => $t_('employees')->where('status', 'active')->whereNull('confirmed_on')->whereNotNull('probation_end')->whereDate('probation_end', '<=', $t->copy()->addDays(30))->count(),

            'customer.unread'        => DB::table('conversations')->where('unread', '>', 0)->count(),
            'customer.waiting'       => DB::table('conversations')->where('unread', '>', 0)->where('last_inbound_at', '<', now()->subHours(2))->count(),
            'customer.credit_requests' => DB::table('customer_credit_requests')->where('status', 'pending')->count(),
            'customer.promises_broken' => DB::table('collection_notes')->where('promise_status', 'open')->whereDate('promise_date', '<', $t)->count(),

            'system.backup_age'      => ($last = DB::table('backup_runs')->where('status', 'succeeded')->max('finished_at')) ? round(Carbon::parse($last)->diffInMinutes(now()) / 60, 1) : null,
            'system.integration_errors' => \App\Models\IntegrationLog::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
            'system.outbox_backlog'  => \App\Models\OutboxEvent::where(fn ($q) => $q->whereIn('status', ['failed', 'dead'])->orWhere(fn ($w) => $w->where('status', 'pending')->where('created_at', '<', now()->subMinutes(15))))->count(),
            'system.etims_unsigned'  => $t_('invoices')->whereIn('etims_status', ['manual', 'pending', 'failed'])->whereNotIn('status', ['draft', 'pending', 'cancelled'])->count(),

            default => null,
        };
    }

    private function pct(float $num, float $den): ?float
    {
        return $den > 0 ? round($num / $den * 100, 1) : null;
    }

    private function revenue(Carbon $from, Carbon $to, ?string $b): float
    {
        return (float) DB::table('invoice_lines')->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->whereNotIn('invoices.status', ['draft', 'pending', 'cancelled'])->whereBetween('invoices.invoice_date', [$from->toDateString(), $to->toDateString()])
            ->when($b, fn ($q) => $q->where('invoices.branch_id', $b))
            ->sum(DB::raw("CASE WHEN invoices.type = 'credit_note' THEN -invoice_lines.line_total ELSE invoice_lines.line_total END"));
    }

    private function marginPct(Carbon $from, Carbon $to, ?string $b): ?float
    {
        $rev = $this->revenue($from, $to, $b);
        $cogs = -(float) DB::table('stock_moves')->whereIn('move_type', ['sale', 'workshop'])->whereBetween('occurred_on', [$from->toDateString(), $to->toDateString()])
            ->when($b, fn ($q) => $q->whereIn('warehouse_id', DB::table('warehouses')->where('branch_id', $b)->select('id')))->sum('value');

        return $rev > 0 ? round(($rev - $cogs) / $rev * 100, 1) : null;
    }

    private function qcFail(?string $b): ?float
    {
        $q = fn () => DB::table('service_job_inspections')->where('stage', 'qc')->where('created_at', '>=', now()->subDays(30))
            ->when($b, fn ($w) => $w->whereIn('service_job_id', DB::table('service_jobs')->where('branch_id', $b)->select('id')));

        return $this->pct($q()->where('passed', false)->count(), $q()->count());
    }

    private function efficiency(?string $b): ?float
    {
        $jobs = DB::table('service_jobs')->where('status', 'released')->where('released_at', '>=', now()->subDays(30))->when($b, fn ($w) => $w->where('branch_id', $b))->select('id');
        $sold = (float) DB::table('service_job_lines')->whereIn('service_job_id', $jobs)->where('type', 'labour')->where('status', 'authorised')->sum('quantity');
        $clocked = (float) DB::table('service_job_time_logs')->whereIn('service_job_id', $jobs)->sum('minutes') / 60;

        return $this->pct($sold, $clocked);
    }

    /** Branches the user may filter on (null = all branches). Same rule as record visibility (BR22). */
    public function branchesFor(User $user): ?array
    {
        return app(\App\Support\Scope\BranchContext::class)->forUser($user);
    }
}
