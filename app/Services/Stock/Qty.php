<?php

namespace App\Services\Stock;

/**
 * Decimal helpers for quantities (18,4), costs and values. Values travel as strings ("12.5000").
 * Uses bcmath when the extension is loaded (exact); otherwise falls back to floats rounded at every step
 * (exact enough for 4 decimals up to ~10^10). Enable bcmath in php.ini for production: extension=bcmath
 */
final class Qty
{
    public const SCALE = 4;

    public static function fmt(float|int|string|null $v, int $scale = self::SCALE): string
    {
        return number_format(round((float) ($v ?? 0), $scale), $scale, '.', '');
    }

    public static function add(string $a, string $b): string
    {
        return self::bc() ? bcadd($a, $b, self::SCALE) : self::fmt((float) $a + (float) $b);
    }

    public static function sub(string $a, string $b): string
    {
        return self::bc() ? bcsub($a, $b, self::SCALE) : self::fmt((float) $a - (float) $b);
    }

    public static function mul(string $a, string $b, int $scale = self::SCALE): string
    {
        return self::bc() ? self::round(bcmul($a, $b, self::SCALE + 4), $scale) : self::fmt((float) $a * (float) $b, $scale);
    }

    public static function div(string $a, string $b, int $scale = self::SCALE): string
    {
        if ((float) $b == 0.0) {
            return self::fmt(0, $scale);
        }

        return self::bc() ? self::round(bcdiv($a, $b, self::SCALE + 4), $scale) : self::fmt((float) $a / (float) $b, $scale);
    }

    public static function cmp(string $a, string $b): int
    {
        return self::bc() ? bccomp($a, $b, self::SCALE) : (round((float) $a - (float) $b, self::SCALE) <=> 0.0);
    }

    public static function neg(string $a): string { return self::sub('0', $a); }
    public static function isZero(string $a): bool { return self::cmp($a, '0') === 0; }
    public static function isNeg(string $a): bool { return self::cmp($a, '0') < 0; }

    /** Half-up rounding of a decimal string (bcmath path). */
    public static function round(string $v, int $scale = self::SCALE): string
    {
        $offset = '0.' . str_repeat('0', $scale) . '5';
        $v = str_starts_with($v, '-') ? bcsub($v, $offset, $scale + 1) : bcadd($v, $offset, $scale + 1);

        return bcadd($v, '0', $scale);
    }

    /** Trim trailing zeros for display: 5.5000 → 5.5, 10.0000 → 10 */
    public static function show(float|string|null $v, int $max = self::SCALE): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        $s = rtrim(rtrim(self::fmt($v, $max), '0'), '.');

        return $s === '-0' || $s === '' ? '0' : $s;
    }

    private static function bc(): bool
    {
        static $bc = null;

        return $bc ??= extension_loaded('bcmath');
    }
}
