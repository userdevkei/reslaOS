<?php

namespace App\Services\Stock;

use App\Models\Product;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Flow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M004 queries (availability) and reservations.
 * Available-to-promise = balance in state "available" (reserved, quarantine, damaged and in-transit are excluded).
 */
class StockService
{
    public function __construct(private StockLedger $ledger) {}

    /**
     * Quantities per warehouse and state for one product.
     *
     * @return Collection<string, array{warehouse: Warehouse, states: array<string, float>, available: float, on_hand: float}>
     */
    public function availability(Product $product, ?string $warehouseId = null): Collection
    {
        $rows = DB::table('stock_balances')
            ->where('product_id', $product->id)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->selectRaw('warehouse_id, state, SUM(quantity) as qty')
            ->groupBy('warehouse_id', 'state')
            ->get()
            ->groupBy('warehouse_id');

        $warehouses = Warehouse::with('branch:id,name,code')->whereIn('id', $rows->keys())->orderBy('code')->get();

        return $warehouses->mapWithKeys(function (Warehouse $w) use ($rows) {
            $states = array_fill_keys(array_keys(config('inventory.stock_states')), 0.0);
            foreach ($rows->get($w->id, []) as $r) {
                $states[$r->state] = round((float) $r->qty, 4);
            }
            $onHand = $states['available'] + $states['reserved'] + ($states['quarantine'] ?? 0) + ($states['damaged'] ?? 0);

            return [$w->id => ['warehouse' => $w, 'states' => $states, 'available' => $states['available'], 'on_hand' => round($onHand, 4)]];
        });
    }

    public function availableQty(Product $product, string $warehouseId): float
    {
        return round((float) DB::table('stock_balances')
            ->where(['product_id' => $product->id, 'warehouse_id' => $warehouseId, 'state' => 'available'])
            ->sum('quantity'), 4);
    }

    /* ============================ Reservations ============================ */

    /**
     * Hold available stock. Picks slots (bin/lot) automatically unless bin/lot are given.
     *
     * @param array{source_type?:string, source_reference?:?string, customer_name?:?string, notes?:?string,
     *              expires_at?:?Carbon, bin_id?:?string, lot?:?string, api_client_id?:?string} $attrs
     */
    public function reserve(Product $product, Warehouse $warehouse, float $quantity, array $attrs = [], ?User $by = null): StockReservation
    {
        if ($quantity <= 0) {
            throw StockException::because('Reserve a quantity greater than zero.', 'quantity');
        }
        if (! $product->isSellable()) {
            throw StockException::because("{$product->sku} is " . strtolower($product->statusLabel()) . ' and cannot be reserved.', 'product');
        }

        return DB::transaction(function () use ($product, $warehouse, $quantity, $attrs, $by) {
            // Same lock the ledger takes: allocation and posting see one consistent picture (no double reservation).
            DB::table('stock_chain')->where('id', 'main')->lockForUpdate()->first();

            $slots = DB::table('stock_balances')
                ->where(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'state' => 'available'])
                ->where('quantity', '>', 0)
                ->when($attrs['bin_id'] ?? null, fn ($q, $b) => $q->where('bin_key', $b))
                ->when($attrs['lot'] ?? null, fn ($q, $l) => $q->where('lot', $l))
                ->orderBy('bin_key')->orderBy('lot')
                ->get();

            $available = round((float) $slots->sum('quantity'), 4);
            if ($available + 0.00005 < $quantity) {
                throw StockException::because("Only " . Qty::show($available) . " {$product->sku} available at {$warehouse->code}; cannot reserve " . Qty::show($quantity) . '.', 'quantity');
            }

            $allocations = [];
            $left = $quantity;
            foreach ($slots as $slot) {
                if ($left <= 0) {
                    break;
                }
                $take = round(min($left, (float) $slot->quantity), 4);
                $allocations[] = ['bin_id' => $slot->bin_id, 'lot' => $slot->lot !== '' ? $slot->lot : null, 'quantity' => $take];
                $left = round($left - $take, 4);
            }

            $hours   = config('inventory.reservation_default_hours');
            $reservation = StockReservation::create([
                'number'           => DocumentNumber::next('RSV'),
                'product_id'       => $product->id,
                'warehouse_id'     => $warehouse->id,
                'bin_id'           => $attrs['bin_id'] ?? null,
                'lot'              => $attrs['lot'] ?? null,
                'allocations'      => $allocations,
                'quantity'         => Qty::fmt($quantity),
                'status'           => 'active',
                'source_type'      => $attrs['source_type'] ?? 'manual',
                'source_reference' => $attrs['source_reference'] ?? null,
                'customer_name'    => $attrs['customer_name'] ?? null,
                'expires_at'       => array_key_exists('expires_at', $attrs) ? $attrs['expires_at'] : ($hours ? now()->addHours((int) $hours) : null),
                'notes'            => $attrs['notes'] ?? null,
                'api_client_id'    => $attrs['api_client_id'] ?? null,
                'created_by'       => $by?->id,
            ]);

            $this->ledger->post(
                ['key' => "reservation:{$reservation->id}:reserve", 'type' => 'reserve', 'source_type' => 'reservation',
                 'source_id' => $reservation->id, 'reference' => $reservation->number, 'user_id' => $by?->id],
                $this->pairLines($product, $warehouse, $allocations, 'available', 'reserved', 'reserve'),
            );
            Flow::event('stock.reserved', $reservation, ['sku' => $product->sku, 'warehouse' => $warehouse->code, 'quantity' => $quantity]);

            return $reservation;
        });
    }

    /** Give held stock back to available (all, or part). */
    public function release(StockReservation $reservation, ?float $quantity = null, ?User $by = null, string $status = 'released'): StockReservation
    {
        return DB::transaction(function () use ($reservation, $quantity, $by, $status) {
            DB::table('stock_chain')->where('id', 'main')->lockForUpdate()->first();
            $reservation = StockReservation::lockForUpdate()->findOrFail($reservation->id);
            $this->assertActive($reservation);

            $open     = $reservation->open();
            $quantity = $quantity === null ? $open : round($quantity, 4);
            if ($quantity <= 0 || $quantity > $open + 0.00005) {
                throw StockException::because('Release between 0 and ' . Qty::show($open) . '.', 'quantity');
            }

            [$taken, $remaining] = $this->takeFromAllocations($reservation->allocations ?? [], $quantity, true);

            $this->ledger->post(
                ['key' => "reservation:{$reservation->id}:release:" . Str::uuid(), 'type' => 'release', 'source_type' => 'reservation',
                 'source_id' => $reservation->id, 'reference' => $reservation->number, 'user_id' => $by?->id],
                $this->pairLines($reservation->product, $reservation->warehouse, $taken, 'reserved', 'available', 'release'),
            );

            $reservation->allocations       = $remaining;
            $reservation->quantity_released = Qty::add(Qty::fmt($reservation->quantity_released), Qty::fmt($quantity));
            $this->closeIfDone($reservation, $by, $status);
            $reservation->save();
            Flow::event('stock.' . ($status === 'expired' ? 'reservation_expired' : 'released'), $reservation, ['quantity' => $quantity]);

            return $reservation;
        });
    }

    /** Issue held stock out of the warehouse (sale / job card / channel order). */
    public function issue(StockReservation $reservation, float $quantity, ?string $reference = null, ?User $by = null, string $moveType = 'issue'): StockReservation
    {
        return DB::transaction(function () use ($reservation, $quantity, $reference, $by, $moveType) {
            DB::table('stock_chain')->where('id', 'main')->lockForUpdate()->first();
            $reservation = StockReservation::lockForUpdate()->findOrFail($reservation->id);
            $this->assertActive($reservation);

            $open = $reservation->open();
            $quantity = round($quantity, 4);
            if ($quantity <= 0 || $quantity > $open + 0.00005) {
                throw StockException::because('Issue between 0 and ' . Qty::show($open) . '.', 'quantity');
            }

            [$taken, $remaining] = $this->takeFromAllocations($reservation->allocations ?? [], $quantity, false);

            $lines = array_map(fn ($a) => [
                'move_type' => $moveType, 'product_id' => $reservation->product_id, 'warehouse_id' => $reservation->warehouse_id,
                'bin_id' => $a['bin_id'], 'lot' => $a['lot'], 'state' => 'reserved', 'quantity' => Qty::neg(Qty::fmt($a['quantity'])),
                'valuation' => 'out', 'notes' => $reference,
            ], $taken);

            $this->ledger->post(
                ['key' => "reservation:{$reservation->id}:issue:" . Str::uuid(), 'type' => $moveType, 'source_type' => 'reservation',
                 'source_id' => $reservation->id, 'reference' => $reference ?: $reservation->number, 'user_id' => $by?->id],
                $lines,
            );

            $reservation->allocations     = $remaining;
            $reservation->quantity_issued = Qty::add(Qty::fmt($reservation->quantity_issued), Qty::fmt($quantity));
            $this->closeIfDone($reservation, $by, 'fulfilled');
            $reservation->save();
            Flow::event('stock.issued', $reservation, ['quantity' => $quantity, 'reference' => $reference, 'move_type' => $moveType]);

            return $reservation;
        });
    }

    /** Scheduled: release reservations past their expiry. */
    public function expireDue(): int
    {
        $count = 0;
        StockReservation::where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<', now())
            ->orderBy('expires_at')->limit(500)->get()
            ->each(function (StockReservation $r) use (&$count) {
                try {
                    $this->release($r, null, null, 'expired');
                    $count++;
                } catch (\Throwable $e) {
                    report($e);
                }
            });

        return $count;
    }

    /* ------------------------------------------------------------------ */

    private function pairLines(Product $product, Warehouse $warehouse, array $allocations, string $from, string $to, string $type): array
    {
        $lines = [];
        foreach ($allocations as $a) {
            $base = ['move_type' => $type, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
                     'bin_id' => $a['bin_id'] ?? null, 'lot' => $a['lot'] ?? null, 'valuation' => 'neutral'];
            $lines[] = $base + ['state' => $from, 'quantity' => Qty::neg(Qty::fmt($a['quantity']))];
            $lines[] = $base + ['state' => $to, 'quantity' => Qty::fmt($a['quantity'])];
        }

        return $lines;
    }

    /** Split $quantity off the allocations (LIFO for releases, FIFO for issues). Returns [taken, remaining]. */
    private function takeFromAllocations(array $allocations, float $quantity, bool $lifo): array
    {
        $order = $lifo ? array_reverse($allocations) : $allocations;
        $taken = [];
        $left  = $quantity;

        foreach ($order as $i => $a) {
            if ($left <= 0) {
                break;
            }
            $take = round(min($left, (float) $a['quantity']), 4);
            if ($take <= 0) {
                continue;
            }
            $taken[] = ['bin_id' => $a['bin_id'] ?? null, 'lot' => $a['lot'] ?? null, 'quantity' => $take];
            $order[$i]['quantity'] = round((float) $a['quantity'] - $take, 4);
            $left = round($left - $take, 4);
        }

        $remaining = array_values(array_filter($lifo ? array_reverse($order) : $order, fn ($a) => (float) $a['quantity'] > 0));

        return [$taken, $remaining];
    }

    private function assertActive(StockReservation $reservation): void
    {
        if ($reservation->status !== 'active') {
            throw StockException::because("Reservation {$reservation->number} is " . strtolower(StockReservation::STATUSES[$reservation->status][0] ?? $reservation->status) . '.', 'reservation');
        }
    }

    private function closeIfDone(StockReservation $reservation, ?User $by, string $status): void
    {
        if ($reservation->open() <= 0) {
            $reservation->status    = (float) $reservation->quantity_issued > 0 ? 'fulfilled' : $status;
            $reservation->closed_by = $by?->id;
            $reservation->closed_at = now();
        }
    }
}
