<?php

namespace App\Services\Catalogue;

/**
 * Part numbers are printed with dashes, spaces and dots ("8-97123-456-0", "8 97123 4560").
 * Matching and duplicate detection always use the normalised form: upper-case letters and digits only.
 */
final class PartNumber
{
    public static function normalise(?string $number): ?string
    {
        if ($number === null) {
            return null;
        }

        $norm = preg_replace('/[^A-Z0-9]/', '', strtoupper($number));

        return $norm === '' ? null : substr($norm, 0, 60);
    }
}
