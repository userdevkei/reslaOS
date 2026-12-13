<?php

namespace App\Services\Stock;

/** SHA-256 chain over stock_moves. Values are hashed exactly as stored (decimals as 4-dp strings). */
final class StockHasher
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Order matters: changing this list invalidates every existing hash. */
    private const FIELDS = [
        'seq', 'prev_hash', 'id', 'posting_id', 'move_type', 'product_id', 'warehouse_id', 'bin_id', 'lot', 'state',
        'quantity', 'unit_cost', 'value', 'balance_after', 'avg_cost_after',
        'source_type', 'source_id', 'reference', 'notes', 'user_id', 'occurred_on', 'created_at',
    ];

    public static function hash(array|object $row): string
    {
        $row  = (array) $row;
        $data = [];
        foreach (self::FIELDS as $field) {
            $value  = $row[$field] ?? null;
            $data[] = $value === null ? null : (string) $value;
        }

        return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
