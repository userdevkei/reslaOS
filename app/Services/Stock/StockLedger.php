<?php

namespace App\Services\Stock;

use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMove;
use App\Models\StockPosting;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

/**
 * M005 — the only writer of stock. Every change of quantity, location, lot or state is a posting of one or more
 * ledger lines (stock_moves) that are:
 *   - append-only (DB triggers) and SHA-256 hash-chained (php artisan stock:verify),
 *   - idempotent (same idempotency key = same posting returned, nothing written twice),
 *   - applied to stock_balances and product_costs in the same transaction, with row locks
 *     (the chain head lock serialises postings, so balances never race).
 *
 * Line array:
 *   move_type    receipt | issue | adjustment_in | transfer_out | reserve | … (StockMove::TYPES)
 *   product_id, warehouse_id, bin_id?, lot?, state
 *   quantity     signed decimal string/number (base unit)
 *   valuation    in      → owned stock increases at unit_cost (weighted average recalculated)
 *                out     → owned stock decreases at the current average cost
 *                neutral → moves between states/locations (reserve, transfer legs); value unchanged
 *   unit_cost    KES per base unit, for "in" (null = current average)
 *   notes?
 */
class StockLedger
{
    /** States whose balance may never go below zero, whatever the negative-stock policy says. */
    private const NEVER_NEGATIVE = ['reserved', 'quarantine', 'damaged', 'in_transit'];

    /**
     * @param array{key:string, type:string, source_type?:?string, source_id?:?string, reference?:?string,
     *              occurred_on?:string, user_id?:?string} $posting
     * @param array<int, array> $lines
     */
    public function post(array $posting, array $lines): StockPosting
    {
        if ($lines === []) {
            throw StockException::because('Nothing to post: the document has no lines with a quantity.');
        }

        return DB::transaction(function () use ($posting, $lines) {
            // 1. Serialise: lock the chain head (also guards the idempotency check below).
            $head = DB::table('stock_chain')->where('id', 'main')->lockForUpdate()->first();
            if (! $head) {
                throw new \RuntimeException('stock_chain head row missing — run migrations.');
            }

            // 2. Idempotency.
            if ($existing = StockPosting::where('idempotency_key', $posting['key'])->first()) {
                return $existing;
            }

            $now      = now('UTC')->format('Y-m-d H:i:s.u');
            $postingId = StockPosting::generateStringId();
            DB::table('stock_postings')->insert([
                'id'              => $postingId,
                'idempotency_key' => mb_substr($posting['key'], 0, 120),
                'type'            => $posting['type'],
                'source_type'     => $posting['source_type'] ?? null,
                'source_id'       => $posting['source_id'] ?? null,
                'reference'       => $posting['reference'] ?? null,
                'line_count'      => count($lines),
                'user_id'         => $posting['user_id'] ?? auth()->id(),
                'created_at'      => $now,
            ]);

            $seq      = (int) $head->last_seq;
            $prevHash = $head->last_hash;
            $products = Product::with('baseUnit')->whereIn('id', array_unique(array_column($lines, 'product_id')))->get()->keyBy('id');
            $warehouses = Warehouse::whereIn('id', array_unique(array_column($lines, 'warehouse_id')))->get()->keyBy('id');

            foreach ($lines as $i => $line) {
                $product   = $products->get($line['product_id']) ?? throw StockException::because('Line ' . ($i + 1) . ': unknown product.');
                $warehouse = $warehouses->get($line['warehouse_id']) ?? throw StockException::because('Line ' . ($i + 1) . ': unknown warehouse.');
                $this->assertLine($line, $product, $warehouse, $i + 1);

                $qty   = Qty::fmt($line['quantity']);
                $state = $line['state'];
                $binId = $line['bin_id'] ?? null;
                $lot   = filled($line['lot'] ?? null) ? trim($line['lot']) : '';

                // Product cost row (weighted average, company-wide).
                DB::table('product_costs')->insertOrIgnore(['product_id' => $product->id, 'quantity' => 0, 'avg_cost' => 0, 'value' => 0, 'updated_at' => $now]);
                $cost = DB::table('product_costs')->where('product_id', $product->id)->lockForUpdate()->first();

                // Balance slot.
                $slot = ['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'bin_key' => $binId ?? '', 'lot' => $lot, 'state' => $state];
                DB::table('stock_balances')->insertOrIgnore($slot + [
                    'id' => StockBalance::generateStringId(), 'bin_id' => $binId, 'quantity' => 0, 'last_move_seq' => 0, 'updated_at' => $now,
                ]);
                $balance = DB::table('stock_balances')->where($slot)->lockForUpdate()->first();

                $newBalance = Qty::add(Qty::fmt($balance->quantity), $qty);
                if (Qty::isNeg($newBalance) && (in_array($state, self::NEVER_NEGATIVE, true) || ! config('inventory.allow_negative_stock', false))) {
                    $where = $warehouse->code . ($binId ? ' / bin ' . (DB::table('bins')->where('id', $binId)->value('code') ?? $binId) : '') . ($lot !== '' ? ' / lot ' . $lot : '');
                    throw StockException::because(sprintf(
                        'Not enough stock: %s — %s has %s %s at %s; this needs %s.',
                        $product->sku, $product->name, Qty::show($balance->quantity), $state, $where, Qty::show(Qty::neg($qty))
                    ));
                }

                // Valuation.
                $ownedQty = Qty::fmt($cost->quantity);
                $avg      = Qty::fmt($cost->avg_cost);
                $valuation = $line['valuation'] ?? 'neutral';

                if ($valuation === 'in') {
                    $unitCost = ($line['unit_cost'] ?? null) !== null && $line['unit_cost'] !== '' ? Qty::fmt($line['unit_cost']) : $avg;
                    $newOwned = Qty::add($ownedQty, $qty);
                    // New average = (old value + received value) / new quantity; restart from the receipt cost when stock was ≤ 0.
                    $newAvg = Qty::cmp($ownedQty, '0') <= 0 || Qty::cmp($newOwned, '0') <= 0
                        ? $unitCost
                        : Qty::div(Qty::add(Qty::mul($ownedQty, $avg), Qty::mul($qty, $unitCost)), $newOwned);
                    if (Qty::isNeg($qty)) {     // negative "in" (reversal) leaves the average alone
                        $newAvg = $avg;
                    }
                } elseif ($valuation === 'out') {
                    $unitCost = $avg;
                    $newOwned = Qty::add($ownedQty, $qty);
                    $newAvg   = $avg;
                } else {
                    $unitCost = $avg;
                    $newOwned = $ownedQty;
                    $newAvg   = $avg;
                }
                $value = Qty::mul($qty, $unitCost);

                $row = [
                    'id'             => StockMove::generateStringId(),
                    'seq'            => ++$seq,
                    'posting_id'     => $postingId,
                    'move_type'      => $line['move_type'],
                    'product_id'     => $product->id,
                    'warehouse_id'   => $warehouse->id,
                    'bin_id'         => $binId,
                    'lot'            => $lot !== '' ? $lot : null,
                    'state'          => $state,
                    'quantity'       => $qty,
                    'unit_cost'      => $unitCost,
                    'value'          => $value,
                    'balance_after'  => $newBalance,
                    'avg_cost_after' => $newAvg,
                    'source_type'    => $posting['source_type'] ?? null,
                    'source_id'      => $posting['source_id'] ?? null,
                    'reference'      => isset($posting['reference']) ? mb_substr($posting['reference'], 0, 60) : null,
                    'notes'          => isset($line['notes']) && $line['notes'] !== '' ? mb_substr($line['notes'], 0, 255) : null,
                    'user_id'        => $posting['user_id'] ?? auth()->id(),
                    'occurred_on'    => $posting['occurred_on'] ?? now()->toDateString(),
                    'created_at'     => $now,
                    'prev_hash'      => $prevHash,
                ];
                $row['hash'] = StockHasher::hash($row);
                $prevHash    = $row['hash'];

                DB::table('stock_moves')->insert($row);
                DB::table('stock_balances')->where('id', $balance->id)->update(['quantity' => $newBalance, 'last_move_seq' => $seq, 'updated_at' => $now]);

                $costUpdate = ['quantity' => $newOwned, 'avg_cost' => $newAvg, 'value' => Qty::mul($newOwned, $newAvg), 'updated_at' => $now];
                if ($valuation === 'in' && ! Qty::isNeg($qty) && in_array($line['move_type'], ['receipt', 'opening'], true)) {
                    $costUpdate += ['last_cost' => $unitCost, 'last_received_at' => $now];
                }
                if ($valuation === 'out') {
                    $costUpdate['last_issued_at'] = $now;
                }
                DB::table('product_costs')->where('product_id', $product->id)->update($costUpdate);
            }

            DB::table('stock_chain')->where('id', 'main')->update(['last_seq' => $seq, 'last_hash' => $prevHash, 'updated_at' => $now]);

            return StockPosting::findOrFail($postingId);
        });
    }

    private function assertLine(array $line, Product $product, Warehouse $warehouse, int $n): void
    {
        $states = array_keys(config('inventory.stock_states', []));
        if (! in_array($line['state'] ?? null, $states, true)) {
            throw StockException::because("Line {$n}: unknown stock state \"" . ($line['state'] ?? '') . '".');
        }
        if (! isset(\App\Models\StockMove::TYPES[$line['move_type'] ?? ''])) {
            throw StockException::because("Line {$n}: unknown move type.");
        }
        if (Qty::isZero(Qty::fmt($line['quantity'] ?? 0))) {
            throw StockException::because("Line {$n} ({$product->sku}): quantity cannot be zero.");
        }
        if ($product->product_type === 'service') {
            throw StockException::because("Line {$n}: {$product->sku} is a service and holds no stock.");
        }
        if ($product->tracking !== 'none' && blank($line['lot'] ?? null)) {
            throw StockException::because("Line {$n}: {$product->sku} is tracked by " . ($product->tracking === 'serial' ? 'serial number' : 'batch') . ' — enter it.');
        }
        if ($product->tracking === 'serial' && abs((float) $line['quantity']) != 1.0) {
            throw StockException::because("Line {$n}: {$product->sku} is serial-tracked — one line per serial number (quantity 1).");
        }
        $decimals = (int) ($product->baseUnit?->decimals ?? 4);
        if (round((float) $line['quantity'], $decimals) != (float) $line['quantity']) {
            throw StockException::because("Line {$n}: {$product->sku} is counted in " . ($product->baseUnit?->code ?? 'units') . " — at most {$decimals} decimal place(s).");
        }
        if (! empty($line['bin_id']) && ! DB::table('bins')->where('id', $line['bin_id'])->where('warehouse_id', $warehouse->id)->exists()) {
            throw StockException::because("Line {$n}: the bin does not belong to warehouse {$warehouse->code}.");
        }
    }
}
