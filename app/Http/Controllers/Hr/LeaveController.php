<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveLedger;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PublicHoliday;
use App\Services\Hr\LeaveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M019 leave: requests, approvals, calendar, balances, types, public holidays. */
class LeaveController extends Controller
{
    public function __construct(private LeaveService $leave) {}

    /** Requests I can decide (HR: all; managers: my reports) + filters. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $status = $request->query('status', 'pending');
        $q = LeaveRequest::with(['employee:id,number,first_name,last_name,supervisor_id,branch_id', 'type:id,name,code', 'reliever:id,first_name,last_name'])
            ->when($status !== 'all', fn ($w) => $w->where('status', $status));
        if (! Gate::any(['hr.leave.approve', 'hr.leave.manage'])) {
            $me = $user->employee?->id;
            $q->whereHas('employee', fn ($e) => $e->where('supervisor_id', $me ?? '-'));
        }

        return view('hr.leave.index', ['requests' => $q->orderBy('start_date', $status === 'pending' ? 'asc' : 'desc')->limit(500)->get(), 'status' => $status]);
    }

    public function create(Request $request): View
    {
        $me = $request->user()->employee;
        $for = $request->query('employee') && Gate::allows('hr.leave.manage') ? Employee::findOrFail($request->query('employee')) : $me;
        abort_unless($for, 403, 'Your login is not linked to an employee record. Ask HR.');

        return view('hr.leave.create', ['emp' => $for, 'summary' => $this->leave->summary($for),
            'types' => LeaveType::where('is_active', true)->orderBy('sort')->get()->filter(fn ($t) => $this->leave->eligible($for, $t) === null),
            'colleagues' => Employee::current()->whereKeyNot($for->id)->when($for->department_id, fn ($q) => $q->orderByRaw('department_id = ? DESC', [$for->department_id]))
                ->orderBy('first_name')->get()->mapWithKeys(fn ($e) => [$e->id => $e->name]),
            'staff' => Gate::allows('hr.leave.manage') ? Employee::current()->orderBy('first_name')->get()->mapWithKeys(fn ($e) => [$e->id => "{$e->name} ({$e->number})"]) : collect()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'employee_id' => ['nullable', Rule::exists('employees', 'id')], 'leave_type_id' => ['required', Rule::exists('leave_types', 'id')],
            'start_date' => ['required', 'date', 'after_or_equal:' . today()->subDays(Gate::allows('hr.leave.manage') ? 120 : 7)->toDateString()],
            'end_date' => ['required', 'date'], 'half_day' => ['nullable', 'boolean'], 'reason' => ['nullable', 'string', 'max:1000'],
            'reliever_id' => ['nullable', Rule::exists('employees', 'id')], 'contact_while_away' => ['nullable', 'string', 'max:60'],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'], 'document_later' => ['nullable', 'boolean'],
        ], ['start_date.after_or_equal' => 'Back-dated leave beyond a week must be entered by HR.']);
        $emp = filled($d['employee_id'] ?? null) && Gate::allows('hr.leave.manage') ? Employee::findOrFail($d['employee_id']) : $request->user()->employee;
        abort_unless($emp, 403);
        $req = $this->leave->create($emp, $d, $request->file('file'), $request->user());

        return redirect()->route('hr.leave.show', $req)->with('status', "{$req->number}: " . ($req->status === 'approved' ? 'approved.' : 'sent to ' . ($this->leave->supervisorUser($emp)?->name ?? 'HR') . ' for approval.'));
    }

    public function show(Request $request, LeaveRequest $leave): View
    {
        $leave->load(['employee.supervisor', 'type', 'reliever', 'creator', 'evidence']);
        abort_unless($this->canSee($request, $leave), 403);

        return view('hr.leave.show', ['req' => $leave, 'summary' => $this->leave->summary($leave->employee, $this->leave->year($leave->start_date)),
            'clash' => LeaveRequest::where('status', 'approved')->whereKeyNot($leave->id)->whereDate('start_date', '<=', $leave->end_date)->whereDate('end_date', '>=', $leave->start_date)
                ->whereHas('employee', fn ($q) => $q->where('department_id', $leave->employee->department_id)->whereNotNull('department_id'))->with('employee:id,first_name,last_name')->get()]);
    }

    public function file(Request $request, LeaveRequest $leave, \App\Services\Files\EvidenceService $evidence)
    {
        $leave->load('employee.supervisor', 'reliever');
        abort_unless($leave->evidence && $this->canSee($request, $leave), 404);

        return $evidence->response($request, $leave->evidence);
    }

    /** Days a draft request would use (live preview on the form). */
    public function preview(Request $request): JsonResponse
    {
        $d = $request->validate(['leave_type_id' => ['required', Rule::exists('leave_types', 'id')], 'start_date' => ['required', 'date'], 'end_date' => ['required', 'date'], 'half_day' => ['nullable']]);
        $t = LeaveType::find($d['leave_type_id']);
        $s = Carbon::parse($d['start_date']);
        $e = Carbon::parse($d['end_date']);

        return response()->json(['days' => $e->lt($s) ? 0 : $this->leave->countDays($t, $s, $e, $request->boolean('half_day')), 'calendar' => ! $t->working_days,
            'holidays' => PublicHoliday::whereBetween('date', [$s->toDateString(), $e->toDateString()])->get()->map(fn ($h) => $h->date->format('d M') . ' ' . $h->name)]);
    }

    public function calendar(Request $request): View
    {
        $month = Carbon::createFromFormat('Y-m-d', ($request->query('month') ?: now()->format('Y-m')) . '-01')->startOfDay();
        $end = $month->copy()->endOfMonth();
        $leaves = LeaveRequest::whereIn('status', ['approved', 'pending'])->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $month)
            ->with(['employee:id,first_name,last_name,department_id,branch_id', 'type:id,name,code'])
            ->when($request->query('department'), fn ($q, $d) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $d)))->get();

        return view('hr.leave.calendar', ['month' => $month, 'leaves' => $leaves, 'holidays' => PublicHoliday::whereBetween('date', [$month, $end])->get()->keyBy(fn ($h) => $h->date->toDateString()),
            'departments' => \App\Models\Department::orderBy('name')->pluck('name', 'id'), 'department' => $request->query('department')]);
    }

    public function balances(Request $request): View
    {
        $year = (int) ($request->query('year') ?: $this->leave->year(today()));
        $types = LeaveType::where('is_active', true)->whereIn('accrual', ['monthly', 'annual'])->orderBy('sort')->get();
        $sums = LeaveLedger::where('year', $year)->selectRaw('employee_id, leave_type_id, SUM(days) d')->groupBy('employee_id', 'leave_type_id')->get()
            ->groupBy('employee_id')->map(fn ($g) => $g->pluck('d', 'leave_type_id'));

        return view('hr.leave.balances', ['year' => $year, 'types' => $types, 'sums' => $sums,
            'employees' => Employee::current()->with('department:id,name')->orderBy('number')->get()]);
    }

    public function adjust(Request $request, Employee $employee): RedirectResponse
    {
        $d = $request->validate(['leave_type_id' => ['required', Rule::exists('leave_types', 'id')], 'year' => ['required', 'integer', 'between:2000,2100'],
            'days' => ['required', 'numeric', 'between:-365,365', 'not_in:0'], 'note' => ['required', 'string', 'max:255']]);
        $this->leave->adjust($employee, LeaveType::find($d['leave_type_id']), (int) $d['year'], (float) $d['days'], $d['note'], $request->user());

        return back()->with('status', 'Balance adjusted.');
    }

    /* ---------------- setup ---------------- */

    public function types(): View
    {
        return view('hr.leave.types', ['types' => LeaveType::orderBy('sort')->get(), 'holidays' => PublicHoliday::whereYear('date', '>=', now()->year)->orderBy('date')->get()]);
    }

    public function typeSave(Request $request, ?LeaveType $type = null): RedirectResponse
    {
        $d = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('leave_types', 'code')->ignore($type?->id)], 'name' => ['required', 'string', 'max:80'],
            'days_per_year' => ['required', 'numeric', 'between:0,366'], 'accrual' => ['required', Rule::in(['monthly', 'annual', 'none'])],
            'pay_rate' => ['required', 'numeric', 'between:0,1'], 'carry_forward_max' => ['nullable', 'numeric', 'between:0,366'],
            'max_per_request' => ['nullable', 'integer', 'between:1,366'], 'min_service_months' => ['nullable', 'integer', 'between:0,120'],
            'sex' => ['nullable', Rule::in(['male', 'female'])], 'sort' => ['nullable', 'integer'],
        ]);
        foreach (['working_days', 'requires_document', 'allow_negative', 'is_active'] as $b) {
            $d[$b] = $request->boolean($b);
        }
        $d['code'] = strtoupper($d['code']);
        $d['carry_forward_max'] = $d['carry_forward_max'] ?? 0;
        $d['min_service_months'] = $d['min_service_months'] ?? 0;
        $type?->exists ? $type->update($d) : LeaveType::create($d);

        return redirect()->route('hr.leave.types')->with('status', 'Leave type saved.');
    }

    public function typeUpdate(Request $request, LeaveType $type): RedirectResponse
    {
        return $this->typeSave($request, $type);
    }

    public function holidayStore(Request $request): RedirectResponse
    {
        $d = $request->validate(['date' => ['required', 'date', 'unique:public_holidays,date'], 'name' => ['required', 'string', 'max:80']]);
        PublicHoliday::create($d);

        return back()->with('status', 'Holiday added.');
    }

    public function holidaySeed(Request $request): RedirectResponse
    {
        $y = (int) $request->validate(['year' => ['required', 'integer', 'between:2020,2100']])['year'];

        return back()->with('status', $this->leave->seedHolidays($y) . " holiday(s) added for {$y}. Add Eid al-Fitr / Eid al-Adha when gazetted.");
    }

    public function holidayDestroy(PublicHoliday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('status', 'Holiday removed.');
    }

    private function canSee(Request $request, LeaveRequest $req): bool
    {
        $u = $request->user();

        return $req->employee->user_id === $u->id || Gate::forUser($u)->any(['hr.leave.approve', 'hr.leave.manage', 'hr.manage'])
            || ($req->employee->supervisor?->user_id === $u->id) || ($req->reliever?->user_id === $u->id);
    }
}
