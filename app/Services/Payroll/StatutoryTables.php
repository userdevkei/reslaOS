<?php

namespace App\Services\Payroll;

use App\Models\StatutoryTable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Effective-dated statutory tables: for a pay period, the newest row of each code that started on or before the period end. */
class StatutoryTables
{
    public const CODES = ['paye' => 'PAYE bands & reliefs', 'nssf' => 'NSSF', 'shif' => 'SHIF', 'ahl' => 'Affordable Housing Levy', 'nita' => 'NITA levy'];

    /** @return array<string, array> code => data (+ '_rows' => code => row id, for the payslip audit trail) */
    public static function for(Carbon $periodEnd): array
    {
        $out = ['_rows' => []];
        foreach (array_keys(self::CODES) as $code) {
            $row = StatutoryTable::where('code', $code)->whereDate('effective_from', '<=', $periodEnd)->orderByDesc('effective_from')->first();
            if (! $row) {
                throw ValidationException::withMessages(['statutory' => 'No ' . self::CODES[$code] . ' table is in force for ' . $periodEnd->format('F Y') . '. Add one under Payroll → Statutory tables.']);
            }
            $out[$code] = $row->data;
            $out['_rows'][$code] = $row->id;
        }

        return $out;
    }

    /** Validation of a submitted table (shape and sane ranges). Returns the cleaned data. */
    public static function validate(string $code, array $in): array
    {
        $num = function (string $k, float $min, float $max) use ($in) {
            $v = $in[$k] ?? null;
            if (! is_numeric($v) || (float) $v < $min || (float) $v > $max) {
                throw ValidationException::withMessages([$k => "{$k} must be a number between {$min} and {$max}."]);
            }

            return (float) $v;
        };

        return match ($code) {
            'paye' => [
                'bands' => self::bands($in['bands'] ?? ''),
                'personal_relief' => $num('personal_relief', 0, 1e6), 'insurance_relief_rate' => $num('insurance_relief_rate', 0, 1),
                'insurance_relief_cap' => $num('insurance_relief_cap', 0, 1e6), 'pension_cap' => $num('pension_cap', 0, 1e7),
                'mortgage_cap' => $num('mortgage_cap', 0, 1e7), 'prmf_cap' => $num('prmf_cap', 0, 1e7), 'disability_exemption' => $num('disability_exemption', 0, 1e8),
                'shif_deductible' => filter_var($in['shif_deductible'] ?? false, FILTER_VALIDATE_BOOLEAN), 'ahl_deductible' => filter_var($in['ahl_deductible'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ],
            'nssf' => ['rate_employee' => $num('rate_employee', 0, 1), 'rate_employer' => $num('rate_employer', 0, 1), 'lel' => $num('lel', 0, 1e7), 'uel' => $num('uel', 0, 1e8)],
            'shif' => ['rate' => $num('rate', 0, 1), 'minimum' => $num('minimum', 0, 1e6)],
            'ahl'  => ['rate_employee' => $num('rate_employee', 0, 1), 'rate_employer' => $num('rate_employer', 0, 1)],
            'nita' => ['amount' => $num('amount', 0, 1e5)],
            default => throw ValidationException::withMessages(['code' => 'Unknown table.']),
        };
    }

    /** "24000 @ 10\n8333 @ 25\n…\nrest @ 35" → [[24000,0.10],…,[null,0.35]] */
    public static function bands(string $text): array
    {
        $bands = [];
        foreach (preg_split('/\R/', trim($text)) as $i => $line) {
            if (! preg_match('/^\s*([\d,\.]+|rest|above|remainder)\s*[@:]\s*([\d\.]+)\s*%?\s*$/i', $line, $m)) {
                throw ValidationException::withMessages(['bands' => 'Line ' . ($i + 1) . ': write "width @ rate%", e.g. "24000 @ 10"; last line "rest @ 35".']);
            }
            $bands[] = [is_numeric(str_replace(',', '', $m[1])) ? (float) str_replace(',', '', $m[1]) : null, round((float) $m[2] / 100, 6)];
        }
        if (! $bands || end($bands)[0] !== null) {
            throw ValidationException::withMessages(['bands' => 'The last line must be "rest @ rate%" (income above the bands).']);
        }

        return $bands;
    }

    public static function bandsText(array $bands): string
    {
        return implode("\n", array_map(fn ($b) => ($b[0] === null ? 'rest' : rtrim(rtrim(number_format($b[0], 2, '.', ''), '0'), '.')) . ' @ ' . rtrim(rtrim(number_format($b[1] * 100, 3, '.', ''), '0'), '.'), $bands));
    }
}
