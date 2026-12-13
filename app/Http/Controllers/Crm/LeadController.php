<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Lead;
use App\Models\MarketingActivity;
use App\Models\SalesAgent;
use App\Models\User;
use App\Models\VehicleModel;
use App\Services\Crm\LeadService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M012 leads CRM: list, pipeline board, follow-ups, conversion. */
class LeadController extends Controller
{
    public function __construct(private LeadService $leads) {}

    public function index(Request $request): View
    {
        $board = $request->query('view') === 'board';

        return view('leads.index', [
            'board'  => $board,
            'stages' => config('crm.leads.stages'),
            'cards'  => $board ? $this->scope(Lead::query(), $request)->whereNotIn('stage', ['won', 'lost'])->with(['owner'])->orderByDesc('score')->limit(400)->get()->groupBy('stage') : collect(),
            'totals' => $this->scope(Lead::query(), $request)->whereNotIn('stage', ['won', 'lost'])->selectRaw('stage, COUNT(*) as n, SUM(estimated_value) as v')->groupBy('stage')->get()->keyBy('stage'),
            'overdue'=> $this->scope(Lead::query(), $request)->whereNotIn('stage', ['won', 'lost'])->where('next_action_at', '<', now())->count(),
        ] + $this->options());
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->scope(Lead::query()->with(['owner:id,first_name,last_name', 'branch:id,code']), $request);
        $status = $request->input('status', 'open');
        $status === 'open' ? $query->whereNotIn('stage', ['won', 'lost']) : ($status && $status !== 'all' ? $query->where('stage', $status) : null);
        foreach (['interest', 'source', 'owner_id'] as $f) {
            if (filled($v = $request->input($f))) {
                $query->where($f, $v);
            }
        }
        if ($request->boolean('overdue')) {
            $query->where('next_action_at', '<', now());
        }

        return DataTable::respond($request, $query, [
            'lead'   => ['search' => ['number', 'title', 'name', 'company', 'phone', 'email'], 'order' => 'created_at'],
            'interest' => ['order' => 'interest'],
            'value'  => ['order' => 'estimated_value'],
            'score'  => ['order' => 'score'],
            'next'   => ['order' => 'next_action_at'],
            'owner'  => [],
            'stage'  => ['order' => 'stage'],
        ], fn (Lead $l) => [
            'lead'   => '<a href="' . route('leads.show', $l) . '" class="strong">' . e($l->title) . '</a><div class="muted small">' . e($l->number) . ' · ' . e($l->name) . ($l->company ? ' · ' . e($l->company) : '') . '</div>',
            'interest' => e(config("crm.leads.interests.{$l->interest}", $l->interest)) . '<div class="muted small">' . e(config("crm.leads.sources.{$l->source}", $l->source)) . '</div>',
            'value'  => $l->estimated_value > 0 ? number_format((float) $l->estimated_value, 0) : '<span class="muted">—</span>',
            'score'  => '<span class="score score-' . ($l->score >= 60 ? 'hi' : ($l->score >= 35 ? 'mid' : 'lo')) . '">' . $l->score . '</span>',
            'next'   => $l->next_action ? '<span class="' . ($l->next_action_at?->isPast() && $l->isOpen() ? 'text-danger strong' : '') . '">' . e($l->next_action) . '</span><div class="muted small">' . e($l->next_action_at ? local_datetime($l->next_action_at) : '') . '</div>' : '<span class="muted">—</span>',
            'owner'  => e($l->owner?->name ?? 'Unassigned'),
            'stage'  => $l->stageBadge(),
            'actions'=> '<div class="actions"><a href="' . route('leads.show', $l) . '" class="btn btn-secondary btn-sm">Open</a></div>',
        ], fn (Builder $q) => $q->orderByRaw('next_action_at IS NULL')->orderBy('next_action_at'));
    }

    public function create(Request $request): View
    {
        return view('leads.create', ['lead' => new Lead(['interest' => $request->query('interest', 'parts'), 'source' => 'walk_in', 'owner_id' => $request->user()->id,
            'phone' => $request->query('phone'), 'name' => $request->query('name')])] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $lead = $this->leads->create($data, $request->user(), $request->boolean('confirm_new'));
        if ($request->filled('conversation_id') && ($c = \App\Models\Conversation::find($request->input('conversation_id')))) {
            $c->forceFill(['lead_id' => $lead->id])->save();
        }

        return redirect()->route('leads.show', $lead)->with('status', "{$lead->number} created — first contact due " . local_datetime($lead->next_action_at) . '.');
    }

    public function show(Lead $lead): View
    {
        $this->authorizeLead($lead);
        $lead->load(['owner', 'agent', 'branch', 'vehicleModel.make', 'activity', 'customer', 'party', 'creator', 'activities.user', 'quotations', 'deals']);

        return view('leads.show', ['lead' => $lead, 'duplicates' => $lead->isOpen() ? $this->leads->duplicates($lead->only(['phone', 'email']), $lead->id) : collect(),
            'conversation' => $lead->party_id ? \App\Models\Conversation::where('party_id', $lead->party_id)->first() : null] + $this->options());
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorizeLead($lead);
        $this->leads->update($lead, $this->validated($request), $request->user());

        return redirect()->route('leads.show', $lead)->with('status', 'Lead saved.');
    }

    public function log(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorizeLead($lead);
        $data = $request->validate([
            'kind'           => ['required', Rule::in(array_keys(config('crm.leads.activity_kinds')))],
            'body'           => ['required', 'string', 'max:5000'],
            'stage'          => ['nullable', Rule::in(['new', 'contacted', 'qualified', 'proposal'])],
            'next_action'    => ['nullable', 'string', 'max:190', 'required_with:next_action_at'],
            'next_action_at' => ['nullable', 'date', 'after:now', 'required_with:next_action'],
        ], ['next_action_at.required_with' => 'When is the next action due?']);
        $this->leads->log($lead, $data, $request->user());

        return redirect()->route('leads.show', $lead)->with('status', 'Logged.' . (filled($data['next_action'] ?? null) ? ' Next action set.' : ' No next action — set one to keep the lead moving.'));
    }

    public function lose(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorizeLead($lead);
        $data = $request->validate(['lost_reason' => ['required', Rule::in(array_keys(config('crm.leads.lost_reasons')))], 'lost_note' => ['nullable', 'string', 'max:255']]);
        $this->leads->lose($lead, $data['lost_reason'], $data['lost_note'] ?? null, $request->user());

        return redirect()->route('leads.show', $lead)->with('status', "{$lead->number} closed as lost.");
    }

    /** FR-04: park the lead until a date. */
    public function defer(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorizeLead($lead);
        $data = $request->validate([
            'defer_reason'   => ['required', Rule::in(array_keys(config('crm.leads.defer_reasons')))],
            'deferred_until' => ['required', 'date', 'after:today', 'before:' . now()->addYear()->toDateString()],
            'defer_note'     => ['nullable', 'string', 'max:255'],
        ]);
        $this->leads->defer($lead, $data['defer_reason'], \Illuminate\Support\Carbon::parse($data['deferred_until']), $data['defer_note'] ?? null, $request->user());

        return redirect()->route('leads.show', $lead)->with('status', "{$lead->number} deferred until " . $lead->deferred_until->format('d M Y') . ' — it re-opens automatically.');
    }

    public function win(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorizeLead($lead);
        $this->leads->win($lead, $request->user(), $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null);

        return redirect()->route('leads.show', $lead)->with('status', "{$lead->number} won.");
    }

    public function convert(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorizeLead($lead);
        Gate::authorize('customers.manage');
        $customer = $this->leads->convert($lead, $request->user());
        if ($request->input('then') === 'quote' && Gate::allows('quotations.create')) {
            return redirect()->route('quotations.create', ['customer' => $customer->id, 'lead' => $lead->id]);
        }

        return redirect()->route('leads.show', $lead)->with('status', "Customer {$customer->code} linked.");
    }

    /* ------------------------------------------------------------------ */

    private function scope(Builder $q, Request $request): Builder
    {
        if (! $request->user()->can('leads.view_all') || $request->boolean('mine')) {
            $q->where(fn ($w) => $w->where('owner_id', $request->user()->id)->orWhereNull('owner_id'));
        }

        return $q;
    }

    private function authorizeLead(Lead $lead): void
    {
        abort_unless(request()->user()->can('leads.view_all') || in_array($lead->owner_id, [null, request()->user()->id], true), 403);
    }

    private function options(): array
    {
        return [
            'owners'     => User::where('is_active', true)->orderBy('first_name')->get()->mapWithKeys(fn ($u) => [$u->id => $u->name]),
            'branches'   => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'models'     => VehicleModel::with('make')->orderBy('name')->get()->mapWithKeys(fn ($m) => [$m->id => trim(($m->make?->name ?? '') . ' ' . $m->name)])->sort(),
            'agents'     => SalesAgent::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'activities' => MarketingActivity::whereHas('plan', fn ($q) => $q->where('week_start', '>=', now()->subWeeks(8)))->orderByDesc('created_at')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->code} — {$a->title}"]),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title'                 => ['required', 'string', 'max:190'],
            'interest'              => ['required', Rule::in(array_keys(config('crm.leads.interests')))],
            'name'                  => ['required', 'string', 'max:150'],
            'company'               => ['nullable', 'string', 'max:150'],
            'phone'                 => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/', 'required_without:email'],
            'email'                 => ['nullable', 'email', 'max:150'],
            'source'                => ['required', Rule::in(array_keys(config('crm.leads.sources')))],
            'marketing_activity_id' => ['nullable', Rule::exists('marketing_activities', 'id')],
            'campaign_code'         => ['nullable', 'string', 'max:30'],
            'vehicle_model_id'      => ['nullable', Rule::exists('vehicle_models', 'id')],
            'estimated_value'       => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'owner_id'              => ['nullable', Rule::exists('users', 'id')],
            'agent_id'              => ['nullable', Rule::exists('sales_agents', 'id')],
            'branch_id'             => ['nullable', Rule::exists('branches', 'id')],
        ], ['phone.required_without' => 'Enter a phone number or an email.']);
        $data['estimated_value'] = (float) ($data['estimated_value'] ?? 0);
        if (! $request->user()->can('leads.view_all')) {
            unset($data['owner_id']);   // only managers reassign
        }

        return $data;
    }
}
