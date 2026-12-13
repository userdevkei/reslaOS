<?php

namespace App\Services\Hr;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveLedger;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Services\Files\EvidenceService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Flow;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * M019 leave. Balances come from an append-only ledger (accrual, grant, taken, reversal, adjustment, carry);
 * the balance of a type in a leave year is the sum of its entries. Working days exclude the configured weekend
 * and public holidays; maternity / paternity / pre-adoptive leave count calendar days (Employment Act s.29).
 */
class LeaveService
{
    public function __construct(private WorkflowEngine $workflow, private EvidenceService $evidence) {}

    /* ---------------- day counting ---------------- */

    public function holidaysBetween(Carbon $from, Carbon $to): array
    {
        return PublicHoliday::whereBetween('date', [$from->toDateString(), $to->toDateString()])->pluck('date')->map(fn ($d) => $d->toDateString())->all();
    }

    public function isWorkingDay(Carbon $day, array $holidays): bool
    {
        return ! in_array($day->isoWeekday(), (array) config('hr.leave.weekend', [6, 7]), true) && ! in_array($day->toDateString(), $holidays, true);
    }

    /** Days a request uses; optionally only the part inside [$clipFrom, $clipTo] (payroll periods). */
    public function countDays(LeaveType $type, Carbon $start, Carbon $end, bool $halfDay = false, ?Carbon $clipFrom = null, ?Carbon $clipTo = null): float
    {
        $from = $clipFrom && $clipFrom->gt($start) ? $clipFrom->copy() : $start->copy();
        $to   = $clipTo && $clipTo->lt($end) ? $clipTo->copy() : $end->copy();
        if ($from->gt($to)) {
            return 0.0;
        }
        if (! $type->working_days) {
            return (float) ($from->diffInDays($to) + 1);
        }
        $holidays = $this->holidaysBetween($from, $to);
        $n = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $n += $this->isWorkingDay($d, $holidays) ? 1 : 0;
        }

        return $halfDay && $start->equalTo($end) ? min(0.5, (float) $n) : (float) $n;
    }

    /* ---------------- balances ---------------- */

    public function balance(Employee $emp, LeaveType $type, ?int $year = null): float
    {
        return (float) LeaveLedger::where('employee_id', $emp->id)->where('leave_type_id', $type->id)->where('year', $year ?? $this->year(today()))->sum('days');
    }

    /** Pending requests reserve days so two requests cannot spend the same balance. */
    public function reserved(Employee $emp, LeaveType $type, int $year, ?string $exceptId = null): float
    {
        return (float) LeaveRequest::where('employee_id', $emp->id)->where('leave_type_id', $type->id)->where('status', 'pending')
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->whereYear('start_date', $year)->sum('days');
    }

    /** @return Collection<int, array{type: LeaveType, balance: float, reserved: float, available: float, taken: float}> */
    public function summary(Employee $emp, ?int $year = null): Collection
    {
        $year ??= $this->year(today());
        $rows = LeaveLedger::where('employee_id', $emp->id)->where('year', $year)->selectRaw("leave_type_id, SUM(days) bal, SUM(CASE WHEN kind IN ('taken','reversal') THEN -days ELSE 0 END) taken")
            ->groupBy('leave_type_id')->get()->keyBy('leave_type_id');

        return LeaveType::where('is_active', true)->orderBy('sort')->get()->filter(fn ($t) => $this->eligible($emp, $t) === null)->map(function ($t) use ($rows, $emp, $year) {
            $bal = (float) ($rows[$t->id]->bal ?? 0);
            $res = $this->reserved($emp, $t, $year);

            return ['type' => $t, 'balance' => $bal, 'reserved' => $res, 'available' => $bal - $res, 'taken' => (float) ($rows[$t->id]->taken ?? 0)];
        })->values();
    }

    public function year(Carbon $d): int
    {
        $m = (int) config('hr.leave.year_start_month', 1);

        return $m <= 1 || $d->month >= $m ? $d->year : $d->year - 1;
    }

    public function eligible(Employee $emp, LeaveType $type, ?Carbon $at = null): ?string
    {
        if ($type->sex && $emp->sex && $emp->sex !== $type->sex) {
            return "{$type->name} does not apply to this employee.";
        }
        if ($type->min_service_months && $emp->serviceMonths($at) < $type->min_service_months) {
            return "{$type->name} is available after {$type->min_service_months} months of service.";
        }

        return null;
    }

    /* ---------------- requests ---------------- */

    public function create(Employee $emp, array $data, ?UploadedFile $file, User $by, bool $submit = true): LeaveRequest
    {
        $type  = LeaveType::where('is_active', true)->findOrFail($data['leave_type_id']);
        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end   = Carbon::parse($data['end_date'] ?? $data['start_date'])->startOfDay();
        $half  = ! empty($data['half_day']) && $start->equalTo($end);

        if ($end->lt($start)) {
            throw ValidationException::withMessages(['end_date' => 'The last day must be on or after the first day.']);
        }
        if ($emp->status === 'exited') {
            throw ValidationException::withMessages(['employee_id' => 'This employee has exited.']);
        }
        if ($msg = $this->eligible($emp, $type, $start)) {
            throw ValidationException::withMessages(['leave_type_id' => $msg]);
        }
        $days = $this->countDays($type, $start, $end, $half);
        if ($days <= 0) {
            throw ValidationException::withMessages(['start_date' => 'Those dates are all weekends or public holidays.']);
        }
        if ($type->max_per_request && $days > $type->max_per_request) {
            throw ValidationException::withMessages(['end_date' => "{$type->name} is at most {$type->max_per_request} days per request."]);
        }
        if ($type->requires_document && ! $file && empty($data['document_later'])) {
            throw ValidationException::withMessages(['file' => "{$type->name} needs a supporting document (e.g. medical certificate)."]);
        }
        $overlap = LeaveRequest::where('employee_id', $emp->id)->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->first();
        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => "Overlaps {$overlap->number} ({$overlap->start_date->format('d M')}–{$overlap->end_date->format('d M')})."]);
        }
        $this->checkBalance($emp, $type, $days, $this->year($start));

        return DB::transaction(function () use ($emp, $type, $start, $end, $half, $days, $data, $file, $by, $submit) {
            $req = LeaveRequest::create([
                'number' => DocumentNumber::next('LVE'), 'employee_id' => $emp->id, 'leave_type_id' => $type->id, 'start_date' => $start, 'end_date' => $end,
                'half_day' => $half, 'days' => $days, 'reason' => $data['reason'] ?? null, 'reliever_id' => $data['reliever_id'] ?? null,
                'contact_while_away' => $data['contact_while_away'] ?? null, 'status' => 'draft', 'branch_id' => $emp->branch_id, 'created_by' => $by->id,
            ]);
            if ($file) {
                $req->forceFill(['evidence_file_id' => $this->evidence->store($file, 'leave', $req, $by)->id])->save();
            }
            if ($submit) {
                $this->workflow->apply($req, 'leave_request', 'submit', $by, $req->reason);
            }

            return $req->refresh();
        });
    }

    private function checkBalance(Employee $emp, LeaveType $type, float $days, int $year, ?string $exceptId = null): void
    {
        if ($type->allow_negative || $type->accrual === 'none') {
            return;
        }
        $available = $this->balance($emp, $type, $year) - $this->reserved($emp, $type, $year, $exceptId);
        if ($days > $available + 0.001) {
            throw ValidationException::withMessages(['end_date' => sprintf('%s balance is %s day(s); this request needs %s.', $type->name, rtrim(rtrim(number_format($available, 2), '0'), '.'), rtrim(rtrim(number_format($days, 2), '0'), '.'))]);
        }
    }

    public function canActFor(LeaveRequest $req, User $user): bool
    {
        return $req->employee->user_id === $user->id || Gate::forUser($user)->allows('hr.leave.manage');
    }

    /* ---------------- workflow hooks ---------------- */

    public function submitBlocker(LeaveRequest $req, User $user): ?string
    {
        if (! $this->canActFor($req, $user)) {
            return 'Only the employee or HR can submit this request.';
        }
        try {
            $this->checkBalance($req->employee, $req->type, (float) $req->days, $this->year($req->start_date), $req->id);
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }

        return null;
    }

    public function deciderBlocker(LeaveRequest $req, User $user): ?string
    {
        if ($req->employee->user_id === $user->id && ! $user->is_platform_admin) {
            return 'You cannot decide your own leave.';
        }
        if (Gate::forUser($user)->allows('hr.leave.approve')) {
            return null;
        }

        return $this->supervisorUser($req->employee)?->id === $user->id ? null : "Only {$req->employee->first_name}'s supervisor or HR can decide this.";
    }

    public function cancelBlocker(LeaveRequest $req, User $user): ?string
    {
        if (! $this->canActFor($req, $user)) {
            return 'Only the employee or HR can cancel this request.';
        }
        if ($req->status === 'approved' && $req->start_date->lt(today()) && ! Gate::forUser($user)->allows('hr.leave.manage')) {
            return 'This leave has started. Ask HR to cut it short.';
        }

        return null;
    }

    public function onSubmitted(LeaveRequest $req, User $by): void
    {
        $sup  = $this->supervisorUser($req->employee);
        $self = $sup && $sup->id === $by->id;
        Flow::task([
            'type' => 'leave_approval', 'title' => "Leave: {$req->employee->name} — {$req->type->name}, " . $this->fmt((float) $req->days) . ' day(s) from ' . $req->start_date->format('d M'),
            'body' => $req->reason, 'subject' => $req, 'url' => route('hr.leave.show', $req), 'branch_id' => $req->branch_id, 'due_hours' => 24,
        ] + ($sup && ! $self ? ['assignee_id' => $sup->id] : ['assignee_permission' => 'hr.leave.approve']), $by);
        if ($sup && ! $self && config('hr.leave.notify_hr_on_submit')) {
            app(\App\Services\Workflow\Notifier::class)->send(app(\App\Services\Access\AccessService::class)->usersWithPermission('hr.leave.approve')->reject(fn ($u) => $u->id === $by->id),
                "Leave submitted: {$req->employee->name}", $req->type->name . ', ' . $req->start_date->format('d M') . '–' . $req->end_date->format('d M'), route('hr.leave.show', $req), 'info', false, 'info');
        }
    }

    public function onApproved(LeaveRequest $req, User $by): void
    {
        $year = $this->year($req->start_date);
        if ($req->type->accrual !== 'none') {
            LeaveLedger::create(['employee_id' => $req->employee_id, 'leave_type_id' => $req->leave_type_id, 'year' => $year, 'kind' => 'taken', 'days' => -(float) $req->days,
                'entry_date' => today(), 'leave_request_id' => $req->id, 'note' => $req->number, 'created_by' => $by->id]);
        }
        $this->markAttendance($req, $by);
        $this->tell($req, 'approved', null);
        if ($req->reliever?->user_id) {
            Flow::notify($req->reliever->user_id, "You are relieving {$req->employee->name}", $req->start_date->format('d M') . ' – ' . $req->end_date->format('d M Y'), route('hr.leave.show', $req));
        }
    }

    public function onRejected(LeaveRequest $req, User $by, ?string $note): void
    {
        $this->tell($req, 'declined', $note);
    }

    public function onCancelled(LeaveRequest $req, User $by, ?string $note, string $from): void
    {
        if ($from !== 'approved') {
            return;
        }
        if ($req->type->accrual !== 'none') {
            // Leave cut short today gives back only the days not yet taken.
            $from = $req->start_date->lt(today()) ? today() : $req->start_date;
            $back = $this->countDays($req->type, $req->start_date, $req->end_date, (bool) $req->half_day, $from);
            if ($back > 0) {
                LeaveLedger::create(['employee_id' => $req->employee_id, 'leave_type_id' => $req->leave_type_id, 'year' => $this->year($req->start_date), 'kind' => 'reversal',
                    'days' => $back, 'entry_date' => today(), 'leave_request_id' => $req->id, 'note' => "{$req->number} cancelled: {$note}", 'created_by' => $by->id]);
            }
        }
        AttendanceRecord::where('employee_id', $req->employee_id)->where('source', 'leave')->whereNull('locked_by_run_id')
            ->whereBetween('date', [($req->start_date->lt(today()) ? today() : $req->start_date)->toDateString(), $req->end_date->toDateString()])->delete();
        if ($req->employee->user_id !== $by->id) {
            $this->tell($req, 'cancelled', $note);
        }
    }

    /** Approved leave appears on the attendance register (and so in payroll for unpaid / half-pay types). */
    private function markAttendance(LeaveRequest $req, User $by): void
    {
        $holidays = $this->holidaysBetween($req->start_date, $req->end_date);
        $status = str_starts_with($req->type->code, 'SICK') ? 'sick' : 'leave';
        for ($d = $req->start_date->copy(); $d->lte($req->end_date); $d->addDay()) {
            if ($req->type->working_days && ! $this->isWorkingDay($d, $holidays)) {
                continue;
            }
            $existing = AttendanceRecord::where('employee_id', $req->employee_id)->whereDate('date', $d)->first();
            if ($existing?->locked_by_run_id) {
                continue;
            }
            AttendanceRecord::updateOrCreate(['employee_id' => $req->employee_id, 'date' => $d->toDateString()],
                ['status' => $status, 'source' => 'leave', 'excused' => true, 'note' => $req->number, 'recorded_by' => $by->id]);
        }
    }

    private function tell(LeaveRequest $req, string $what, ?string $note): void
    {
        if ($uid = $req->employee->user_id) {
            Flow::notify($uid, "Leave {$what}: {$req->type->name} " . $req->start_date->format('d M') . '–' . $req->end_date->format('d M'), $note, route('hr.leave.show', $req),
                $what === 'approved' ? 'success' : 'warning');
        }
    }

    public function supervisorUser(Employee $emp): ?User
    {
        $sup = $emp->supervisor;

        return $sup && $sup->status !== 'exited' && $sup->user && $sup->user->is_active ? $sup->user : null;
    }

    /* ---------------- accrual & year end ---------------- */

    /** Monthly accrual for $period (YYYY-MM) and annual grants at the start of the leave year. Idempotent. */
    public function accrue(string $period): int
    {
        $month = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();
        $year  = $this->year($month);
        $types = LeaveType::where('is_active', true)->whereIn('accrual', ['monthly', 'annual'])->get();
        $n = 0;
        Employee::current()->whereDate('hire_date', '<=', $month->copy()->endOfMonth())->each(function (Employee $e) use ($types, $month, $year, $period, &$n) {
            foreach ($types as $t) {
                if ($t->sex && $e->sex && $e->sex !== $t->sex) {
                    continue;
                }
                if ($t->accrual === 'monthly') {
                    if ($e->serviceMonths($month->copy()->endOfMonth()) < $t->min_service_months) {
                        continue;
                    }
                    $days = round((float) $t->days_per_year / 12, 2);
                    // First month is pro-rated by days employed.
                    if ($e->hire_date->gt($month)) {
                        $days = round($days * ($month->daysInMonth - $e->hire_date->day + 1) / $month->daysInMonth, 2);
                    }
                    $n += $this->post($e, $t, $year, 'accrual', $days, $period, "Accrual {$period}");
                } elseif ($e->serviceMonths($month->copy()->endOfMonth()) >= $t->min_service_months) {
                    // Annual grant once per leave year, as soon as the employee qualifies.
                    $n += $this->post($e, $t, $year, 'grant', (float) $t->days_per_year, (string) $year, "Entitlement {$year}");
                }
            }
        });

        return $n;
    }

    /** Carry unused annual leave into the new year, up to each type's limit. Idempotent per year. */
    public function carryForward(int $fromYear): int
    {
        $n = 0;
        $types = LeaveType::where('carry_forward_max', '>', 0)->get();
        Employee::current()->each(function (Employee $e) use ($types, $fromYear, &$n) {
            foreach ($types as $t) {
                $left = $this->balance($e, $t, $fromYear);
                if ($left > 0) {
                    $n += $this->post($e, $t, $fromYear + 1, 'carry', min($left, (float) $t->carry_forward_max), 'CF' . $fromYear, "Carried from {$fromYear}");
                }
            }
        });

        return $n;
    }

    public function adjust(Employee $emp, LeaveType $type, int $year, float $days, string $note, User $by): void
    {
        LeaveLedger::create(['employee_id' => $emp->id, 'leave_type_id' => $type->id, 'year' => $year, 'kind' => 'adjustment', 'days' => $days,
            'entry_date' => today(), 'note' => $note, 'created_by' => $by->id]);
        audit('leave.adjusted', "Leave balance {$type->name} {$year} for {$emp->name} adjusted by {$days}: {$note}", $emp);
    }

    private function post(Employee $e, LeaveType $t, int $year, string $kind, float $days, string $period, string $note): int
    {
        if ($days <= 0) {
            return 0;
        }

        return DB::table('leave_ledger')->insertOrIgnore([
            'id' => LeaveLedger::generateStringId(), 'employee_id' => $e->id, 'leave_type_id' => $t->id, 'year' => $year, 'kind' => $kind, 'days' => $days,
            'entry_date' => today()->toDateString(), 'period' => $period, 'note' => $note, 'created_at' => now(),
        ]);
    }

    /* ---------------- public holidays ---------------- */

    /** Kenya's fixed-date holidays (Public Holidays Act, Cap 110) + Easter; a holiday on a Sunday moves to Monday. Eid is gazetted yearly — add it by hand. */
    public function seedHolidays(int $year): int
    {
        $easter = $this->easter($year);
        $list = [
            "{$year}-01-01" => "New Year's Day", $easter->copy()->subDays(2)->toDateString() => 'Good Friday', $easter->copy()->addDay()->toDateString() => 'Easter Monday',
            "{$year}-05-01" => 'Labour Day', "{$year}-06-01" => 'Madaraka Day', "{$year}-10-10" => 'Mazingira Day', "{$year}-10-20" => 'Mashujaa Day',
            "{$year}-12-12" => 'Jamhuri Day', "{$year}-12-25" => 'Christmas Day', "{$year}-12-26" => 'Boxing Day',
        ];
        $n = 0;
        foreach ($list as $date => $name) {
            $n += $this->holiday($date, $name, false);
            $d = Carbon::parse($date);
            if ($d->isSunday()) {
                $mon = $d->copy()->addDay();
                while (isset($list[$mon->toDateString()]) || PublicHoliday::whereDate('date', $mon)->exists()) {
                    $mon->addDay();   // Christmas on Sunday → Boxing Day Monday, substitute Tuesday
                }
                $n += $this->holiday($mon->toDateString(), "{$name} (observed)", true);
            }
        }

        return $n;
    }

    private function holiday(string $date, string $name, bool $sub): int
    {
        return DB::table('public_holidays')->insertOrIgnore(['id' => PublicHoliday::generateStringId(), 'date' => $date, 'name' => $name, 'is_substitute' => $sub,
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** Anonymous Gregorian algorithm (no calendar extension needed). */
    private function easter(int $y): Carbon
    {
        $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100; $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31); $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($y, $month, $day)->startOfDay();
    }

    public function fmt(float $d): string
    {
        return rtrim(rtrim(number_format($d, 2), '0'), '.');
    }
}
