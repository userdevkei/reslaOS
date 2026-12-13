<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\EvidenceFile;
use App\Models\GateMovement;
use App\Models\ServiceJob;
use App\Models\ServiceJobAuthorisation;
use App\Models\ServiceJobLine;
use App\Models\ServiceJobTimeLog;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkshopBay;
use App\Services\Access\AccessService;
use App\Services\Files\EvidenceService;
use App\Services\Workshop\WorkshopService;
use App\Support\DataTable;
use App\Support\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M018 workshop: bay board, job cards, estimate, authorisation, parts, clocking, QC, invoice, release. */
class JobController extends Controller
{
    public function __construct(private WorkshopService $workshop) {}

    public function index(Request $request): View
    {
        $branch = $request->query('branch') ?: null;
        $bays = WorkshopBay::where('is_active', true)->when($branch, fn ($q) => $q->where('branch_id', $branch))->with('currentJob.vehicle', 'currentJob.technician', 'branch')->orderBy('branch_id')->orderBy('code')->get();
        $count = fn ($s) => ServiceJob::whereIn('status', (array) $s)->when($branch, fn ($q) => $q->where('branch_id', $branch))->count();

        return view('workshop.index', ['bays' => $bays, 'branch' => $branch, 'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'counts' => ['today' => ServiceJob::where('status', 'booked')->whereDate('booked_for', today())->when($branch, fn ($q) => $q->where('branch_id', $branch))->count(),
                'waiting' => $count(['troubleshooting', 'estimating', 'awaiting_authorisation', 'authorised']), 'floor' => $count(ServiceJob::ON_FLOOR), 'ready' => $count('ready'),
                'onsite' => ServiceJob::whereNotNull('arrived_at')->whereNull('exited_at')->whereNotIn('status', ['booked'])->when($branch, fn ($q) => $q->where('branch_id', $branch))->count()],
            'clocked' => ServiceJobTimeLog::whereNull('ended_at')->with('technician', 'job.vehicle')->get(),
            'states' => config('workflows.definitions.service_job.states')]);
    }

    public function data(Request $request): JsonResponse
    {
        $q = ServiceJob::query()->with('customer:id,name', 'vehicle:id,registration', 'technician', 'bay:id,code')
            ->when($request->input('branch'), fn ($w, $b) => $w->where('branch_id', $b));
        match ($request->input('show') ?: 'open') {
            'open'   => $q->whereNotIn('status', ['released', 'cancelled']),
            'onsite' => $q->whereNotNull('arrived_at')->whereNull('exited_at')->where('status', '!=', 'booked'),
            'mine'   => $q->where(fn ($w) => $w->where('technician_id', $request->user()->id)->orWhere('advisor_id', $request->user()->id))->whereNotIn('status', ['released', 'cancelled']),
            'all'    => null,
            default  => $q->where('status', $request->input('show')),
        };
        $states = config('workflows.definitions.service_job.states');

        return DataTable::respond($request, $q, [
            'number'   => ['search' => ['number', 'complaint'], 'order' => 'number'],
            'date'     => ['order' => 'booked_for'],
            'vehicle'  => ['search' => fn (Builder $w, string $like) => $w->orWhereHas('vehicle', fn ($v) => $v->where('registration', 'like', $like)->orWhere('vin', 'like', $like))
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like))],
            'type'     => ['order' => 'job_type'],
            'status'   => ['order' => 'status'],
            'total'    => ['order' => 'total'],
        ], fn (ServiceJob $j) => [
            'number'   => '<a href="' . route('workshop.jobs.show', $j) . '" class="sku-link">' . e($j->number) . '</a>',
            'date'     => e($j->booked_for?->format('d M Y H:i') ?? ''),
            'vehicle'  => '<span class="strong">' . e($j->vehicle?->registration) . '</span><div class="muted small">' . e($j->customer?->name) . '</div>',
            'type'     => e(ServiceJob::TYPES[$j->job_type] ?? $j->job_type) . ($j->priority === 'urgent' ? ' <span class="badge badge-danger">Urgent</span>' : ''),
            'complaint'=> '<span class="small">' . e(mb_strimwidth($j->complaint, 0, 80, '…')) . '</span>',
            'bay'      => e(trim(($j->bay?->code ? $j->bay->code . ' · ' : '') . ($j->technician?->name ?? ''))),
            'status'   => '<span class="badge badge-' . e($states[$j->status]['tone'] ?? '') . '">' . e($states[$j->status]['label'] ?? $j->status) . '</span>',
            'total'    => number_format((float) $j->total, 2),
            'actions'  => '<a href="' . route('workshop.jobs.show', $j) . '" class="btn btn-secondary btn-sm">Open</a>',
        ], fn (Builder $q) => $q->orderByDesc('booked_for'));
    }

    public function create(Request $request): View
    {
        $customer = $request->query('customer') ? Customer::with('vehicles.vehicleModel')->find($request->query('customer')) : null;

        return view('workshop.create', ['customer' => $customer, 'vehicleId' => $request->query('vehicle'),
            'warehouses' => Warehouse::where('is_active', true)->with('branch')->orderBy('name')->get()->mapWithKeys(fn ($w) => [$w->id => $w->name . ' (' . $w->branch?->name . ')']),
            'advisors' => $this->users('workshop.manage')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')], 'customer_vehicle_id' => ['nullable', 'string'], 'registration' => ['nullable', 'string', 'max:15'],
            'vin' => ['nullable', 'string', 'max:30'], 'warehouse_id' => ['required', Rule::exists('warehouses', 'id')], 'job_type' => ['required', Rule::in(array_keys(ServiceJob::TYPES))],
            'priority' => ['nullable', Rule::in(['normal', 'urgent'])], 'booked_for' => ['nullable', 'date'], 'promised_at' => ['nullable', 'date'],
            'contact_name' => ['nullable', 'string', 'max:120'], 'contact_phone' => ['nullable', 'string', 'max:30'], 'complaint' => ['required', 'string', 'max:3000'],
            'advisor_id' => ['nullable', Rule::exists('users', 'id')], 'arrive_now' => ['nullable', 'boolean'],
        ]);
        $job = $this->workshop->book($d, $request->user());

        return redirect()->route('workshop.jobs.show', [$job] + ($request->boolean('arrive_now') ? ['checkin' => 1] : []))->with('status', "Job {$job->number} booked.");
    }

    public function show(Request $request, ServiceJob $job): View
    {
        $job->load('customer', 'vehicle.vehicleModel', 'branch', 'warehouse', 'bay', 'advisor', 'technician', 'invoice', 'lines.product', 'lines.technician',
            'authorisations.recorder', 'authorisations.evidence', 'inspections.inspector', 'timeLogs.technician', 'timeLogs.line', 'gatePasses');

        return view('workshop.show', ['job' => $job, 'states' => config('workflows.definitions.service_job.states'),
            'bays' => WorkshopBay::where('branch_id', $job->branch_id)->where('is_active', true)->with('currentJob')->orderBy('code')->get(),
            'technicians' => $this->users('workshop.technician'), 'advisors' => $this->users('workshop.manage'),
            'movements' => GateMovement::where('subject_type', $job->getMorphClass())->where('subject_id', $job->id)->with('recorder', 'photos', 'signature')->latest('occurred_at')->get(),
            'handover' => EvidenceFile::where('owner_type', $job->getMorphClass())->where('owner_id', $job->id)->where('category', 'job_handover')->whereNull('voided_at')->latest()->first(),
            'history' => ServiceJob::where('customer_vehicle_id', $job->customer_vehicle_id)->where('id', '!=', $job->id)->latest('booked_for')->limit(10)->get(),
            'myClock' => ServiceJobTimeLog::where('service_job_id', $job->id)->where('technician_id', $request->user()->id)->whereNull('ended_at')->first(),
            'releaseBlocker' => $job->status === 'ready' ? $this->workshop->releaseBlocker($job, $request->user()) : null,
            'showCheckin' => $request->boolean('checkin'), 'next' => $this->workshop->nextStep($job, $request->user())]);
    }

    public function checkIn(Request $request, ServiceJob $job): RedirectResponse
    {
        abort_unless($job->status === 'booked', 422, 'Already checked in.');
        $d = $request->validate(['odometer' => ['required', 'integer', 'min:0', 'max:9999999'], 'fuel_level' => ['nullable', Rule::in(array_keys(GateMovement::FUEL))],
            'driver_name' => ['nullable', 'string', 'max:120'], 'driver_phone' => ['nullable', 'string', 'max:30'], 'driver_id_no' => ['nullable', 'string', 'max:30'],
            'condition_notes' => ['nullable', 'string', 'max:2000'], 'check' => ['array'], 'check_note' => ['array'], 'photos' => ['array', 'max:12'],
            'photos.*' => ['file', 'max:8192', 'mimes:jpg,jpeg,png,webp,heic'], 'signature' => ['nullable', 'string'],
            'technician_id' => ['nullable', Rule::exists('users', 'id')]]);
        $this->workshop->checkIn($job, $d, $request->file('photos', []), $d['signature'] ?? null, $request->user());

        return redirect()->route('workshop.jobs.show', $job)->with('status', 'Checked in. Next: troubleshooting' . ($job->refresh()->technician ? " by {$job->technician->name}." : ' — assign a technician.'));
    }

    public function lineStore(Request $request, ServiceJob $job): RedirectResponse
    {
        $d = $request->validate(['type' => ['required', Rule::in(array_keys(ServiceJobLine::TYPES))], 'product_id' => ['required_if:type,part', 'nullable', Rule::exists('products', 'id')],
            'description' => ['nullable', 'string', 'max:200'], 'quantity' => ['required', 'numeric', 'gt:0', 'max:100000'], 'unit_price' => ['nullable', 'numeric', 'min:0'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'], 'technician_id' => ['nullable', Rule::exists('users', 'id')]]);
        $line = $this->workshop->addLine($job, $d, $request->user());

        return back()->with('status', ($line->is_variation ? 'Variation' : 'Line') . " {$line->line_no} added." . ($line->is_variation ? ' It needs the customer’s approval before QC.' : ''));
    }

    public function lineUpdate(Request $request, ServiceJob $job, ServiceJobLine $line): RedirectResponse
    {
        abort_unless($line->service_job_id === $job->id, 404);
        $d = $request->validate(['quantity' => ['required', 'numeric', 'gte:0', 'max:100000'], 'unit_price' => ['nullable', 'numeric', 'min:0'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'], 'technician_id' => ['nullable', Rule::exists('users', 'id')]]);
        $this->workshop->updateLine($line, $d, $request->user());

        return back()->with('status', "Line {$line->line_no} updated.");
    }

    public function lineDestroy(Request $request, ServiceJob $job, ServiceJobLine $line): RedirectResponse
    {
        abort_unless($line->service_job_id === $job->id, 404);
        $this->workshop->removeLine($line, $request->user());

        return back()->with('status', 'Line removed.');
    }

    public function authorise(Request $request, ServiceJob $job): RedirectResponse
    {
        $d = $request->validate(['lines' => ['array'], 'lines.*' => ['string'], 'decline' => ['array'], 'decline.*' => ['string'],
            'method' => ['required', Rule::in(array_keys(ServiceJobAuthorisation::METHODS))], 'authorised_by_name' => ['required', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:500'], 'evidence' => ['nullable', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp,pdf,eml,msg'],
            'signature' => ['nullable', 'string']]);
        if ($d['method'] === 'in_person' && empty($d['signature']) && ! $request->hasFile('evidence')) {
            return back()->withErrors(['signature' => 'In-person authorisation needs the customer’s signature.'])->withInput();
        }
        $a = $this->workshop->authorise($job, $d['lines'] ?? [], $d, $request->file('evidence'), $d['signature'] ?? null, $request->user());

        return back()->with('status', 'Authorisation recorded: KES ' . number_format((float) $a->amount, 2) . '. Parts are being held in stores.');
    }

    public function assign(Request $request, ServiceJob $job): RedirectResponse
    {
        $d = $request->validate(['bay_id' => ['nullable', Rule::exists('workshop_bays', 'id')->where('branch_id', $job->branch_id)], 'technician_id' => ['nullable', Rule::exists('users', 'id')],
            'advisor_id' => ['nullable', Rule::exists('users', 'id')], 'promised_at' => ['nullable', 'date'], 'priority' => ['nullable', Rule::in(['normal', 'urgent'])]]);
        $this->workshop->assign($job, $d, $request->user());

        return back()->with('status', 'Assignment saved.');
    }

    public function issue(Request $request, ServiceJob $job): RedirectResponse
    {
        $d = $request->validate(['issue' => ['required', 'array'], 'issue.*' => ['nullable', 'numeric', 'min:0']]);
        $n = $this->workshop->issueParts($job, array_filter($d['issue'], fn ($v) => (float) $v > 0), $request->user());

        return back()->with('status', $n ? "Parts issued on {$n} line(s)." : 'Nothing to issue.');
    }

    public function reserve(Request $request, ServiceJob $job): RedirectResponse
    {
        $short = $this->workshop->reserveParts($job, $request->user());

        return back()->with('status', $short ? 'Still short: ' . implode(', ', $short) : 'All authorised parts are held or issued.');
    }

    public function clock(Request $request, ServiceJob $job): RedirectResponse
    {
        $d = $request->validate(['action' => ['required', Rule::in(['on', 'off'])], 'line_id' => ['nullable', 'string'], 'notes' => ['nullable', 'string', 'max:255']]);
        $d['action'] === 'on' ? $this->workshop->clockOn($job, $request->user(), $d['line_id'] ?? null) : $this->workshop->clockOff($job, $request->user(), $d['notes'] ?? null);

        return back()->with('status', $d['action'] === 'on' ? 'Clocked on.' : 'Clocked off.');
    }

    public function work(Request $request, ServiceJob $job): RedirectResponse
    {
        $d = $request->validate(['hours' => ['required', 'numeric', 'gt:0', 'max:24'], 'line_id' => ['nullable', 'string'], 'notes' => ['required', 'string', 'max:255']],
            ['notes.required' => 'Say what was done.']);
        $this->workshop->logWork($job, $d, $request->user());

        return back()->with('status', 'Work logged.');
    }

    public function inspect(Request $request, ServiceJob $job): RedirectResponse
    {
        $d = $request->validate(['stage' => ['required', Rule::in(['diagnosis', 'qc', 'road_test'])], 'check' => ['array'], 'check_note' => ['array'],
            'outcome' => ['nullable', Rule::in(['pass', 'fail'])], 'notes' => ['nullable', 'string', 'max:3000'], 'odometer' => ['nullable', 'integer', 'min:0']]);
        if ($d['stage'] === 'qc' && ! app(AccessService::class)->allows($request->user(), 'workshop.qc')) {
            abort(403);
        }
        $i = $this->workshop->inspect($job, $d['stage'], $d, $request->user());

        return back()->with('status', $d['stage'] === 'qc' ? ($i->passed ? 'QC passed. ' . ($job->refresh()->invoice ? "Invoice {$job->invoice->number} issued." : '') : 'QC failed — back to the technician.') : 'Findings recorded.');
    }

    public function invoice(Request $request, ServiceJob $job): RedirectResponse
    {
        abort_unless($job->status === 'ready', 422, 'Invoice after the quality check.');
        $inv = $this->workshop->invoice($job, $request->user());

        return back()->with('status', $inv ? "Invoice {$inv->number} issued." : 'Nothing chargeable on this job.');
    }

    public function release(Request $request, ServiceJob $job): RedirectResponse
    {
        $d = $request->validate(['odometer_out' => ['required', 'integer', 'min:0'], 'collected_by' => ['required', 'string', 'max:120'], 'next_service_date' => ['nullable', 'date', 'after:today'],
            'next_service_km' => ['nullable', 'integer', 'min:0'], 'signature' => ['required', 'string']], ['signature.required' => 'The person collecting signs for the vehicle.']);
        $pass = $this->workshop->release($job, $d, $d['signature'], $request->user());

        return redirect()->route('workshop.jobs.show', $job)->with('status', "Released. Print gate pass {$pass->number} for the customer; the gate officer checks it on exit.");
    }

    public function pdf(Request $request, ServiceJob $job)
    {
        $mode = $request->query('mode') === 'estimate' ? 'estimate' : 'jobcard';
        $job->load('customer', 'vehicle.vehicleModel', 'branch', 'advisor', 'technician', 'lines', 'inspections', 'authorisations');

        return Pdf::stream('workshop.pdf', ['job' => $job, 'mode' => $mode], ($mode === 'estimate' ? 'estimate-' : 'jobcard-') . $job->number . '.pdf',
            ['title' => ($mode === 'estimate' ? 'Estimate ' : 'Job card ') . $job->number]);
    }

    public function evidence(Request $request, ServiceJob $job, EvidenceFile $file, EvidenceService $evidence)
    {
        $ok = ($file->owner_type === $job->getMorphClass() && $file->owner_id === $job->id)
            || ($file->owner_type === (new ServiceJobAuthorisation)->getMorphClass() && $job->authorisations()->whereKey($file->owner_id)->exists())
            || ($file->owner_type === (new GateMovement)->getMorphClass() && GateMovement::whereKey($file->owner_id)->where('subject_id', $job->id)->exists());
        abort_unless($ok, 404);

        return $evidence->response($request, $file);
    }

    private function users(string $permission)
    {
        return collect(app(AccessService::class)->usersWithPermission($permission))->sortBy('name')->pluck('name', 'id');
    }
}
