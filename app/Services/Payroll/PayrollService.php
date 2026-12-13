<?php

namespace App\Services\Payroll;

use App\Models\AgentCommission;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeEvent;
use App\Models\EmployeePayItem;
use App\Models\LeaveRequest;
use App\Models\PayItem;
use App\Models\PayrollInput;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Services\Hr\AttendanceService;
use App\Services\Hr\LeaveService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Flow;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M021 payroll runs.
 *
 *  draft (inputs open, recalculate freely) → pending (approval on total net, maker-checker) → approved (payslips hashed,
 *  attendance locked) → paid (payment reference, loans run down, commissions settled, payslips emailed).
 *
 * Earnings per employee: basic (pro-rated by calendar days employed), unpaid / half-pay leave, unexcused absence,
 * overtime from attendance, recurring items, one-off inputs, approved vehicle commissions (M024).
 * A supplementary run for the same month taxes the extra pay on the combined month and deducts only the difference.
 */
class PayrollService
{
    public function __construct(private WorkflowEngine $workflow, private LeaveService $leave, private AttendanceService $attendance) {}

    public function createRun(array $data, User $by): PayrollRun
    {
        $period = $data['period'];
        $type   = $data['type'] ?? 'regular';
        $branch = $data['branch_id'] ?? null;
        $live   = PayrollRun::where('period', $period)->where('type', 'regular')->where('status', '!=', 'cancelled');

        if ($type === 'regular' && (clone $live)->when($branch, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branch)))->exists()) {
            throw ValidationException::withMessages(['period' => 'A regular payroll for this month (and scope) already exists. Use a supplementary run for extra payments.']);
        }
        if ($type === 'supplementary' && ! (clone $live)->whereIn('status', ['approved', 'paid'])->exists()) {
            throw ValidationException::withMessages(['type' => 'Approve the regular payroll for this month before a supplementary run.']);
        }

        $run = PayrollRun::create(['number' => DocumentNumber::next('PRL'), 'period' => $period, 'type' => $type, 'branch_id' => $branch,
            'pay_date' => $data['pay_date'], 'status' => 'draft', 'notes' => $data['notes'] ?? null, 'created_by' => $by->id]);
        $this->workflow->instance($run, 'payroll_run');

        return $run;
    }

    /* ======================================================================== */

    public function calculate(PayrollRun $run, User $by): PayrollRun
    {
        if (! $run->isEditable()) {
            throw ValidationException::withMessages(['run' => 'Only a draft run can be recalculated. Reopen it first.']);
        }
        $start  = $run->periodStart();
        $end    = $run->periodEnd();
        $tables = StatutoryTables::for($end);
        $calc   = new PayrollCalculator($tables);
        $items  = PayItem::all()->keyBy('code');
        $wdays  = (float) config('hr.attendance.working_days_per_month', 26);
        $hours  = (float) config('hr.attendance.hours_per_day', 8);
        $supp   = $run->type === 'supplementary';

        DB::transaction(function () use ($run, $by, $start, $end, $tables, $calc, $items, $wdays, $hours, $supp) {
            $old = $run->payslips()->pluck('id');
            AgentCommission::whereIn('payslip_id', $old)->update(['payslip_id' => null]);
            Payslip::whereIn('id', $old)->delete();

            $inputs = $run->inputs()->with('item')->get()->groupBy('employee_id');
            $q = Employee::where('on_payroll', true)->whereDate('hire_date', '<=', $end)
                ->where(fn ($w) => $w->whereNull('exit_date')->orWhereDate('exit_date', '>=', $start))
                ->when($run->branch_id, fn ($w) => $w->where('branch_id', $run->branch_id))
                ->with(['department:id,name', 'branch:id,name', 'payItems.item']);
            if ($supp) {
                $withCommission = AgentCommission::where('status', 'approved')->whereNull('payslip_id')->with('agent:id,user_id')->get()->pluck('agent.user_id')->filter()->all();
                $q->where(fn ($w) => $w->whereIn('id', $inputs->keys())->orWhereIn('user_id', $withCommission));
            }

            $tot = array_fill_keys(['gross', 'paye', 'nssf_ee', 'nssf_er', 'shif', 'ahl_ee', 'ahl_er', 'nita', 'other_deductions', 'net', 'employer_cost'], 0.0);
            $count = $warnings = 0;

            foreach ($q->get() as $emp) {
                $lines = [];
                $info  = ['days_payable' => null, 'days_absent' => 0.0, 'overtime_hours' => 0.0];
                $basicPaid = 0.0;

                if (! $supp) {
                    // Basic, pro-rated for joiners and leavers by calendar days employed in the month.
                    $from = $emp->hire_date->gt($start) ? $emp->hire_date->copy() : $start->copy();
                    $to   = $emp->exit_date && $emp->exit_date->lt($end) ? $emp->exit_date->copy() : $end->copy();
                    $daysIn = $from->diffInDays($to) + 1;
                    $factor = min(1.0, $daysIn / $start->daysInMonth);
                    $basicPaid = round((float) $emp->basic_salary * $factor, 2);
                    $info['days_payable'] = $daysIn;
                    $lines[] = $this->line($items['BASIC'], $basicPaid, 'basic', $factor < 1 ? $daysIn : null, $factor < 1 ? (float) $emp->basic_salary : null,
                        $factor < 1 ? "Basic salary ({$daysIn}/{$start->daysInMonth} days)" : null);

                    $daily  = (float) $emp->basic_salary / $wdays;
                    $hourly = $daily / $hours;

                    // Leave at reduced pay (unpaid, half-pay sick) inside the period.
                    $leaves = LeaveRequest::where('employee_id', $emp->id)->where('status', 'approved')->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)
                        ->with('type')->get()->filter(fn ($l) => (float) $l->type->pay_rate < 1);
                    foreach ($leaves as $l) {
                        $d = $this->leave->countDays($l->type, $l->start_date, $l->end_date, (bool) $l->half_day, $from, $to);
                        if ($d > 0) {
                            $lines[] = $this->line($items['ABSENCE'], -round($d * $daily * (1 - (float) $l->type->pay_rate), 2), 'leave', $d, round($daily * (1 - (float) $l->type->pay_rate), 4),
                                "{$l->type->name} {$this->leave->fmt($d)} day(s) ({$l->number})");
                            $info['days_absent'] += $d * (1 - (float) $l->type->pay_rate);
                        }
                    }

                    $att = $this->attendance->periodSummary($emp, $from, $to);
                    if (config('hr.attendance.deduct_absent') && $att['absent_days'] > 0) {
                        $lines[] = $this->line($items['ABSENCE'], -round($att['absent_days'] * $daily, 2), 'attendance', $att['absent_days'], round($daily, 4),
                            'Unexcused absence ' . $this->leave->fmt($att['absent_days']) . ' day(s)');
                        $info['days_absent'] += $att['absent_days'];
                    }
                    $ot = $att['ot_normal'] * (float) config('hr.attendance.overtime_rate_normal', 1.5) + $att['ot_rest'] * (float) config('hr.attendance.overtime_rate_rest', 2);
                    if ($ot > 0) {
                        $lines[] = $this->line($items['OVERTIME'], round($ot * $hourly, 2), 'attendance', $att['ot_normal'] + $att['ot_rest'], round($hourly, 4),
                            sprintf('Overtime %sh normal + %sh rest/holiday', $this->leave->fmt($att['ot_normal']), $this->leave->fmt($att['ot_rest'])));
                        $info['overtime_hours'] = $att['ot_normal'] + $att['ot_rest'];
                    }

                    // Recurring items (allowances, pension, SACCO, loans).
                    foreach ($emp->payItems as $epi) {
                        if (! $epi->appliesTo($run->period) || ! $epi->item?->is_active) {
                            continue;
                        }
                        $amt = $epi->item->calc === 'percent' ? round((float) $emp->basic_salary * (float) $epi->amount / 100, 2) : (float) $epi->amount;
                        if ($epi->item->kind === 'earning' && $epi->item->calc === 'fixed' && $factor < 1) {
                            $amt = round($amt * $factor, 2);
                        }
                        if ($epi->item->is_loan && $epi->balance !== null) {
                            $amt = min($amt, (float) $epi->balance);
                        }
                        if ($amt != 0) {
                            $lines[] = $this->line($epi->item, $amt, 'recurring', null, null, $epi->reference ? "{$epi->item->name} ({$epi->reference})" : null, $epi->id);
                        }
                    }
                }

                foreach ($inputs[$emp->id] ?? [] as $in) {
                    $lines[] = $this->line($in->item, (float) $in->amount, 'input', null, null, $in->note ? "{$in->item->name} — {$in->note}" : null);
                }

                $commissions = $emp->user_id
                    ? AgentCommission::where('status', 'approved')->whereNull('payslip_id')->whereHas('agent', fn ($a) => $a->where('user_id', $emp->user_id))->with('deal:id,number')->get()
                    : collect();
                foreach ($commissions as $c) {
                    $lines[] = $this->line($items['COMMISSION'], (float) $c->amount, 'commission', null, null, 'Commission ' . ($c->deal?->number ?? ''));
                }

                if (! $lines) {
                    continue;
                }

                $flags = ['resident' => $emp->is_resident, 'disability_exempt' => $emp->disability_exempt && (! $emp->disability_cert_expiry || $emp->disability_cert_expiry->gte($start)),
                          'nssf_exempt' => $emp->nssf_exempt, 'nita' => ! $supp];
                $r = $calc->calculate($lines, $flags);
                if ($supp) {
                    $r = $this->supplementaryDelta($calc, $run, $emp, $lines, $flags, $r);
                }

                $slip = Payslip::create([
                    'payroll_run_id' => $run->id, 'employee_id' => $emp->id, 'snapshot' => $this->snapshot($emp, $tables['_rows']),
                    'basic' => $basicPaid, 'gross' => $r['gross_cash'], 'non_cash' => $r['non_cash'], 'taxable_pay' => $r['taxable_pay'],
                    'tax_before_relief' => $r['tax_before_relief'], 'personal_relief' => $r['personal_relief'], 'insurance_relief' => $r['insurance_relief'], 'paye' => $r['paye'],
                    'nssf_ee_t1' => $r['nssf']['ee_t1'], 'nssf_ee_t2' => $r['nssf']['ee_t2'], 'nssf_er_t1' => $r['nssf']['er_t1'], 'nssf_er_t2' => $r['nssf']['er_t2'],
                    'shif' => $r['shif'], 'ahl_ee' => $r['ahl_ee'], 'ahl_er' => $r['ahl_er'], 'nita' => $r['nita'], 'pension_allowable' => $r['allowable']['pension'],
                    'other_deductions' => $r['other_deductions'], 'total_deductions' => $r['total_deductions'], 'net_pay' => $r['net_pay'], 'employer_cost' => $r['employer_cost'],
                    'days_payable' => $info['days_payable'], 'days_absent' => $info['days_absent'], 'overtime_hours' => $info['overtime_hours'],
                    'warnings' => $r['warnings'] ?: null,
                ]);
                $rows = [];
                foreach ($lines as $i => $l) {
                    $rows[] = ['id' => \App\Models\PayslipLine::generateStringId(), 'payslip_id' => $slip->id, 'pay_item_id' => $l['pay_item_id'], 'employee_pay_item_id' => $l['employee_pay_item_id'],
                        'code' => $l['code'], 'name' => mb_substr($l['name'], 0, 120), 'kind' => $l['kind'], 'quantity' => $l['quantity'], 'rate' => $l['rate'],
                        'amount' => $l['amount'], 'source' => $l['source'], 'sort' => $l['sort'] * 10 + $i];
                }
                $stat = [['NSSF', 'NSSF (Tier I ' . number_format($r['nssf']['ee_t1'], 2) . ' + Tier II ' . number_format($r['nssf']['ee_t2'], 2) . ')', 'statutory', $r['nssf']['ee_t1'] + $r['nssf']['ee_t2'], 900],
                         ['SHIF', 'SHIF', 'statutory', $r['shif'], 901], ['AHL', 'Affordable Housing Levy', 'statutory', $r['ahl_ee'], 902], ['PAYE', 'PAYE', 'statutory', $r['paye'], 903],
                         ['NSSF_ER', 'NSSF — employer', 'employer', $r['nssf']['er_t1'] + $r['nssf']['er_t2'], 950], ['AHL_ER', 'Housing Levy — employer', 'employer', $r['ahl_er'], 951],
                         ['NITA', 'NITA levy', 'employer', $r['nita'], 952]];
                foreach ($stat as [$code, $name, $kind, $amount, $sort]) {
                    if (round($amount, 2) != 0.0) {
                        $rows[] = ['id' => \App\Models\PayslipLine::generateStringId(), 'payslip_id' => $slip->id, 'pay_item_id' => null, 'employee_pay_item_id' => null, 'code' => $code,
                            'name' => $name, 'kind' => $kind, 'quantity' => null, 'rate' => null, 'amount' => round($amount, 2), 'source' => 'statutory', 'sort' => $sort];
                    }
                }
                DB::table('payslip_lines')->insert($rows);
                if ($commissions->isNotEmpty()) {
                    AgentCommission::whereIn('id', $commissions->pluck('id'))->update(['payslip_id' => $slip->id]);
                }

                $count++;
                $warnings += $r['warnings'] ? 1 : 0;
                foreach (['gross' => $r['gross_cash'], 'paye' => $r['paye'], 'nssf_ee' => $r['nssf']['ee_t1'] + $r['nssf']['ee_t2'], 'nssf_er' => $r['nssf']['er_t1'] + $r['nssf']['er_t2'],
                          'shif' => $r['shif'], 'ahl_ee' => $r['ahl_ee'], 'ahl_er' => $r['ahl_er'], 'nita' => $r['nita'], 'other_deductions' => $r['other_deductions'],
                          'net' => $r['net_pay'], 'employer_cost' => $r['employer_cost']] as $k => $v) {
                    $tot[$k] += $v;
                }
            }

            $run->forceFill(collect($tot)->mapWithKeys(fn ($v, $k) => ['total_' . $k => round($v, 2)])->all()
                + ['employees_count' => $count, 'warnings_count' => $warnings, 'calculated_at' => now()])->save();
        });
        audit('payroll.calculated', "Payroll {$run->number} calculated: {$run->employees_count} employees, net KES " . number_format((float) $run->total_net, 2), $run);

        return $run->refresh();
    }

    /** Supplementary: statutory amounts on (earlier payslips this month + this pay) minus what was already deducted. */
    private function supplementaryDelta(PayrollCalculator $calc, PayrollRun $run, Employee $emp, array $lines, array $flags, array $new): array
    {
        $prev = Payslip::where('employee_id', $emp->id)->whereHas('run', fn ($q) => $q->where('period', $run->period)->whereKeyNot($run->id)->whereIn('status', ['approved', 'paid']))
            ->with('lines')->get();
        if ($prev->isEmpty()) {
            return $new;
        }
        $items = PayItem::all()->keyBy('id');
        $prevLines = $prev->flatMap->lines->filter(fn ($l) => in_array($l->kind, ['earning', 'deduction'], true))
            ->map(fn ($l) => $l->pay_item_id && isset($items[$l->pay_item_id]) ? $this->line($items[$l->pay_item_id], (float) $l->amount, 'prev') : null)->filter()->values()->all();
        $all = $calc->calculate(array_merge($prevLines, $lines), $flags);

        $d = fn (string $k, string $col) => round(max(0.0, $all[$k] - (float) $prev->sum($col)), 2);
        $paye = $d('paye', 'paye');
        $shif = $d('shif', 'shif');
        $ahl  = $d('ahl_ee', 'ahl_ee');
        $ahlEr = $d('ahl_er', 'ahl_er');
        $nssf = ['ee_t1' => round(max(0, $all['nssf']['ee_t1'] - (float) $prev->sum('nssf_ee_t1')), 2), 'ee_t2' => round(max(0, $all['nssf']['ee_t2'] - (float) $prev->sum('nssf_ee_t2')), 2),
                 'er_t1' => round(max(0, $all['nssf']['er_t1'] - (float) $prev->sum('nssf_er_t1')), 2), 'er_t2' => round(max(0, $all['nssf']['er_t2'] - (float) $prev->sum('nssf_er_t2')), 2)];
        $total = round($paye + $shif + $ahl + $nssf['ee_t1'] + $nssf['ee_t2'] + $new['other_deductions'], 2);

        return array_merge($new, [
            'taxable_pay' => round($all['taxable_pay'] - (float) $prev->sum('taxable_pay'), 2), 'tax_before_relief' => round($all['tax_before_relief'] - (float) $prev->sum('tax_before_relief'), 2),
            'personal_relief' => 0.0, 'insurance_relief' => 0.0, 'paye' => $paye, 'nssf' => $nssf, 'shif' => $shif, 'ahl_ee' => $ahl, 'ahl_er' => $ahlEr, 'nita' => 0.0,
            'total_deductions' => $total, 'net_pay' => round($new['gross_cash'] - $total, 2),
            'employer_cost' => round($new['gross_cash'] + $nssf['er_t1'] + $nssf['er_t2'] + $ahlEr, 2),
        ]);
    }

    private function line(PayItem $item, float $amount, string $source, ?float $qty = null, ?float $rate = null, ?string $name = null, ?string $epiId = null): array
    {
        return ['code' => $item->code, 'name' => $name ?? $item->name, 'kind' => $item->kind, 'amount' => round($amount, 2), 'taxable' => $item->taxable, 'cash' => $item->cash,
                'statutory_base' => $item->statutory_base, 'tax_treatment' => $item->tax_treatment, 'deduct_from_pay' => $item->deduct_from_pay,
                'pay_item_id' => $item->id, 'employee_pay_item_id' => $epiId, 'quantity' => $qty, 'rate' => $rate, 'source' => $source, 'sort' => (int) $item->sort];
    }

    private function snapshot(Employee $e, array $tableRows): array
    {
        return ['number' => $e->number, 'name' => $e->name, 'first_name' => $e->first_name, 'middle_name' => $e->middle_name, 'last_name' => $e->last_name,
            'job_title' => $e->job_title, 'department' => $e->department?->name, 'branch' => $e->branch?->name, 'kra_pin' => $e->kra_pin, 'nssf_no' => $e->nssf_no,
            'shif_no' => $e->shif_no, 'hire_date' => $e->hire_date?->toDateString(), 'is_resident' => $e->is_resident, 'payment_method' => $e->payment_method,
            'payment' => $e->paymentLabel(), 'bank_name' => $e->bank_name, 'bank_branch' => $e->bank_branch, 'bank_code' => $e->bank_code,
            'basic_salary' => (float) $e->basic_salary, 'tables' => $tableRows];
    }

    /* ======================================================================== workflow hooks */

    public function submitBlocker(PayrollRun $run, User $user): ?string
    {
        if (! $run->calculated_at) {
            return 'Calculate the payroll first.';
        }
        if ($run->employees_count === 0) {
            return 'No employees were paid in this run.';
        }
        $changed = PayrollInput::where('payroll_run_id', $run->id)->where('updated_at', '>', $run->calculated_at)->exists()
            || EmployeePayItem::where('updated_at', '>', $run->calculated_at)->exists()
            || EmployeeEvent::where('applied_at', '>', $run->calculated_at)->exists()
            || LeaveRequest::where('status', 'approved')->where('updated_at', '>', $run->calculated_at)->whereDate('start_date', '<=', $run->periodEnd())->whereDate('end_date', '>=', $run->periodStart())->exists()
            || AttendanceRecord::whereBetween('date', [$run->periodStart()->toDateString(), $run->periodEnd()->toDateString()])->where('updated_at', '>', $run->calculated_at)->exists();
        if ($changed) {
            return 'Inputs, pay items, leave or attendance changed after the last calculation. Recalculate before submitting.';
        }
        if (config('hr.payroll.one_third_rule_blocks', true)) {
            $bad = $run->payslips()->get(['warnings'])->filter(fn ($p) => collect($p->warnings ?? [])->contains(fn ($w) => str_contains($w, 'two-thirds') || str_contains($w, 'negative')))->count();
            if ($bad) {
                return "{$bad} payslip(s) take home less than one third of pay (Employment Act s.19(3)). Reduce deductions or spread loan recoveries.";
            }
        }

        return null;
    }

    public function onApproved(PayrollRun $run, User $by): void
    {
        foreach ($run->payslips()->get() as $p) {
            $p->forceFill(['hash' => $p->computeHash()])->save();
        }
        if ($run->type === 'regular') {
            AttendanceRecord::whereIn('employee_id', $run->payslips()->pluck('employee_id'))->whereNull('locked_by_run_id')
                ->whereBetween('date', [$run->periodStart()->toDateString(), $run->periodEnd()->toDateString()])->update(['locked_by_run_id' => $run->id]);
        }
        $payers = app(\App\Services\Access\AccessService::class)->usersWithPermission('payroll.pay')->reject(fn ($u) => $u->id === $by->id);
        app(\App\Services\Workflow\Notifier::class)->send($payers, "Payroll {$run->number} approved — ready to pay", 'Net KES ' . number_format((float) $run->total_net, 2) . " · {$run->employees_count} employees",
            route('payroll.show', $run), 'success', true, 'workflow');
    }

    public function onReopened(PayrollRun $run, User $by, ?string $note): void
    {
        $run->payslips()->update(['hash' => null]);
        AttendanceRecord::where('locked_by_run_id', $run->id)->update(['locked_by_run_id' => null]);
        audit('payroll.reopened', "Payroll {$run->number} reopened: {$note}", $run);
    }

    public function markPaid(PayrollRun $run, string $reference, User $by): void
    {
        $this->workflow->apply($run, 'payroll_run', 'pay', $by, 'Paid: ' . $reference, ['reference' => $reference]);
    }

    public function onPaid(PayrollRun $run, User $by, ?string $note, string $from, string $to, array $context = []): void
    {
        $run->forceFill(['payment_reference' => mb_substr((string) ($context['reference'] ?? ''), 0, 120), 'paid_at' => now()])->save();

        // Loans and advances run down by what was actually deducted.
        $loanLines = DB::table('payslip_lines')->join('payslips', 'payslips.id', '=', 'payslip_lines.payslip_id')->where('payslips.payroll_run_id', $run->id)
            ->whereNotNull('payslip_lines.employee_pay_item_id')->select('payslip_lines.employee_pay_item_id', DB::raw('SUM(payslip_lines.amount) amt'))->groupBy('payslip_lines.employee_pay_item_id')->get();
        foreach ($loanLines as $l) {
            $epi = EmployeePayItem::with('item')->find($l->employee_pay_item_id);
            if ($epi?->item?->is_loan && $epi->balance !== null) {
                $left = max(0, round((float) $epi->balance - (float) $l->amt, 2));
                $epi->forceFill(['balance' => $left, 'is_active' => $left > 0])->save();
            }
        }
        AgentCommission::whereIn('payslip_id', $run->payslips()->pluck('id'))->where('status', 'approved')
            ->update(['status' => 'paid', 'paid_reference' => "Payroll {$run->number}", 'paid_at' => now(), 'paid_by' => $by->id]);

        if (setting('payroll.email_payslips', true)) {
            \App\Jobs\SendPayslips::dispatch($run->id)->afterCommit();
        }
        Flow::event('payroll_run.paid_out', $run, ['net' => (float) $run->total_net, 'reference' => $run->payment_reference]);
    }

    /* ======================================================================== inputs & items */

    public function addInput(PayrollRun $run, array $data, User $by): PayrollInput
    {
        if (! $run->isEditable()) {
            throw ValidationException::withMessages(['run' => 'Inputs are closed for this run.']);
        }
        $item = PayItem::where('is_active', true)->findOrFail($data['pay_item_id']);
        if ($item->is_system && ! in_array($item->code, ['OVERTIME', 'COMMISSION', 'ABSENCE'], true)) {
            throw ValidationException::withMessages(['pay_item_id' => "{$item->name} is calculated by the system."]);
        }

        return $run->inputs()->create(['employee_id' => $data['employee_id'], 'pay_item_id' => $item->id, 'amount' => $data['amount'], 'note' => $data['note'] ?? null, 'created_by' => $by->id]);
    }

    /** @return array{saved:int, errors:array<int,string>} Excel: employee_no, item_code, amount, note */
    public function importInputs(PayrollRun $run, \Illuminate\Http\UploadedFile $file, User $by): array
    {
        if (! $run->isEditable()) {
            throw ValidationException::withMessages(['file' => 'Inputs are closed for this run.']);
        }
        $rows  = \App\Support\SheetReader::rows($file, ['employee_no', 'item_code', 'amount'], 5000);
        $emps  = Employee::pluck('id', 'number');
        $items = PayItem::where('is_active', true)->get()->keyBy('code');
        $errors = [];
        $clean = [];
        foreach ($rows as $line => $r) {
            $id = $emps[strtoupper((string) $r['employee_no'])] ?? null;
            $item = $items[strtoupper((string) $r['item_code'])] ?? null;
            $amt = \App\Support\SheetReader::number($r['amount']);
            if (! $id) { $errors[$line] = "Unknown employee number {$r['employee_no']}."; continue; }
            if (! $item) { $errors[$line] = "Unknown or inactive pay item {$r['item_code']}."; continue; }
            if ($item->is_system && ! in_array($item->code, ['OVERTIME', 'COMMISSION', 'ABSENCE'], true)) { $errors[$line] = "{$item->code} is calculated by the system."; continue; }
            if ($amt === false || $amt === null) { $errors[$line] = 'Amount must be a number.'; continue; }
            $clean[] = ['employee_id' => $id, 'pay_item_id' => $item->id, 'amount' => $amt, 'note' => $r['note'] ?? null, 'created_by' => $by->id];
        }
        if ($errors) {
            return ['saved' => 0, 'errors' => $errors];
        }
        DB::transaction(fn () => collect($clean)->each(fn ($c) => $run->inputs()->create($c)));

        return ['saved' => count($clean), 'errors' => []];
    }

    public function inputsTemplate(PayrollRun $run): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $h = ['employee_no', 'name', 'item_code', 'amount', 'note'];
        [$book, $sheet] = \App\Support\SheetReader::book('Inputs', $h, [0, 2]);
        $r = 2;
        foreach (Employee::current()->where('on_payroll', true)->when($run->branch_id, fn ($q) => $q->where('branch_id', $run->branch_id))->orderBy('number')->get() as $e) {
            $sheet->fromArray([[$e->number, $e->name, '', '', '']], null, 'A' . $r++, true);
        }
        $codes = PayItem::where('is_active', true)->where(fn ($q) => $q->where('is_system', false)->orWhereIn('code', ['OVERTIME', 'COMMISSION', 'ABSENCE']))->orderBy('sort')->get();
        \App\Support\SheetReader::dropdown($book, $sheet, 'C', max(2, $r - 1), $codes->pluck('code')->all(), 'pay items');
        \App\Support\SheetReader::finish($sheet, count($h), [2, 3, 4]);
        \App\Support\SheetReader::reference($book, ['Pay items' => $codes->map(fn ($i) => [$i->code, $i->name . ' — ' . $i->kind . ', ' . $i->treatmentLabel()])->all(),
            'Rules' => [['amount', 'KES for this run only. Deductions are positive numbers. ABSENCE takes a negative amount.'], ['rows', 'Leave item_code empty to skip an employee. Duplicate rows add up.']]]);

        return \App\Support\SheetReader::download($book, "payroll-inputs-{$run->period}.xlsx");
    }
}
