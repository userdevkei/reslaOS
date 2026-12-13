<?php

namespace App\Services\Numbering;

use Illuminate\Support\Facades\DB;

/**
 * Gap-free document numbers per prefix and year: LPO-2026-00001.
 * The sequence row is locked inside the caller's transaction, so a rolled-back document gives its number back.
 */
class DocumentNumber
{
    public static function next(string $prefix, ?int $year = null, int $pad = 5): string
    {
        $year ??= (int) now()->format('Y');
        $key    = strtoupper($prefix) . '-' . $year;

        return DB::transaction(function () use ($key, $pad) {
            DB::table('document_sequences')->insertOrIgnore(['key' => $key, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);

            $row  = DB::table('document_sequences')->where('key', $key)->lockForUpdate()->first();
            $next = (int) $row->last_number + 1;
            DB::table('document_sequences')->where('key', $key)->update(['last_number' => $next, 'updated_at' => now()]);

            return $key . '-' . str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
        });
    }

    /** Running codes without a year (customer codes): CUS-00001. */
    public static function code(string $prefix, int $pad = 5): string
    {
        $key = strtoupper($prefix);

        return DB::transaction(function () use ($key, $pad) {
            DB::table('document_sequences')->insertOrIgnore(['key' => $key, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row  = DB::table('document_sequences')->where('key', $key)->lockForUpdate()->first();
            $next = (int) $row->last_number + 1;
            DB::table('document_sequences')->where('key', $key)->update(['last_number' => $next, 'updated_at' => now()]);

            return $key . '-' . str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
        });
    }
}
