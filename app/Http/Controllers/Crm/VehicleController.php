<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\AgentCommission;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\SalesAgent;
use App\Models\User;
use App\Models\VehicleDeal;
use App\Models\VehicleModel;
use App\Services\Access\AccessService;
use App\Services\Crm\VehicleSalesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** M024 vehicle sales: deals pipeline, agents, commissions. */
class VehicleController extends Controller
{
    public function __construct(private VehicleSalesService $vehicles) {}

    public function index(Request $request): View
    {
        $stage = $request->query('stage') ?: 'open';
        $deals = VehicleDeal::with(['customer:id,name', 'agent:id,name', 'vehicleModel.make', 'lead:id,name,number'])
            ->when($stage === 'open', fn ($q) => $q->whereNotIn('stage', ['handed_over', 'lost']))
            ->when(! in_array($stage, ['open', 'all'], true), fn ($q) => $q->where('stage', $stage))
            ->latest()->limit(400)->get();

        return view('vehicles.index', ['deals' => $deals, 'stage' => $stage,
            'funnel' => VehicleDeal::selectRaw('stage, COUNT(*) as n, SUM(COALESCE(final_price, quoted_price, budget, 0) * quantity) as v')->groupBy('stage')->get()->keyBy('stage'),
            'leads'  => Lead::where('interest', 'vehicle')->whereNotIn('stage', ['won', 'lost'])->whereDoesntHave('deals')->latest()->limit(50)->get()] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        $deal = $this->vehicles->open($this->validated($request) + $request->validate(['lead_id' => ['nullable', Rule::exists('leads', 'id')]]), $request->user());

        return redirect()->route('vehicles.show', $deal)->with('status', "{$deal->number} opened.");
    }

    public function show(VehicleDeal $deal): View
    {
        return view('vehicles.show', ['deal' => $deal->load(['customer', 'agent', 'branch', 'vehicleModel.make', 'lead', 'events.user', 'commission', 'creator', 'invoice']),
            'customers' => $deal->customer ? collect([$deal->customer->id => $deal->customer->name]) : collect()] + $this->options());
    }

    public function update(Request $request, VehicleDeal $deal): RedirectResponse
    {
        $this->vehicles->update($deal, $this->validated($request));

        return redirect()->route('vehicles.show', $deal)->with('status', 'Deal saved.');
    }

    public function advance(Request $request, VehicleDeal $deal): RedirectResponse
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(config('crm.vehicles.stages')))], 'note' => ['nullable', 'string', 'max:500'],
            'quoted_price' => ['nullable', 'numeric', 'min:0'], 'final_price' => ['nullable', 'numeric', 'min:0'], 'allocation_ref' => ['nullable', 'string', 'max:60'],
            'chassis_no' => ['nullable', 'string', 'max:30'], 'engine_no' => ['nullable', 'string', 'max:30'], 'registration' => ['nullable', 'string', 'max:15'],
            'financier' => ['nullable', 'string', 'max:120'], 'expected_handover' => ['nullable', 'date'],
        ]);
        $this->vehicles->advance($deal, $data['stage'], $data, $request->user());

        $deal->refresh();

        return redirect()->route('vehicles.show', $deal)->with('status', 'Now: ' . config("crm.vehicles.stages.{$data['stage']}.0") . '.'
            . ($deal->invoice_id && in_array($data['stage'], ['invoiced', 'handed_over'], true) ? ' Tax invoice ' . $deal->invoice?->number . ' raised and sent to KRA.' : ''));
    }

    /** Raise the tax invoice for a deal that is already Invoiced / Handed over without one. */
    public function invoice(Request $request, VehicleDeal $deal): RedirectResponse
    {
        abort_unless(in_array($deal->stage, ['invoiced', 'handed_over'], true), 422, 'Move the deal to Invoiced to raise its invoice.');
        $inv = $this->vehicles->raiseInvoice($deal, $request->user());

        return redirect()->route('invoices.show', $inv)->with('status', "Tax invoice {$inv->number} raised for {$deal->number}.");
    }

    /* ---------------- agents ---------------- */

    public function agents(): View
    {
        return view('vehicles.agents', ['agents' => SalesAgent::with('user')->withCount(['deals', 'deals as delivered_count' => fn ($q) => $q->where('stage', 'handed_over')])
            ->withSum(['commissions as owed' => fn ($q) => $q->whereIn('status', ['pending', 'approved'])], 'amount')->orderBy('name')->get(),
            'users' => User::where('is_active', true)->orderBy('first_name')->get()->mapWithKeys(fn ($u) => [$u->id => $u->name])]);
    }

    public function agentSave(Request $request, ?SalesAgent $agent = null): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['internal', 'external'])], 'user_id' => ['nullable', 'required_if:type,internal', Rule::exists('users', 'id')],
            'name' => ['nullable', 'required_if:type,external', 'string', 'max:150'], 'phone' => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'email' => ['nullable', 'email', 'max:150'], 'region' => ['nullable', 'string', 'max:80'],
            'commission_type' => ['required', Rule::in(['percent', 'fixed'])], 'commission_value' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $a = $this->vehicles->saveAgent($data, $agent?->exists ? $agent : null, $request->user());

        return redirect()->route('vehicles.agents')->with('status', "Agent {$a->code} saved.");
    }

    public function agentUpdate(Request $request, SalesAgent $agent): RedirectResponse
    {
        return $this->agentSave($request, $agent);
    }

    /* ---------------- commissions ---------------- */

    public function commissions(): View
    {
        return view('vehicles.commissions', ['commissions' => AgentCommission::with(['agent', 'deal.customer', 'approver'])->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->latest()->limit(300)->get()]);
    }

    public function commissionApprove(Request $request, AgentCommission $commission, AccessService $access): RedirectResponse
    {
        if (! $access->allows($request->user(), 'vehicles.commission_approve', (float) $commission->amount)) {
            throw ValidationException::withMessages(['commission' => 'The amount is above your approval limit.']);
        }
        $this->vehicles->approveCommission($commission, $request->user());

        return back()->with('status', 'Commission approved.');
    }

    public function commissionPay(Request $request, AgentCommission $commission): RedirectResponse
    {
        $this->vehicles->payCommission($commission, $request->validate(['reference' => ['required', 'string', 'max:120']])['reference'], $request->user());

        return back()->with('status', 'Commission marked paid.');
    }

    private function options(): array
    {
        return [
            'models'   => VehicleModel::with('make')->orderBy('name')->get()->mapWithKeys(fn ($m) => [$m->id => trim(($m->make?->name ?? '') . ' ' . $m->name)])->sort(),
            'agentList'=> SalesAgent::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['nullable', Rule::exists('customers', 'id')], 'agent_id' => ['nullable', Rule::exists('sales_agents', 'id')],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')], 'vehicle_model_id' => ['nullable', Rule::exists('vehicle_models', 'id')],
            'configuration' => ['nullable', 'string', 'max:255'], 'quantity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'finance_type' => ['required', Rule::in(array_keys(config('crm.vehicles.finance_types')))], 'financier' => ['nullable', 'string', 'max:120'],
            'trade_in' => ['nullable', 'string', 'max:255'], 'budget' => ['nullable', 'numeric', 'min:0'], 'expected_handover' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
