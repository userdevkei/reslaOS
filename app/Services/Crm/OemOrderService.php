<?php

namespace App\Services\Crm;

use App\Models\OemOrder;
use App\Models\OemOrderLine;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\SalesOrderLine;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Workflow\Flow;
use App\Support\SheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M022 Isuzu East Africa (OEM distributor) orders, layered on LPOs:
 *  - Suggested order: customer backorders (M008) not yet on an OEM order + items below reorder level (net of open LPOs).
 *  - Creates a normal draft LPO (approval, PDF, GRN as usual) plus OEM tracking per line: distributor order no.,
 *    confirmed / back-ordered / shipped / cancelled quantities, ETA, supersession, linked customer order line.
 *  - Distributor updates by form or by uploading their back-order report; customers' sales orders see the ETA.
 */
class OemOrderService
{
    public function __construct(private PurchaseOrderService $orders) {}

    public function distributors(): Collection
    {
        return Supplier::usable()->where('type', 'oem_distributor')->orderBy('name')->get();
    }

    /** @return Collection<int, array{product: Product, qty: float, reason: string, sales_order_line_id: ?string, customer: ?string}> */
    public function suggestion(Warehouse $warehouse): Collection
    {
        $rows = collect();

        // 1. Customer backorders at this warehouse, not already on an open OEM order.
        $onOem = OemOrderLine::whereHas('order', fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled']))->whereNotNull('sales_order_line_id')->pluck('sales_order_line_id');
        SalesOrderLine::with(['product', 'order.customer'])->whereNotIn('id', $onOem)
            ->whereHas('order', fn ($q) => $q->where('status', 'confirmed')->where('warehouse_id', $warehouse->id))->get()
            ->filter(fn (SalesOrderLine $l) => $l->backordered() > 0)
            ->each(fn (SalesOrderLine $l) => $rows->push(['product' => $l->product, 'qty' => $l->backordered(), 'reason' => "Backorder {$l->order->number}",
                'sales_order_line_id' => $l->id, 'customer' => $l->order->customer->name]));

        // 2. Reorder: available + on open LPOs below reorder level.
        $onOrder = PurchaseOrderLine::whereHas('order', fn ($q) => $q->whereIn('status', ['draft', 'submitted', 'approved', 'partially_received'])->where('warehouse_id', $warehouse->id))
            ->selectRaw('product_id, SUM(quantity - quantity_received) as q')->groupBy('product_id')->pluck('q', 'product_id');
        $avail = DB::table('stock_balances')->where('warehouse_id', $warehouse->id)->whereIn('state', ['available', 'reserved'])
            ->selectRaw('product_id, SUM(quantity) as q')->groupBy('product_id')->pluck('q', 'product_id');
        Product::where('status', 'active')->where('product_type', 'stock')->whereNotNull('reorder_level')->where('reorder_level', '>', 0)->get()
            ->each(function (Product $p) use ($rows, $onOrder, $avail) {
                $position = (float) ($avail[$p->id] ?? 0) + max(0, (float) ($onOrder[$p->id] ?? 0));
                if ($position < (float) $p->reorder_level) {
                    $qty = max((float) ($p->reorder_qty ?? 0), (float) $p->reorder_level - $position);
                    $rows->push(['product' => $p, 'qty' => round($qty, 4), 'reason' => 'Below reorder level (' . (float) $p->reorder_level . ', have ' . round($position, 2) . ')',
                                 'sales_order_line_id' => null, 'customer' => null]);
                }
            });

        return $rows->sortBy(fn ($r) => $r['product']->sku)->values();
    }

    /**
     * @param array<int, array{product_id: string, quantity: float|string, sales_order_line_id?: ?string}> $lines
     */
    public function create(Supplier $supplier, Warehouse $warehouse, string $type, array $lines, User $by, ?string $notes = null): OemOrder
    {
        $lines = array_values(array_filter($lines, fn ($l) => filled($l['product_id'] ?? null) && (float) ($l['quantity'] ?? 0) > 0));
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => 'Tick at least one line with a quantity.']);
        }

        return DB::transaction(function () use ($supplier, $warehouse, $type, $lines, $by, $notes) {
            $po = $this->orders->create(['supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'currency' => $supplier->currency,
                'notes' => trim(config("crm.oem.order_types.{$type}") . "\n" . $notes)], $by);
            $this->orders->update($po, ['supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'currency' => $supplier->currency, 'order_date' => today()->toDateString(),
                'notes' => $po->notes], array_map(fn ($l) => ['product_id' => $l['product_id'], 'quantity' => (float) $l['quantity'],
                'unit_price' => $this->lastPrice($l['product_id'], $supplier->id), 'description' => ! empty($l['sales_order_line_id']) ? 'For customer backorder' : null], $lines), $by);

            $oem = OemOrder::create(['purchase_order_id' => $po->id, 'order_type' => $type, 'status' => 'preparing', 'notes' => $notes, 'created_by' => $by->id]);
            foreach ($po->lines()->orderBy('line_no')->get() as $i => $poLine) {
                OemOrderLine::create(['oem_order_id' => $oem->id, 'purchase_order_line_id' => $poLine->id, 'sales_order_line_id' => $lines[$i]['sales_order_line_id'] ?? null]);
            }
            Flow::event('oem_order.created', $oem, ['purchase_order_id' => $po->id, 'lines' => count($lines)]);

            return $oem;
        });
    }

    /** Mark as placed with the distributor (after the LPO is approved). */
    public function submit(OemOrder $oem, ?string $reference, User $by): void
    {
        if (! in_array($oem->purchaseOrder->status, ['approved', 'partially_received'], true)) {
            throw ValidationException::withMessages(['oem' => 'Approve the LPO first — only approved LPOs are sent to the distributor.']);
        }
        $oem->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'oem_reference' => $reference ?: $oem->oem_reference])->save();
        Flow::event('oem_order.submitted', $oem, ['reference' => $reference]);
    }

    /**
     * Distributor acknowledgement / back-order update for lines.
     * @param array<string, array{confirmed_qty?:mixed, backorder_qty?:mixed, shipped_qty?:mixed, cancelled_qty?:mixed, eta?:?string, superseded_by?:?string, notes?:?string}> $updates keyed by oem line id
     */
    public function applyUpdate(OemOrder $oem, array $header, array $updates, User $by): void
    {
        DB::transaction(function () use ($oem, $header, $updates, $by) {
            $oem->fill(array_filter([
                'oem_reference' => $header['oem_reference'] ?? null, 'acknowledgement_no' => $header['acknowledgement_no'] ?? null,
                'shipment_ref' => $header['shipment_ref'] ?? null, 'eta' => $header['eta'] ?? null,
            ], fn ($v) => filled($v)));
            if (! $oem->acknowledged_at && (filled($header['acknowledgement_no'] ?? null) || $updates)) {
                $oem->acknowledged_at = now();
            }
            $lines = $oem->lines()->with(['poLine', 'salesOrderLine.order'])->get()->keyBy('id');
            foreach ($updates as $id => $u) {
                $line = $lines->get($id) ?? throw ValidationException::withMessages(['lines' => 'Unknown line.']);
                $this->applyLine($line, $u);
            }
            $this->refreshStatus($oem);
            $oem->save();
            audit('updated', "OEM order {$oem->purchaseOrder->number}: distributor update", $oem, [], [], ['lines' => count($updates)]);
        });
    }

    /**
     * Distributor back-order report (Excel/CSV). Columns: part_number (OEM no. or SKU), order_ref (optional),
     * confirmed_qty, backorder_qty, shipped_qty, cancelled_qty, eta, superseded_by. Matched to open OEM order lines.
     * @return array{updated: int, unmatched: string[]}
     */
    public function importReport(UploadedFile $file, User $by): array
    {
        $rows = SheetReader::rows($file, ['part_number']);
        $open = OemOrderLine::with(['order.purchaseOrder', 'poLine.product', 'salesOrderLine.order'])
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled', 'preparing']))->get();
        $updated = 0;
        $unmatched = [];
        $touched = collect();

        DB::transaction(function () use ($rows, $open, &$updated, &$unmatched, $touched) {
            foreach ($rows as $r => $row) {
                $num = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $row['part_number']));
                $ref = strtoupper(trim((string) ($row['order_ref'] ?? '')));
                $line = $open->first(function (OemOrderLine $l) use ($num, $ref) {
                    $p = $l->poLine?->product;
                    $match = $p && in_array($num, [strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $p->oem_number)), strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $p->sku))], true);

                    return $match && ($ref === '' || in_array($ref, [strtoupper((string) $l->order->oem_reference), strtoupper($l->order->purchaseOrder->number)], true));
                });
                if (! $line) {
                    $unmatched[] = "Row {$r}: {$row['part_number']}" . ($ref ? " ({$ref})" : '');
                    continue;
                }
                $eta = SheetReader::date($row['eta'] ?? null);
                $this->applyLine($line, [
                    'confirmed_qty' => $row['confirmed_qty'] ?? null, 'backorder_qty' => $row['backorder_qty'] ?? null, 'shipped_qty' => $row['shipped_qty'] ?? null,
                    'cancelled_qty' => $row['cancelled_qty'] ?? null, 'eta' => $eta ?: null, 'superseded_by' => $row['superseded_by'] ?? null,
                ]);
                $touched->push($line->order);
                $updated++;
            }
            $touched->unique('id')->each(function (OemOrder $o) {
                $o->acknowledged_at ??= now();
                $this->refreshStatus($o);
                $o->save();
            });
        });

        return ['updated' => $updated, 'unmatched' => $unmatched];
    }

    private function applyLine(OemOrderLine $line, array $u): void
    {
        $num = fn ($v) => $v === null || $v === '' ? null : (float) str_replace(',', '', (string) $v);
        $oldEta = $line->eta?->toDateString();
        foreach (['confirmed_qty', 'backorder_qty', 'shipped_qty', 'cancelled_qty'] as $f) {
            if (($v = $num($u[$f] ?? null)) !== null) {
                if ($v < 0) {
                    throw ValidationException::withMessages(['lines' => 'Quantities cannot be negative.']);
                }
                $line->{$f} = $v;
            }
        }
        if (array_key_exists('eta', $u) && filled($u['eta'])) {
            $line->eta = $u['eta'];
        }
        if (filled($u['superseded_by'] ?? null)) {
            $line->superseded_by = mb_substr($u['superseded_by'], 0, 60);
        }
        if (filled($u['notes'] ?? null)) {
            $line->notes = mb_substr($u['notes'], 0, 255);
        }
        $ordered = (float) $line->poLine->quantity;
        $line->oem_status = match (true) {
            filled($line->superseded_by) && (float) $line->shipped_qty <= 0 => 'superseded',
            (float) $line->cancelled_qty >= $ordered                     => 'cancelled',
            (float) $line->shipped_qty >= $ordered - (float) $line->cancelled_qty && (float) $line->shipped_qty > 0 => 'shipped',
            (float) $line->shipped_qty > 0                               => 'partially_shipped',
            (float) $line->backorder_qty > 0                             => 'backordered',
            (float) $line->confirmed_qty > 0                             => 'confirmed',
            default                                                      => 'pending',
        };
        $line->updated_from_oem_at = now();
        $line->save();

        // Tell the salesperson whose customer is waiting when the ETA moves.
        if ($line->salesOrderLine && $line->eta && $line->eta->toDateString() !== $oldEta) {
            $order = $line->salesOrderLine->order;
            Flow::notify($order->created_by, "ETA for {$order->number}: " . $line->eta->format('d M Y'),
                ($line->poLine->product?->sku ?? '') . ' from Isuzu EA · ' . strip_tags($line->statusBadge()), route('orders.show', $order), 'info', false);
        }
    }

    private function refreshStatus(OemOrder $oem): void
    {
        if (in_array($oem->status, ['closed', 'cancelled'], true)) {
            return;
        }
        $lines = $oem->lines()->get();
        $active = $lines->reject(fn ($l) => in_array($l->oem_status, ['cancelled', 'superseded'], true));
        $oem->status = match (true) {
            $active->isNotEmpty() && $active->every(fn ($l) => $l->oem_status === 'shipped') => 'shipped',
            $active->contains(fn ($l) => in_array($l->oem_status, ['shipped', 'partially_shipped'], true)) => 'partially_shipped',
            $oem->acknowledged_at !== null => 'acknowledged',
            default => $oem->status,
        };
        $oem->eta = $active->pluck('eta')->filter()->max() ?? $oem->eta;
    }

    public function close(OemOrder $oem, string $status, User $by): void
    {
        $oem->forceFill(['status' => $status])->save();
        Flow::event('oem_order.' . $status, $oem, []);
    }

    private function lastPrice(string $productId, string $supplierId): float
    {
        return (float) (PurchaseOrderLine::where('product_id', $productId)->whereHas('order', fn ($q) => $q->where('supplier_id', $supplierId)->whereNotIn('status', ['draft', 'cancelled']))
            ->latest('created_at')->value('unit_price')
            ?? DB::table('product_costs')->where('product_id', $productId)->value('last_cost') ?? 0);
    }
}
