<?php

namespace App\Services\Audit;

/**
 * Canonical encoding + SHA-256 chaining for audit entries.
 * Any change to a stored entry (or removal/insertion) breaks the chain: php artisan audit:verify
 */
final class AuditHasher
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;

    /** Order matters: changing this list invalidates every existing hash. */
    private const FIELDS = [
        'seq', 'prev_hash', 'id', 'event', 'description',
        'subject_type', 'subject_id', 'subject_label',
        'causer_id', 'causer_name', 'causer_email',
        'old_values', 'new_values', 'meta',
        'ip_address', 'user_agent', 'url', 'method', 'route', 'channel', 'request_id',
        'created_at',
    ];

    public static function hash(array|object $row): string
    {
        $row  = (array) $row;
        $data = [];
        foreach (self::FIELDS as $field) {
            $value  = $row[$field] ?? null;
            $data[] = $value === null ? null : (string) $value;
        }

        return hash('sha256', json_encode($data, self::JSON_FLAGS | JSON_THROW_ON_ERROR));
    }

    /** Stable JSON (sorted keys) so the stored text is byte-identical when re-hashed. */
    public static function encode(array $data): ?string
    {
        if ($data === []) {
            return null;
        }

        return json_encode(self::sortKeys($data), self::JSON_FLAGS | JSON_THROW_ON_ERROR);
    }

    private static function sortKeys(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data, SORT_STRING);
        }
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::sortKeys($value);
            }
        }

        return $data;
    }
}
