<?php

namespace App\Integrations\Support;

final class Phone
{
    /**
     * Normalise to international digits without "+": 0712345678 / +254 712 345 678 / 712345678 → 254712345678.
     * Non-Kenyan numbers must be given with + and country code. Returns null when invalid.
     */
    public static function normalize(?string $input): ?string
    {
        $raw    = trim((string) $input);
        $digits = preg_replace('/\D+/', '', $raw);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($raw, '+')) {
            return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
        }
        if (preg_match('/^0([17]\d{8})$/', $digits, $m)) {
            return '254' . $m[1];
        }
        if (preg_match('/^[17]\d{8}$/', $digits)) {
            return '254' . $digits;
        }
        if (preg_match('/^254[17]\d{8}$/', $digits)) {
            return $digits;
        }

        return null;
    }

    public static function isKenyanMobile(string $normalized): bool
    {
        return (bool) preg_match('/^254[17]\d{8}$/', $normalized);
    }
}
