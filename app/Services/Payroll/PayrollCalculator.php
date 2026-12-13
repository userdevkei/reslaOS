<?php

namespace App\Services\Payroll;

/**
 * M021 statutory engine — pure arithmetic, no database. One employee, one month.
 *
 * Tables (effective-dated rows in statutory_tables, resolved by StatutoryTables::for($period)):
 *   paye: bands [[width|null, rate]…], personal_relief, insurance_relief_rate, insurance_relief_cap, pension_cap,
 *         mortgage_cap, prmf_cap, disability_exemption, shif_deductible, ahl_deductible
 *   nssf: rate_employee, rate_employer, lel, uel        shif: rate, minimum
 *   ahl:  rate_employee, rate_employer                   nita: amount
 *
 * Input lines: ['code','name','kind'=>earning|deduction,'amount','taxable'(bool),'cash'(bool),'statutory_base'(bool),
 *               'tax_treatment'=>null|pension|mortgage|prmf|insurance,'deduct_from_pay'(bool),'source']
 * Earnings may be negative (unpaid absence). Order of computation follows the Income Tax Act as amended by the
 * Tax Laws (Amendment) Act 2024: NSSF, SHIF, AHL, pension, mortgage interest and PRMF reduce taxable pay;
 * personal and insurance relief reduce tax.
 */
class PayrollCalculator
{
    public function __construct(private array $tables) {}

    /** @param array{resident?:bool, disability_exempt?:bool, nssf_exempt?:bool, shif_exempt?:bool, ahl_exempt?:bool, nita?:bool} $flags */
    public function calculate(array $lines, array $flags = []): array
    {
        $p = $this->tables['paye'];
        $resident = $flags['resident'] ?? true;

        $earnings = array_values(array_filter($lines, fn ($l) => $l['kind'] === 'earning'));
        $deducts  = array_values(array_filter($lines, fn ($l) => $l['kind'] === 'deduction'));

        $grossCash = $this->sum($earnings, fn ($l) => $l['cash'] ?? true);
        $nonCash   = $this->sum($earnings, fn ($l) => ! ($l['cash'] ?? true) && ($l['taxable'] ?? true));
        $base      = max(0.0, $this->sum($earnings, fn ($l) => ($l['statutory_base'] ?? true) && ($l['cash'] ?? true)));
        $taxableEarn = $this->sum($earnings, fn ($l) => $l['taxable'] ?? true);

        // NSSF (Act 2013, Third Schedule): Tier I to LEL, Tier II from LEL to UEL.
        $n = $this->tables['nssf'];
        $t1Base = min($base, (float) $n['lel']);
        $t2Base = max(0.0, min($base, (float) $n['uel']) - (float) $n['lel']);
        $nssfExempt = ! empty($flags['nssf_exempt']);
        $nssf = [
            'ee_t1' => $nssfExempt ? 0.0 : $this->r($t1Base * $n['rate_employee']),
            'ee_t2' => $nssfExempt ? 0.0 : $this->r($t2Base * $n['rate_employee']),
            'er_t1' => $nssfExempt ? 0.0 : $this->r($t1Base * $n['rate_employer']),
            'er_t2' => $nssfExempt ? 0.0 : $this->r($t2Base * $n['rate_employer']),
        ];
        $nssfEe = $nssf['ee_t1'] + $nssf['ee_t2'];

        $s    = $this->tables['shif'];
        $shif = ! empty($flags['shif_exempt']) || $base <= 0 ? 0.0 : $this->r(max($base * $s['rate'], (float) $s['minimum']));

        $a     = $this->tables['ahl'];
        $ahlEe = ! empty($flags['ahl_exempt']) ? 0.0 : $this->r($base * $a['rate_employee']);
        $ahlEr = ! empty($flags['ahl_exempt']) ? 0.0 : $this->r($base * $a['rate_employer']);

        // Allowable deductions before tax.
        $pension   = $this->sum($deducts, fn ($l) => ($l['tax_treatment'] ?? null) === 'pension');
        $mortgage  = $this->sum($deducts, fn ($l) => ($l['tax_treatment'] ?? null) === 'mortgage');
        $prmf      = $this->sum($deducts, fn ($l) => ($l['tax_treatment'] ?? null) === 'prmf');
        $insurance = $this->sum($deducts, fn ($l) => ($l['tax_treatment'] ?? null) === 'insurance');

        $allow = [
            'pension'  => $this->r(min($nssfEe + $pension, (float) $p['pension_cap'])),      // NSSF counts toward the cap
            'mortgage' => $this->r(min($mortgage, (float) $p['mortgage_cap'])),
            'prmf'     => $this->r(min($prmf, (float) $p['prmf_cap'])),
            'shif'     => ! empty($p['shif_deductible']) ? $shif : 0.0,
            'ahl'      => ! empty($p['ahl_deductible']) ? $ahlEe : 0.0,
        ];
        $taxable = $this->r(max(0.0, $taxableEarn - array_sum($allow)));
        $chargeable = ! empty($flags['disability_exempt']) ? max(0.0, $taxable - (float) $p['disability_exemption']) : $taxable;

        $taxBefore = $this->r($this->bands($chargeable, $p['bands']));
        $personal  = $resident ? (float) $p['personal_relief'] : 0.0;
        $insRelief = $resident ? $this->r(min($insurance * $p['insurance_relief_rate'], (float) $p['insurance_relief_cap'])) : 0.0;
        $relief    = min($taxBefore, $personal + $insRelief);
        $paye      = $this->r(max(0.0, $taxBefore - $personal - $insRelief));

        // Net pay: statutory + deductions taken from pay (mortgage interest is normally a relief claim, not a check-off).
        $other = $this->sum($deducts, fn ($l) => $l['deduct_from_pay'] ?? true);
        $totalDed = $this->r($nssfEe + $shif + $ahlEe + $paye + $other);
        $net = $this->r($grossCash - $totalDed);

        $warnings = [];
        if ($grossCash > 0 && $totalDed > $grossCash * 2 / 3 + 0.005) {
            $warnings[] = 'Deductions exceed two-thirds of pay (Employment Act s.19(3)); net pay must be at least one third of wages.';
        }
        if ($net < 0) {
            $warnings[] = 'Net pay is negative.';
        }

        return [
            'gross_cash'       => $this->r($grossCash),
            'non_cash'         => $this->r($nonCash),
            'statutory_base'   => $this->r($base),
            'taxable_earnings' => $this->r($taxableEarn),
            'allowable'        => $allow,
            'taxable_pay'      => $taxable,
            'tax_before_relief'=> $taxBefore,
            'personal_relief'  => $this->r(min($personal, $taxBefore)),
            'insurance_relief' => $this->r(max(0.0, $relief - min($personal, $taxBefore))),
            'paye'             => $paye,
            'nssf'             => $nssf,
            'shif'             => $shif,
            'ahl_ee'           => $ahlEe,
            'ahl_er'           => $ahlEr,
            'nita'             => ($flags['nita'] ?? true) ? (float) ($this->tables['nita']['amount'] ?? 0) : 0.0,
            'other_deductions' => $this->r($other),
            'total_deductions' => $totalDed,
            'net_pay'          => $net,
            'employer_cost'    => $this->r($grossCash + $nssf['er_t1'] + $nssf['er_t2'] + $ahlEr + (($flags['nita'] ?? true) ? (float) ($this->tables['nita']['amount'] ?? 0) : 0)),
            'warnings'         => $warnings,
        ];
    }

    /** Graduated scale: [[width, rate], …, [null, rate]]. */
    public function bands(float $income, array $bands): float
    {
        $tax = 0.0;
        $left = $income;
        foreach ($bands as [$width, $rate]) {
            if ($left <= 0) {
                break;
            }
            $slice = $width === null ? $left : min($left, (float) $width);
            $tax  += $slice * (float) $rate;
            $left -= $slice;
        }

        return $tax;
    }

    private function sum(array $lines, callable $when): float
    {
        $t = 0.0;
        foreach ($lines as $l) {
            if ($when($l)) {
                $t += (float) $l['amount'];
            }
        }

        return $t;
    }

    private function r(float $v): float
    {
        return round($v + 0.0, 2);
    }
}
