<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\Quotation;
use App\Models\ServiceJob;
use App\Models\Setting;
use App\Models\Task;
use App\Services\Access\AccessService;
use App\Services\Dashboard\KpiService;
use App\Services\Settings\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

/**
 * Role-based dashboard. Everyone gets "My work" (their tasks, approvals and role-specific queues); below it, the owner
 * command-centre areas, each showing only the KPIs the user's permissions allow. A cashier sees cash; a technician sees
 * their jobs; the owner sees all ten areas.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, SettingsService $settings, KpiService $kpis, AccessService $access): View
    {
        $user = $request->user();
        $localNow = now($settings->get('preferences.timezone'));
        $greeting = match (true) {
            $localNow->hour < 12 => 'Good morning',
            $localNow->hour < 17 => 'Good afternoon',
            default              => 'Good evening',
        };

        // Branch scope: users whose roles are all branch-bound only see their branches.
        $allowed = $kpis->branchesFor($user);
        $branches = Branch::where('is_active', true)->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('name')->pluck('name', 'id');
        $branch = $request->query('branch');
        if ($allowed !== null && ! in_array($branch, $allowed, true)) {
            $branch = $allowed === [] ? 'no-branch' : (count($allowed) === 1 ? $allowed[0] : ($branch && in_array($branch, $allowed, true) ? $branch : $allowed[0]));   // no branch assigned → branch figures show zero
        }
        $branch = $branch ?: null;

        $defs = $kpis->visible($user);
        $values = $kpis->values($defs, $branch, $request->boolean('refresh'));
        $areas = collect(config('dashboard.areas'))->map(fn ($a, $key) => $a + ['key' => $key,
            'kpis' => collect($defs)->where('area', $key)->map(fn ($k) => $k + $values[$k['key']])->values()])
            ->filter(fn ($a) => $a['kpis']->isNotEmpty());
        $alerts = $areas->flatMap(fn ($a) => $a['kpis'])->where('status', 'bad')->values();

        return view('dashboard', [
            'greeting' => $greeting, 'localNow' => $localNow, 'branch' => $branch, 'branches' => $branches, 'allBranches' => $allowed === null,
            'areas' => $areas, 'alerts' => $alerts, 'refreshedAt' => collect($values)->pluck('at')->filter()->min(),
            'my' => $this->myWork($user, $access),
            'roles' => $user->roles()->pluck('name'),
            'admin' => Gate::allows('settings.manage') ? $this->setup($settings) : null,
            'activity' => Gate::allows('audit.view') ? AuditLog::query()->orderByDesc('seq')->limit(8)->get() : collect(),
            'canTargets' => Gate::allows('dashboard.kpis'),
            'charts' => app(\App\Services\Dashboard\ChartService::class)->for($user, $branch, $request->boolean('refresh')),
        ]);
    }

    /** The user's own queues. Each block appears only for the roles that work it. */
    private function myWork($user, AccessService $access): array
    {
        $safe = function (callable $fn, $fallback = null) {
            try {
                return $fn();
            } catch (Throwable $e) {
                report($e);

                return $fallback;
            }
        };
        $can = fn (string $p) => $user->is_platform_admin || $access->allows($user, $p);
        $held = $access->heldKeys($user);

        $tasks = $safe(fn () => Task::query()->open()->visibleTo($user, $held)->orderByRaw('due_at IS NULL')->orderBy('due_at')->limit(8)->get(), collect());
        $counts = $safe(fn () => [
            'tasks' => Task::query()->open()->visibleTo($user, $held)->count(),
            'overdue' => Task::query()->open()->visibleTo($user, $held)->where('due_at', '<', now())->count(),
            'approvals' => Task::query()->open()->visibleTo($user, $held)->whereNotNull('approval_request_id')->count(),
        ], ['tasks' => 0, 'overdue' => 0, 'approvals' => 0]);

        $blocks = [];
        if ($can('workshop.technician')) {
            $blocks['jobs'] = ['title' => 'My jobs', 'url' => route('workshop.jobs.index'), 'rows' => $safe(fn () => ServiceJob::where('technician_id', $user->id)
                ->whereNotIn('status', ['released', 'cancelled', 'ready'])->with('vehicle:id,registration', 'bay:id,code')->orderBy('promised_at')->limit(8)->get()
                ->map(fn ($j) => ['label' => $j->vehicle?->registration . ' · ' . $j->number, 'meta' => (config('workflows.definitions.service_job.states.' . $j->status . '.label') ?? $j->status) . ($j->bay ? ' · ' . $j->bay->code : ''),
                    'due' => $j->promised_at, 'url' => route('workshop.jobs.show', $j)]), collect())];
        }
        if ($can('workshop.manage')) {
            $blocks['advisor'] = ['title' => 'My customers’ vehicles', 'url' => route('workshop.jobs.index'), 'rows' => $safe(fn () => ServiceJob::where('advisor_id', $user->id)
                ->whereIn('status', ['booked', 'estimating', 'awaiting_authorisation', 'ready'])->with('vehicle:id,registration', 'customer:id,name')->orderBy('booked_for')->limit(8)->get()
                ->map(fn ($j) => ['label' => $j->vehicle?->registration . ' · ' . $j->customer?->name, 'meta' => config('workflows.definitions.service_job.states.' . $j->status . '.label') ?? $j->status,
                    'due' => $j->status === 'booked' ? $j->booked_for : $j->promised_at, 'url' => route('workshop.jobs.show', $j)]), collect())];
        }
        if ($can('leads.view')) {
            $blocks['leads'] = ['title' => 'My follow-ups', 'url' => route('leads.index'), 'rows' => $safe(fn () => Lead::where('owner_id', $user->id)->whereNotIn('stage', ['won', 'lost'])
                ->whereNotNull('next_action_at')->where('next_action_at', '<=', now()->endOfDay())->orderBy('next_action_at')->limit(8)->get()
                ->map(fn ($l) => ['label' => trim(($l->company ?: $l->name) . ' — ' . $l->title, ' —'), 'meta' => $l->next_action, 'due' => $l->next_action_at, 'url' => route('leads.show', $l)]), collect())];
        }
        if ($can('quotations.view')) {
            $blocks['quotes'] = ['title' => 'My quotes expiring (3 days)', 'url' => route('quotations.index'), 'rows' => $safe(fn () => Quotation::where('created_by', $user->id)
                ->whereIn('status', ['sent', 'partially_accepted'])->whereBetween('valid_until', [today(), today()->addDays(3)])->with('customer:id,name')->orderBy('valid_until')->limit(8)->get()
                ->map(fn ($q) => ['label' => $q->number . ' · ' . $q->customer?->name, 'meta' => 'KES ' . number_format((float) $q->total, 2), 'due' => $q->valid_until, 'url' => route('quotations.show', $q)]), collect())];
        }
        if ($can('hr.leave.approve_team')) {
            $blocks['leave'] = ['title' => 'Leave to decide', 'url' => route('hr.leave.index'), 'rows' => $safe(fn () => LeaveRequest::where('status', 'pending')
                ->whereHas('employee', fn ($q) => $user->is_platform_admin || $access->allows($user, 'hr.leave.approve') ? $q : $q->whereIn('supervisor_id', \App\Models\Employee::where('user_id', $user->id)->select('id')))
                ->with('employee', 'type')->orderBy('start_date')->limit(8)->get()
                ->map(fn ($r) => ['label' => $r->employee?->name . ' · ' . $r->type?->name, 'meta' => $r->days . ' day(s) from ' . $r->start_date?->format('d M'), 'due' => $r->start_date, 'url' => route('hr.leave.show', $r)]), collect())];
        }

        $employee = $safe(fn () => $user->employee);

        return ['tasks' => $tasks, 'counts' => $counts, 'blocks' => $blocks, 'employee' => $employee];
    }

    private function setup(SettingsService $settings): array
    {
        $defaults = $settings->defaults();
        $checklist = [
            ['label' => 'Upload your logo',            'done' => filled($settings->get('branding.logo_light')) || filled($settings->get('branding.logo_dark')), 'url' => route('settings.edit', 'branding')],
            ['label' => 'Set brand colours',           'done' => $settings->get('branding.primary_color') !== $defaults['branding']['primary_color'], 'url' => route('settings.edit', 'branding')],
            ['label' => 'Add organisation legal name', 'done' => filled($settings->get('organization.legal_name')), 'url' => route('settings.edit', 'organization')],
            ['label' => 'Add KRA PIN',                 'done' => filled($settings->get('organization.kra_pin')), 'url' => route('settings.edit', 'organization')],
            ['label' => 'Review regional preferences', 'done' => Setting::where('group', 'preferences')->exists(), 'url' => route('settings.edit', 'preferences')],
        ];
        $done = collect($checklist)->where('done', true)->count();

        return ['checklist' => $checklist, 'done' => $done, 'percent' => (int) round($done / count($checklist) * 100)];
    }
}
