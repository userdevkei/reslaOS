<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\PublicHoliday;
use App\Services\Hr\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M019 attendance register (daily grid), Excel template/import, monthly summary. */
class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance) {}

    public function register(Request $request): View
    {
        $date = Carbon::parse($request->query('date', today()->toDateString()))->startOfDay();
        $branch = $request->query('branch');
        $emps = Employee::current()->whereDate('hire_date', '<=', $date)->when($branch, fn ($q) => $q->where('branch_id', $branch))
            ->with('department:id,name')->orderBy('first_name')->get();

        return view('hr.attendance.register', ['date' => $date, 'branch' => $branch, 'employees' => $emps,
            'records' => AttendanceRecord::whereDate('date', $date)->whereIn('employee_id', $emps->pluck('id'))->get()->keyBy('employee_id'),
            'holiday' => PublicHoliday::whereDate('date', $date)->first(), 'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id')]);
    }

    public function save(Request $request): RedirectResponse
    {
        $d = $request->validate(['date' => ['required', 'date', 'before_or_equal:today'], 'rows' => ['required', 'array'],
            'rows.*.status' => ['nullable', Rule::in(array_keys(config('hr.attendance.statuses')))], 'rows.*.clock_in' => ['nullable', 'date_format:H:i'],
            'rows.*.clock_out' => ['nullable', 'date_format:H:i'], 'rows.*.overtime_normal' => ['nullable', 'numeric', 'between:0,16'],
            'rows.*.overtime_rest' => ['nullable', 'numeric', 'between:0,24'], 'rows.*.excused' => ['nullable', 'boolean'], 'rows.*.note' => ['nullable', 'string', 'max:255']]);
        $n = $this->attendance->saveDay($d['date'], $d['rows'], $request->user());

        return redirect()->route('hr.attendance.index', ['date' => $d['date'], 'branch' => $request->input('branch')])->with('status', "{$n} row(s) saved. Locked (paid) and leave days are kept.");
    }

    public function summary(Request $request): View
    {
        $month = Carbon::createFromFormat('Y-m-d', ($request->query('month') ?: now()->format('Y-m')) . '-01')->startOfDay();
        $rows = AttendanceRecord::whereBetween('date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->selectRaw("employee_id, status, COUNT(*) n, SUM(overtime_normal) otn, SUM(overtime_rest) otr, SUM(CASE WHEN excused = 0 AND status IN ('absent','half_day') THEN (CASE status WHEN 'half_day' THEN 0.5 ELSE 1 END) ELSE 0 END) deduct")
            ->groupBy('employee_id', 'status')->get()->groupBy('employee_id');

        return view('hr.attendance.summary', ['month' => $month, 'rows' => $rows, 'employees' => Employee::current()->orderBy('number')->get(['id', 'number', 'first_name', 'middle_name', 'last_name'])]);
    }

    public function template(Request $request)
    {
        $d = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from'], 'branch' => ['nullable', Rule::exists('branches', 'id')]]);

        return $this->attendance->template(Carbon::parse($d['from']), Carbon::parse($d['to']), $d['branch'] ?? null);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv,txt']]);
        $r = $this->attendance->import($request->file('file'), $request->user());
        if ($r['errors']) {
            return back()->with('import_errors', $r['errors'])->withErrors(['file' => count($r['errors']) . ' row(s) have errors — nothing was imported.']);
        }

        return back()->with('status', "{$r['saved']} row(s) imported" . ($r['skipped'] ? ", {$r['skipped']} skipped (payroll-locked or approved leave)." : '.'));
    }
}
