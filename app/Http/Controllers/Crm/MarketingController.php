<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\MarketingActivity;
use App\Models\MarketingPlan;
use App\Models\User;
use App\Models\VehicleModel;
use App\Services\Crm\MarketingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M020 weekly marketing plan, activities, consented sends and results. */
class MarketingController extends Controller
{
    public function __construct(private MarketingService $marketing) {}

    public function index(): View
    {
        return view('marketing.index', [
            'plans'    => MarketingPlan::with('branch')->withCount('activities')->orderByDesc('week_start')->limit(104)->get(),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['week_start' => ['required', 'date'], 'branch_id' => ['nullable', Rule::exists('branches', 'id')],
            'title' => ['required', 'string', 'max:150'], 'objectives' => ['nullable', 'string', 'max:5000']]);
        $plan = $this->marketing->createPlan($data, $request->user());

        return redirect()->route('marketing.show', $plan)->with('status', 'Plan created — add the week\'s activities.');
    }

    public function show(MarketingPlan $plan): View
    {
        $plan->load(['branch', 'activities.owner', 'creator']);

        return view('marketing.show', ['plan' => $plan, 'results' => $this->marketing->results($plan),
            'days' => collect(range(0, 6))->map(fn ($d) => $plan->week_start->copy()->addDays($d)),
            'owners' => User::where('is_active', true)->orderBy('first_name')->get()->mapWithKeys(fn ($u) => [$u->id => $u->name]),
            'models' => VehicleModel::with('make')->orderBy('name')->get()->mapWithKeys(fn ($m) => [$m->id => trim(($m->make?->name ?? '') . ' ' . $m->name)])->sort(),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id')]);
    }

    public function update(Request $request, MarketingPlan $plan): RedirectResponse
    {
        abort_unless(in_array($plan->status, ['draft'], true), 422, 'Only draft plans can be edited.');
        $plan->fill($request->validate(['title' => ['required', 'string', 'max:150'], 'objectives' => ['nullable', 'string', 'max:5000']]))->save();

        return back()->with('status', 'Plan saved.');
    }

    public function activityStore(Request $request, MarketingPlan $plan, ?MarketingActivity $activity = null): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(array_keys(config('crm.marketing.channels')))], 'title' => ['required', 'string', 'max:150'],
            'offer' => ['nullable', 'string', 'max:255'], 'message' => ['nullable', 'string', 'max:1000'], 'whatsapp_template' => ['nullable', 'string', 'max:120'],
            'scheduled_at' => ['nullable', 'date'], 'owner_id' => ['nullable', Rule::exists('users', 'id')], 'budget' => ['nullable', 'numeric', 'min:0'],
            'target_leads' => ['nullable', 'integer', 'min:0'], 'notes' => ['nullable', 'string', 'max:2000'],
            'aud_types' => ['nullable', 'array'], 'aud_types.*' => [Rule::in(array_keys(config('sales.customer_types')))],
            'aud_branch_id' => ['nullable', Rule::exists('branches', 'id')], 'aud_models' => ['nullable', 'array'], 'aud_models.*' => [Rule::exists('vehicle_models', 'id')],
            'aud_ordered_within_days' => ['nullable', 'integer', 'min:1', 'max:3650'], 'aud_not_ordered_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'aud_payment_mode' => ['nullable', Rule::in(['cash', 'credit'])],
        ]);
        if ($request->user()->cannot('marketing.manage')) {
            abort(403);
        }
        $data['audience'] = array_filter(['types' => $data['aud_types'] ?? [], 'branch_id' => $data['aud_branch_id'] ?? null, 'vehicle_model_ids' => $data['aud_models'] ?? [],
            'ordered_within_days' => $data['aud_ordered_within_days'] ?? null, 'not_ordered_days' => $data['aud_not_ordered_days'] ?? null, 'payment_mode' => $data['aud_payment_mode'] ?? null]);
        $data['budget'] = (float) ($data['budget'] ?? 0);
        $data['target_leads'] = (int) ($data['target_leads'] ?? 0);
        $a = $this->marketing->saveActivity($plan, $data, $activity?->exists ? $activity : null);

        return redirect()->route('marketing.show', $plan)->with('status', "Activity {$a->code} saved." . ($plan->status === 'approved' ? ' (Plan already approved — budget now KES ' . number_format((float) $plan->refresh()->budget, 0) . '.)' : ''));
    }

    public function activityUpdate(Request $request, MarketingPlan $plan, MarketingActivity $activity): RedirectResponse
    {
        abort_unless($activity->plan_id === $plan->id, 404);

        return $this->activityStore($request, $plan, $activity);
    }

    public function result(Request $request, MarketingPlan $plan, MarketingActivity $activity): RedirectResponse
    {
        abort_unless($activity->plan_id === $plan->id, 404);
        $this->marketing->recordResult($activity, $request->validate(['actual_cost' => ['nullable', 'numeric', 'min:0'], 'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', Rule::in(['done', 'cancelled'])]]));

        return back()->with('status', 'Result recorded.');
    }

    public function preview(MarketingPlan $plan, MarketingActivity $activity): JsonResponse
    {
        abort_unless($activity->plan_id === $plan->id, 404);

        return response()->json($this->marketing->preview($activity));
    }

    public function send(Request $request, MarketingPlan $plan, MarketingActivity $activity): RedirectResponse
    {
        abort_unless($activity->plan_id === $plan->id, 404);
        $c = $this->marketing->send($activity, $request->user());

        return back()->with('status', "Sending to {$c['eligible']} consented customer(s). Left out: {$c['no_consent']} without consent, {$c['suppressed']} opted out, {$c['no_phone']} without a phone number.");
    }
}
