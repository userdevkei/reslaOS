<?php

namespace App\Services\Hr;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Support\SheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M019 attendance register: one row per employee per day. Feeds payroll (unexcused absence, overtime).
 * Rows consumed by an approved payroll run are locked; corrections after that go into the next run as inputs.
 */
class AttendanceService
{
    public function __construct(private LeaveService $leave) {}

    /** @param array<string, array{status?:string, clock_in?:?string, clock_out?:?string, overtime_normal?:mixed, overtime_rest?:mixed, excused?:mixed, note?:?string}> $rows keyed by employee id */
    public function saveDay(string $date, array $rows, User $by): int
    {
        $n = 0;
        $statuses = array_keys(config('hr.attendance.statuses'));
        DB::transaction(function () use ($date, $rows, $by, $statuses, &$n) {
            foreach ($rows as $employeeId => $r) {
                if (blank($r['status'] ?? null)) {
                    continue;
                }
                if (! in_array($r['status'], $statuses, true)) {
                    throw ValidationException::withMessages(['rows' => "Unknown status {$r['status']}."]);
                }
                $n += $this->put((string) $employeeId, $date, $r, 'manual', $by) ? 1 : 0;
            }
        });

        return $n;
    }

    public function put(string $employeeId, string $date, array $r, string $source, User $by): bool
    {
        $rec = AttendanceRecord::firstOrNew(['employee_id' => $employeeId, 'date' => $date]);
        if ($rec->locked_by_run_id) {
            return false;
        }
        if ($rec->exists && $rec->source === 'leave' && ! in_array($r['status'], ['leave', 'sick'], true)) {
            return false;   // approved leave wins; cancel the leave to change the day
        }
        [$in, $out] = [$this->time($r['clock_in'] ?? null), $this->time($r['clock_out'] ?? null)];
        $hours = $in && $out ? round(max(0, (strtotime($out) - strtotime($in)) / 3600), 2) : null;
        $rec->fill([
            'status' => $r['status'], 'clock_in' => $in, 'clock_out' => $out, 'hours' => $hours,
            'overtime_normal' => max(0, (float) ($r['overtime_normal'] ?? 0)), 'overtime_rest' => max(0, (float) ($r['overtime_rest'] ?? 0)),
            'excused' => filter_var($r['excused'] ?? false, FILTER_VALIDATE_BOOLEAN), 'note' => $r['note'] ?? null,
            'source' => $source, 'recorded_by' => $by->id,
        ])->save();

        return true;
    }

    /** Excel template: one row per employee per working day in the range (max 31 days). */
    public function template(Carbon $from, Carbon $to, ?string $branchId): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        if ($from->diffInDays($to) > 30 || $to->lt($from)) {
            throw ValidationException::withMessages(['to' => 'Choose up to 31 days.']);
        }
        $headers = ['employee_no', 'name', 'date', 'status', 'clock_in', 'clock_out', 'overtime_normal', 'overtime_rest', 'excused', 'note'];
        [$book, $sheet] = SheetReader::book('Attendance', $headers, [0, 2, 4, 5]);
        $holidays = $this->leave->holidaysBetween($from, $to);
        $existing = AttendanceRecord::whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->keyBy(fn ($r) => $r->employee_id . '|' . $r->date->toDateString());
        $row = 2;
        $emps = Employee::current()->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->whereDate('hire_date', '<=', $to)->orderBy('number')->get();
        foreach ($emps as $e) {
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $x = $existing[$e->id . '|' . $d->toDateString()] ?? null;
                $default = in_array($d->toDateString(), $holidays, true) ? 'holiday' : (! $this->leave->isWorkingDay($d, []) ? 'off' : '');
                $sheet->fromArray([[$e->number, $e->name, $d->toDateString(), $x->status ?? $default, $x?->clock_in ? substr($x->clock_in, 0, 5) : '',
                    $x?->clock_out ? substr($x->clock_out, 0, 5) : '', $x ? (float) $x->overtime_normal : '', $x ? (float) $x->overtime_rest : '', $x?->excused ? 'yes' : '', $x->note ?? '']], null, 'A' . $row++, true);
            }
        }
        SheetReader::dropdown($book, $sheet, 'D', max(2, $row - 1), array_keys(config('hr.attendance.statuses')), 'statuses');
        SheetReader::dropdown($book, $sheet, 'I', max(2, $row - 1), ['yes', 'no'], 'values');
        SheetReader::finish($sheet, count($headers), [3, 4, 5, 6, 7, 8, 9]);
        SheetReader::reference($book, ['How to fill' => [
            ['status', implode(', ', array_keys(config('hr.attendance.statuses')))],
            ['clock_in / clock_out', '24-hour time, e.g. 07:55 and 17:10'],
            ['overtime_normal', 'Hours paid at ' . config('hr.attendance.overtime_rate_normal') . '× (normal working days)'],
            ['overtime_rest', 'Hours paid at ' . config('hr.attendance.overtime_rate_rest') . '× (rest days, public holidays)'],
            ['excused', 'yes = absent but not deducted from pay'],
            ['Approved leave', 'Days already marked from approved leave are kept; cancel the leave to change them.'],
        ]]);

        return SheetReader::download($book, 'attendance-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.xlsx');
    }

    /** @return array{saved:int, skipped:int, errors:array<int,string>} */
    public function import(UploadedFile $file, User $by): array
    {
        $rows = SheetReader::rows($file, ['employee_no', 'date', 'status'], 20000);
        $emps = Employee::pluck('id', 'number');
        $statuses = array_keys(config('hr.attendance.statuses'));
        $errors = [];
        $clean = [];
        foreach ($rows as $line => $r) {
            if (blank($r['status'])) {
                continue;
            }
            $id = $emps[strtoupper((string) $r['employee_no'])] ?? null;
            $date = SheetReader::date($r['date']);
            if (! $id) { $errors[$line] = "Unknown employee number {$r['employee_no']}."; continue; }
            if (! $date) { $errors[$line] = 'Date not understood.'; continue; }
            if (! in_array(strtolower($r['status']), $statuses, true)) { $errors[$line] = "Status {$r['status']} is not one of: " . implode(', ', $statuses) . '.'; continue; }
            foreach (['overtime_normal', 'overtime_rest'] as $k) {
                if (($r[$k] ?? null) !== null && SheetReader::number($r[$k]) === false) { $errors[$line] = "{$k} must be a number of hours."; continue 2; }
            }
            $clean[] = [$id, $date, ['status' => strtolower($r['status']), 'clock_in' => $r['clock_in'] ?? null, 'clock_out' => $r['clock_out'] ?? null,
                'overtime_normal' => SheetReader::number($r['overtime_normal'] ?? null) ?: 0, 'overtime_rest' => SheetReader::number($r['overtime_rest'] ?? null) ?: 0,
                'excused' => in_array(strtolower((string) ($r['excused'] ?? '')), ['yes', 'y', '1', 'true'], true), 'note' => $r['note'] ?? null]];
        }
        if ($errors) {
            return ['saved' => 0, 'skipped' => 0, 'errors' => $errors];   // all or nothing
        }
        $saved = $skipped = 0;
        DB::transaction(function () use ($clean, $by, &$saved, &$skipped) {
            foreach ($clean as [$id, $date, $r]) {
                $this->put($id, $date, $r, 'import', $by) ? $saved++ : $skipped++;
            }
        });

        return ['saved' => $saved, 'skipped' => $skipped, 'errors' => []];
    }

    /** Payroll view of a period: unexcused absent days and overtime hours. */
    public function periodSummary(Employee $emp, Carbon $from, Carbon $to): array
    {
        $recs = AttendanceRecord::where('employee_id', $emp->id)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get();
        $absent = $recs->filter(fn ($r) => ! $r->excused && in_array($r->status, ['absent', 'half_day'], true))->sum(fn ($r) => $r->status === 'half_day' ? 0.5 : 1.0);

        return ['absent_days' => (float) $absent, 'ot_normal' => (float) $recs->sum('overtime_normal'), 'ot_rest' => (float) $recs->sum('overtime_rest'),
                'recorded_days' => $recs->count()];
    }

    private function time(?string $v): ?string
    {
        if (blank($v)) {
            return null;
        }
        if (is_numeric($v) && (float) $v < 1) {          // Excel time fraction
            $mins = (int) round((float) $v * 1440);

            return sprintf('%02d:%02d:00', intdiv($mins, 60), $mins % 60);
        }

        return preg_match('/^(\d{1,2})[:.](\d{2})/', trim($v), $m) && (int) $m[1] < 24 && (int) $m[2] < 60 ? sprintf('%02d:%02d:00', $m[1], $m[2]) : null;
    }
}
