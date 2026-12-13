<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Support\Pdf;
use App\Support\SimpleSheet;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M021 outputs: payslips (PDF), payment files, statutory worksheets, summary/journal, P9.
 *
 * Statutory worksheets carry the figures each authority asks for, in labelled columns. KRA, NSSF and SHA revise their
 * upload templates; paste these figures into the template downloaded from iTax / the NSSF and SHA employer portals
 * on the day of filing rather than uploading this sheet directly.
 */
class PayrollExports
{
    /** Payslips of approved/paid runs for a period (regular + supplementary). */
    public function periodSlips(string $period): Collection
    {
        return Payslip::whereHas('run', fn ($q) => $q->where('period', $period)->whereIn('status', ['approved', 'paid']))->with(['employee', 'lines', 'run'])->get();
    }

    /* ---------------- payment files ---------------- */

    public function bank(PayrollRun $run): StreamedResponse
    {
        $rows = []; $i = 0;
        foreach ($this->slips($run)->filter(fn ($p) => ($p->employee->payment_method ?? 'bank') === 'bank') as $p) {
            $e = $p->employee;
            $rows[] = [++$i, $e->number, $e->account_name ?: $e->name, $e->bank_name, $e->bank_branch, $e->bank_code, (string) $e->account_no, (float) $p->net_pay, "SALARY {$run->period}"];
        }

        return SimpleSheet::download("bank-transfer-{$run->number}.xlsx", 'Bank transfer', ['#', 'Payroll no', 'Account name', 'Bank', 'Branch', 'Bank/branch code', 'Account no', 'Amount (KES)', 'Narration'],
            $rows, ["Payroll {$run->number} — {$run->periodLabel()}", 'Pay date ' . $run->pay_date->format('d M Y'), 'Total KES ' . number_format(array_sum(array_column($rows, 7)), 2)]);
    }

    public function mpesa(PayrollRun $run): StreamedResponse
    {
        $rows = []; $i = 0;
        foreach ($this->slips($run)->filter(fn ($p) => $p->employee->payment_method === 'mpesa') as $p) {
            $rows[] = [++$i, $p->employee->number, $p->employee->name, $this->msisdn($p->employee->mpesa_phone), (float) $p->net_pay, "Salary {$run->period}"];
        }

        return SimpleSheet::download("mpesa-b2c-{$run->number}.xlsx", 'M-Pesa B2C', ['#', 'Payroll no', 'Name', 'Phone (2547…)', 'Amount (KES)', 'Remarks'], $rows,
            ["Payroll {$run->number} — {$run->periodLabel()}", 'Upload to the M-Pesa bulk payment (B2C) portal.']);
    }

    /* ---------------- reports ---------------- */

    public function register(PayrollRun $run): StreamedResponse
    {
        $slips = $this->slips($run);
        $codes = $slips->flatMap->lines->whereIn('kind', ['earning', 'deduction'])->unique('code')->sortBy('sort')->pluck('name', 'code');
        $head = array_merge(['Payroll no', 'Name', 'Department'], $codes->keys()->all(), ['Gross', 'Taxable', 'NSSF', 'SHIF', 'AHL', 'PAYE', 'Other ded.', 'Net', 'NSSF (er)', 'AHL (er)', 'NITA', 'Employer cost']);
        $rows = $slips->map(function ($p) use ($codes) {
            $by = $p->lines->groupBy('code')->map->sum('amount');

            return array_merge([$p->snapshot['number'] ?? '', $p->snapshot['name'] ?? '', $p->snapshot['department'] ?? ''],
                $codes->keys()->map(fn ($c) => (float) ($by[$c] ?? 0))->all(),
                [(float) $p->gross, (float) $p->taxable_pay, $p->nssfEmployee(), (float) $p->shif, (float) $p->ahl_ee, (float) $p->paye, (float) $p->other_deductions, (float) $p->net_pay,
                 $p->nssfEmployer(), (float) $p->ahl_er, (float) $p->nita, (float) $p->employer_cost]);
        })->all();

        return SimpleSheet::download("payroll-register-{$run->number}.xlsx", 'Payroll register', $head, $rows, ["Payroll {$run->number} — {$run->periodLabel()} — {$run->employees_count} employees"]);
    }

    /** Totals by item and the journal it implies (posting is manual until M040 General Ledger). */
    public function summary(PayrollRun $run): array
    {
        $lines = \App\Models\PayslipLine::whereIn('payslip_id', $run->payslips()->pluck('id'))->selectRaw('code, name, kind, SUM(amount) amount, COUNT(*) n')
            ->groupBy('code', 'name', 'kind')->get()->groupBy('code')->map(fn ($g) => ['code' => $g->first()->code, 'name' => $g->first()->name, 'kind' => $g->first()->kind,
                'amount' => (float) $g->sum('amount'), 'n' => (int) $g->sum('n')])->sortBy(fn ($r) => [$r['kind'] === 'earning' ? 0 : ($r['kind'] === 'deduction' ? 1 : 2), $r['code']])->values();
        $deductions = $lines->where('kind', 'deduction');
        $journal = [
            ['Salaries and wages (expense)', (float) $run->total_gross, 0],
            ['Employer NSSF (expense)', (float) $run->total_nssf_er, 0],
            ['Employer Housing Levy (expense)', (float) $run->total_ahl_er, 0],
            ['NITA levy (expense)', (float) $run->total_nita, 0],
            ['PAYE payable (KRA)', 0, (float) $run->total_paye],
            ['NSSF payable (employee + employer)', 0, (float) $run->total_nssf_ee + (float) $run->total_nssf_er],
            ['SHIF payable (SHA)', 0, (float) $run->total_shif],
            ['Housing Levy payable (KRA)', 0, (float) $run->total_ahl_ee + (float) $run->total_ahl_er],
            ['NITA payable', 0, (float) $run->total_nita],
        ];
        foreach ($deductions as $d) {
            $journal[] = [$d['name'] . ' payable', 0, $d['amount']];
        }
        $journal[] = ['Net salaries payable', 0, (float) $run->total_net];

        return ['lines' => $lines, 'journal' => $journal];
    }

    /* ---------------- statutory worksheets (per month) ---------------- */

    public function p10(string $period): StreamedResponse
    {
        $rows = $this->byEmployee($period)->map(function ($g) {
            $e = $g['employee']; $l = $g['lines'];
            $cash = fn (array $codes) => (float) $l->whereIn('code', $codes)->sum('amount');
            $other = $g['gross'] - $cash(['BASIC', 'HOUSE', 'TRANSPORT', 'OVERTIME']);

            return [$e->kra_pin, $e->name, $e->is_resident ? 'Resident' : 'Non-Resident', 'Primary Employee',
                $cash(['BASIC', 'ABSENCE']), $cash(['HOUSE']), $cash(['TRANSPORT']), $cash(['OVERTIME']), round($other - $cash(['ABSENCE']), 2), $g['gross'],
                $cash(['CAR']), $g['non_cash'] - $cash(['CAR']), $g['gross'] + $g['non_cash'],
                $g['nssf_ee'], $g['pension_allowable'], (float) $l->where('code', 'MORTGAGE')->sum('amount'), (float) $l->where('code', 'PRMF')->sum('amount'),
                $g['shif'], $g['ahl_ee'], $g['taxable_pay'], $g['tax_before_relief'], $g['personal_relief'], $g['insurance_relief'], $g['paye']];
        })->values()->all();

        return SimpleSheet::download("P10-worksheet-{$period}.xlsx", 'P10 employees', ['PIN of employee', 'Name', 'Residential status', 'Type of employee',
            'Basic salary', 'Housing allowance', 'Transport allowance', 'Overtime', 'Other allowances', 'Total cash pay', 'Value of car benefit', 'Other non-cash benefits',
            'Total gross pay', 'NSSF (employee)', 'Pension allowable (incl. NSSF, capped)', 'Mortgage interest', 'Post-retirement medical fund', 'SHIF', 'Housing Levy',
            'Taxable pay', 'Tax payable', 'Personal relief', 'Insurance relief', 'PAYE'], $rows,
            ["PAYE worksheet for {$period} — employer PIN " . (setting('organization.kra_pin') ?: '—'), 'Transfer these figures into the current iTax P10 template before filing (due 9th of the following month).']);
    }

    public function nssf(string $period): StreamedResponse
    {
        $rows = $this->byEmployee($period)->map(fn ($g) => [$g['employee']->number, $g['employee']->last_name, trim($g['employee']->first_name . ' ' . $g['employee']->middle_name),
            (string) $g['employee']->national_id, $g['employee']->kra_pin, $g['employee']->nssf_no, $g['gross'], $g['nssf_ee_t1'], $g['nssf_er_t1'], $g['nssf_ee_t2'], $g['nssf_er_t2'],
            $g['nssf_ee_t1'] + $g['nssf_er_t1'] + $g['nssf_ee_t2'] + $g['nssf_er_t2'], $g['employee']->nssf_tier2_contracted_out ? 'Tier II to approved scheme' : ''])->values()->all();

        return SimpleSheet::download("NSSF-return-{$period}.xlsx", 'NSSF', ['Payroll no', 'Surname', 'Other names', 'ID no', 'KRA PIN', 'NSSF no', 'Gross pay',
            'Tier I employee', 'Tier I employer', 'Tier II employee', 'Tier II employer', 'Total', 'Note'], $rows,
            ["NSSF contributions {$period} — employer no " . (setting('payroll.employer_nssf_no') ?: '—'), 'Due by the 9th of the following month.']);
    }

    public function shif(string $period): StreamedResponse
    {
        $rows = $this->byEmployee($period)->map(fn ($g) => [$g['employee']->number, $g['employee']->first_name, $g['employee']->last_name, (string) $g['employee']->national_id,
            $g['employee']->kra_pin, $g['employee']->shif_no, $g['employee']->phone, $g['gross'], $g['shif']])->values()->all();

        return SimpleSheet::download("SHIF-return-{$period}.xlsx", 'SHIF', ['Payroll no', 'First name', 'Last name', 'ID no', 'KRA PIN', 'SHA member no', 'Phone', 'Gross pay', 'SHIF'], $rows,
            ["SHIF deductions {$period} — employer no " . (setting('payroll.employer_shif_no') ?: '—'), 'Due by the 9th of the following month.']);
    }

    public function ahl(string $period): StreamedResponse
    {
        $rows = $this->byEmployee($period)->map(fn ($g) => [(string) $g['employee']->national_id, $g['employee']->kra_pin, $g['employee']->name, $g['gross'], $g['ahl_ee'], $g['ahl_er'], $g['ahl_ee'] + $g['ahl_er']])->values()->all();

        return SimpleSheet::download("AHL-return-{$period}.xlsx", 'Housing Levy', ['ID no', 'KRA PIN', 'Name', 'Gross pay', 'Employee 1.5%', 'Employer 1.5%', 'Total'], $rows,
            ["Affordable Housing Levy {$period}", 'File and pay on iTax by the 9th working day after the end of the month.']);
    }

    /** Remittance list for third-party deductions (SACCO, HELB, insurers). */
    public function remittances(PayrollRun $run): StreamedResponse
    {
        $rows = [];
        foreach ($this->slips($run) as $p) {
            foreach ($p->lines->where('kind', 'deduction') as $l) {
                $rows[] = [$l->code, $l->name, $p->snapshot['number'] ?? '', $p->snapshot['name'] ?? '', $p->employee->national_id ? (string) $p->employee->national_id : '', (float) $l->amount];
            }
        }
        usort($rows, fn ($a, $b) => [$a[0], $a[2]] <=> [$b[0], $b[2]]);

        return SimpleSheet::download("deductions-{$run->number}.xlsx", 'Deductions', ['Item', 'Description', 'Payroll no', 'Name', 'ID no', 'Amount'], $rows, ["Third-party deductions — {$run->number}"]);
    }

    /* ---------------- PDFs ---------------- */

    public function payslipPdf(Collection $slips, string $filename, ?string $password = null, bool $inline = true)
    {
        // Callers pass collect([$slip]) (a plain Support\Collection, which has no load()); eager-load via an Eloquent collection.
        $data = ['slips' => (new \Illuminate\Database\Eloquent\Collection($slips->all()))->load(['lines', 'run', 'employee'])];
        if (! $password && $inline) {
            return Pdf::stream('payroll.payslip-pdf', $data, $filename, ['title' => 'Payslip']);
        }
        $mpdf = Pdf::make(['title' => 'Payslip']);
        if ($password) {
            $mpdf->SetProtection(['print'], $password, bin2hex(random_bytes(12)));
        }
        $mpdf->WriteHTML(view('payroll.payslip-pdf', $data + ['pdf' => true])->render());

        return $mpdf->Output($filename, 'S');
    }

    /** P9A tax deduction card: one row per month, from approved/paid payslips. */
    public function p9(Employee $emp, int $year)
    {
        $slips = Payslip::where('employee_id', $emp->id)->whereHas('run', fn ($q) => $q->where('period', 'like', "{$year}-%")->whereIn('status', ['approved', 'paid']))
            ->with(['run', 'lines'])->get()->groupBy(fn ($p) => $p->run->period);
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $k = sprintf('%d-%02d', $year, $m);
            $g = $slips[$k] ?? collect();
            $months[$k] = ['label' => \Illuminate\Support\Carbon::create($year, $m, 1)->format('F'), 'basic' => (float) $g->sum('basic'),
                'benefits' => (float) $g->sum('non_cash'), 'gross' => (float) $g->sum('gross') + (float) $g->sum('non_cash'),
                'nssf' => (float) $g->sum(fn ($p) => $p->nssfEmployee()), 'pension' => (float) $g->sum('pension_allowable'), 'shif' => (float) $g->sum('shif'),
                'ahl' => (float) $g->sum('ahl_ee'), 'taxable' => (float) $g->sum('taxable_pay'), 'tax' => (float) $g->sum('tax_before_relief'),
                'relief' => (float) $g->sum('personal_relief'), 'insurance' => (float) $g->sum('insurance_relief'), 'paye' => (float) $g->sum('paye')];
        }

        return Pdf::stream('payroll.p9-pdf', ['emp' => $emp, 'year' => $year, 'months' => $months], "P9-{$emp->number}-{$year}.pdf", ['title' => "P9 {$year}", 'orientation' => 'L']);
    }

    /* ---------------- helpers ---------------- */

    private function slips(PayrollRun $run): Collection
    {
        return $run->payslips()->with(['employee', 'lines'])->get()->sortBy(fn ($p) => $p->snapshot['number'] ?? '')->values();
    }

    /** Month totals per employee across regular + supplementary runs. */
    private function byEmployee(string $period): Collection
    {
        return $this->periodSlips($period)->groupBy('employee_id')->map(function ($g) {
            $s = fn (string $c) => round((float) $g->sum($c), 2);

            return ['employee' => $g->first()->employee, 'lines' => $g->flatMap->lines, 'gross' => $s('gross'), 'non_cash' => $s('non_cash'), 'taxable_pay' => $s('taxable_pay'),
                'tax_before_relief' => $s('tax_before_relief'), 'personal_relief' => $s('personal_relief'), 'insurance_relief' => $s('insurance_relief'), 'paye' => $s('paye'),
                'nssf_ee_t1' => $s('nssf_ee_t1'), 'nssf_ee_t2' => $s('nssf_ee_t2'), 'nssf_er_t1' => $s('nssf_er_t1'), 'nssf_er_t2' => $s('nssf_er_t2'),
                'nssf_ee' => $s('nssf_ee_t1') + $s('nssf_ee_t2'), 'pension_allowable' => $s('pension_allowable'), 'shif' => $s('shif'), 'ahl_ee' => $s('ahl_ee'), 'ahl_er' => $s('ahl_er')];
        })->sortBy(fn ($g) => $g['employee']->number);
    }

    private function msisdn(?string $p): string
    {
        $d = preg_replace('/\D+/', '', (string) $p);

        return match (true) { str_starts_with($d, '254') => $d, str_starts_with($d, '0') => '254' . substr($d, 1), strlen($d) === 9 => '254' . $d, default => $d };
    }
}
