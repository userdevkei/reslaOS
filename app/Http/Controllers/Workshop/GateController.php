<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\EvidenceFile;
use App\Models\GateMovement;
use App\Models\GatePass;
use App\Models\SalesDelivery;
use App\Services\Files\EvidenceService;
use App\Services\Workshop\GateService;
use App\Support\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M017 gate: on site now, crossings log, passes, scan. */
class GateController extends Controller
{
    public function __construct(private GateService $gate) {}

    public function index(Request $request): View
    {
        $branch = $request->query('branch') ?: ($request->user()->branch_id ?? null);
        $show = $request->query('show', 'onsite');
        $day = $request->query('date') ? \Illuminate\Support\Carbon::parse($request->query('date')) : today();
        $log = $show === 'today' ? GateMovement::when($branch, fn ($q) => $q->where('branch_id', $branch))->whereDate('occurred_at', $day)->with('recorder', 'pass', 'photos')->latest('occurred_at')->get() : collect();
        $passes = $show === 'passes' ? GatePass::when($branch, fn ($q) => $q->where('branch_id', $branch))->where(fn ($q) => $q->where('status', 'issued')->orWhere('created_at', '>=', now()->subDays(2)))
            ->with('issuer')->latest()->limit(300)->get() : collect();

        return view('gate.index', ['show' => $show, 'branch' => $branch, 'day' => $day, 'log' => $log, 'passes' => $passes,
            'onsite' => $show === 'onsite' ? $this->gate->onSite($branch) : collect(),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'), 'states' => config('workflows.definitions.service_job.states'),
            'openJob' => $show === 'exit' && $request->query('reg') && ! $request->query('pass') ? $this->gate->openJobFor(\App\Models\CustomerVehicle::normaliseReg($request->query('reg')), $branch) : null,
            'pass' => $request->query('pass') ? GatePass::where('token', $request->query('pass'))->orWhere('number', strtoupper((string) $request->query('pass')))->first() : null]);
    }

    /** QR on a printed pass opens this: the exit form, filled in. */
    public function scan(string $token): RedirectResponse
    {
        $pass = GatePass::where('token', $token)->firstOrFail();

        return redirect()->route('gate.index', ['show' => 'exit', 'pass' => $pass->token, 'branch' => $pass->branch_id]);
    }

    public function record(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'direction' => ['required', Rule::in(['in', 'out'])], 'kind' => ['required', Rule::in(['vehicle', 'goods', 'visitor'])],
            'purpose' => ['nullable', Rule::in(array_keys(GateMovement::PURPOSES))], 'branch_id' => ['required', Rule::exists('branches', 'id')],
            'registration' => ['nullable', 'required_if:kind,vehicle', 'string', 'max:15'], 'vin' => ['nullable', 'string', 'max:30'], 'description' => ['nullable', 'string', 'max:255'],
            'pass' => ['nullable', 'string', 'max:60'], 'driver_name' => ['nullable', 'string', 'max:120'], 'driver_id_no' => ['nullable', 'string', 'max:30'],
            'driver_phone' => ['nullable', 'string', 'max:30'], 'custody_from' => ['nullable', 'string', 'max:120'], 'custody_to' => ['nullable', 'string', 'max:120'],
            'odometer' => ['nullable', 'integer', 'min:0'], 'fuel_level' => ['nullable', Rule::in(array_keys(GateMovement::FUEL))], 'condition' => ['nullable', Rule::in(['ok', 'damage'])],
            'condition_notes' => ['nullable', 'string', 'max:2000'], 'seal_no' => ['nullable', 'string', 'max:40'], 'override_reason' => ['nullable', 'string', 'max:255'],
            'photos' => ['array', 'max:12'], 'photos.*' => ['file', 'max:8192', 'mimes:jpg,jpeg,png,webp,heic'], 'signature' => ['nullable', 'string'],
        ]);
        $m = $this->gate->record($d, $request->user(), $request->file('photos', []), $d['signature'] ?? null);

        return redirect()->route('gate.index', ['show' => 'today', 'branch' => $m->branch_id])
            ->with('status', strtoupper($m->direction) . ': ' . ($m->registration ?: $m->description) . ' recorded' . ($m->pass ? " against pass {$m->pass->number}" : '') . '.');
    }

    public function issue(Request $request): RedirectResponse
    {
        $d = $request->validate(['branch_id' => ['required', Rule::exists('branches', 'id')], 'kind' => ['required', Rule::in(['vehicle', 'goods'])],
            'registration' => ['nullable', 'string', 'max:15'], 'description' => ['required', 'string', 'max:255'], 'issued_to' => ['nullable', 'string', 'max:120']]);
        $p = $this->gate->issuePass(null, $d['kind'], $d['branch_id'], $d['registration'] ?? null, $d['description'], $d['issued_to'] ?? null, $request->user());

        return redirect()->route('gate.passes.pdf', $p);
    }

    public function delivery(Request $request, SalesDelivery $delivery): RedirectResponse
    {
        return redirect()->route('gate.passes.pdf', $this->gate->passForDelivery($delivery, $request->user()));
    }

    public function void(Request $request, GatePass $pass): RedirectResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->gate->void($pass, $d['reason'], $request->user());

        return back()->with('status', "Pass {$pass->number} voided.");
    }

    public function pdf(GatePass $pass)
    {
        return Pdf::stream('gate.pass-pdf', ['pass' => $pass->load('issuer', 'branch')], "gate-pass-{$pass->number}.pdf", ['title' => "Gate pass {$pass->number}", 'format' => 'A5']);
    }

    public function evidence(Request $request, GateMovement $movement, EvidenceFile $file, EvidenceService $evidence)
    {
        abort_unless(($file->owner_type === $movement->getMorphClass() && $file->owner_id === $movement->id) || $movement->signature_file_id === $file->id, 404);

        return $evidence->response($request, $file);
    }
}
