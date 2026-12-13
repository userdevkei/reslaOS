<?php

namespace App\Services\Sales;

use App\Models\Quotation;
use App\Models\QuotationAcceptance;
use App\Models\SalesDelivery;
use App\Models\SalesDeliveryLine;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use App\Models\StockReservation;
use App\Models\Task;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Customers\CustomerService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Stock\Qty;
use App\Services\Stock\StockService;
use App\Services\Workflow\Flow;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M008 sales orders.
 *  - Created only from accepted quotation lines (each quote line → at most one order line; prices copied as quoted).
 *  - Confirm: customer must be active; credit customers within limit (open exposure + this order), otherwise credit approval.
 *  - On confirmation stock is allocated through the reservation engine (source_type 'order', one or more holds per line,
 *    no expiry); what cannot be held is backordered and a sourcing task goes to purchasing.
 *  - Delivery issues reserved stock (move type 'sale') under a delivery note; the order completes when all is delivered.
 *  - Cancel / close short release every hold.
 */
class SalesOrderService
{
    public function __construct(private StockService $stock, private CustomerService $customers) {}

    /** @param Collection<int, \App\Models\QuotationLine> $lines accepted lines */
    public function createFromAcceptance(Quotation $quote, QuotationAcceptance $acceptance, Collection $lines, array $opts, User $by): SalesOrder
    {
        if ($lines->isEmpty() || $lines->contains(fn ($l) => $l->status !== 'accepted' || $l->quotation_id !== $quote->id)) {
            throw ValidationException::withMessages(['order' => 'Orders are created from accepted lines of this quotation only.']);
        }
        $warehouse = Warehouse::findOrFail($opts['warehouse_id'] ?? $quote->warehouse_id);
        $customer  = $quote->customer;

        $order = SalesOrder::create([
            'number' => DocumentNumber::next(config('sales.order.prefix', 'SO')), 'customer_id' => $customer->id,
            'quotation_id' => $quote->id, 'acceptance_id' => $acceptance->id, 'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id,
            'status' => 'draft', 'fulfilment' => 'unallocated', 'order_date' => today(), 'required_date' => $opts['required_date'] ?? null,
            'customer_reference' => $opts['customer_reference'] ?? $acceptance->reference, 'delivery_address' => $opts['delivery_address'] ?? null,
            'payment_mode' => $customer->isCredit() ? 'credit' : 'cash', 'credit_days' => $customer->isCredit() ? $customer->credit_days : 0,
            'currency' => $quote->currency, 'created_by' => $by->id,
        ]);

        foreach ($lines->sortBy('line_no')->values() as $i => $l) {
            $qty = $l->orderedQuantity();   // BR06: only the accepted quantity, at the price issued on the quotation
            SalesOrderLine::create([
                'sales_order_id' => $order->id, 'line_no' => $i + 1, 'quotation_line_id' => $l->id, 'product_id' => $l->product_id,
                'description' => $l->description, 'quantity' => $qty, 'unit_price' => $l->unit_price, 'discount_percent' => $l->discount_percent,
                'net_price' => $l->net_price, 'tax_class_id' => $l->tax_class_id, 'tax_rate' => $l->tax_rate,
                'line_total' => abs($qty - (float) $l->quantity) < 0.00005 ? $l->line_total : round((float) $l->net_price * $qty, 2),
            ]);
        }
        $this->recalculate($order, $lines);
        Flow::event('sales_order.created', $order, ['quotation_id' => $quote->id, 'lines' => $lines->count(), 'total' => (float) $order->total]);

        if (! empty($opts['confirm'])) {
            $engine = app(WorkflowEngine::class);
            if ($engine->blocker($order, 'sales_order', 'confirm', $by) === null) {
                $engine->apply($order, 'sales_order', 'confirm', $by, 'Confirmed on acceptance');
            } elseif ($engine->blocker($order, 'sales_order', 'submit', $by) === null) {
                $engine->apply($order, 'sales_order', 'submit', $by, 'Over credit limit on acceptance');
            }
        }

        return $order->refresh();
    }

    public function update(SalesOrder $order, array $data): void
    {
        if (! in_array($order->status, ['draft', 'confirmed', 'pending_approval'], true)) {
            throw ValidationException::withMessages(['order' => 'This order is closed.']);
        }
        $fields = ['required_date', 'customer_reference', 'delivery_address', 'notes'];
        if ($this->canChangeWarehouse($order)) {
            $fields[] = 'warehouse_id';
        }
        $data = array_intersect_key($data, array_flip($fields));
        $moved = isset($data['warehouse_id']) && $data['warehouse_id'] !== $order->warehouse_id;
        if (isset($data['warehouse_id'])) {
            $data['branch_id'] = Warehouse::findOrFail($data['warehouse_id'])->branch_id;
        }
        $order->fill($data)->save();

        // A confirmed order switched to another warehouse tries to hold stock there straight away.
        if ($moved && $order->status === 'confirmed') {
            $this->allocate($order->refresh(), auth()->user());
        }
    }

    /** Supply warehouse can change until anything is held or delivered. */
    public function canChangeWarehouse(SalesOrder $order): bool
    {
        if (! in_array($order->status, ['draft', 'pending_approval', 'confirmed'], true)) {
            return false;
        }

        return ! $order->lines()->where(fn ($q) => $q->where('quantity_reserved', '>', 0)->orWhere('quantity_delivered', '>', 0))->exists();
    }

    /**
     * Available stock elsewhere for each backordered line: [line id => [['code' => 'NBO-1', 'available' => 40.0], …]].
     */
    public function availableElsewhere(SalesOrder $order): array
    {
        $out = [];
        foreach ($order->lines as $line) {
            if ($line->backordered() <= 0) {
                continue;
            }
            $out[$line->id] = DB::table('stock_balances')->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')
                ->where(['stock_balances.product_id' => $line->product_id, 'stock_balances.state' => 'available'])
                ->where('stock_balances.warehouse_id', '!=', $order->warehouse_id)
                ->groupBy('warehouses.id', 'warehouses.code')->havingRaw('SUM(stock_balances.quantity) > 0')
                ->orderByRaw('SUM(stock_balances.quantity) DESC')
                ->get([DB::raw('warehouses.code as code'), DB::raw('SUM(stock_balances.quantity) as available')])
                ->map(fn ($r) => ['code' => $r->code, 'available' => (float) $r->available])->all();
        }

        return $out;
    }

    public function recalculate(SalesOrder $order, ?Collection $quoteLines = null): void
    {
        $lines = $order->lines()->with('quotationLine')->get();
        $sub   = round((float) $lines->sum('line_total'), 2);
        $tax   = round((float) $lines->sum(fn ($l) => (float) $l->line_total * (float) $l->tax_rate / 100), 2);
        // Quote lines carry their own discount; counter lines measure it against the list price recorded at sale.
        $disc  = round((float) $lines->sum(fn ($l) => ($l->quotationLine ? max(0, ((float) $l->quotationLine->reference_price - (float) $l->net_price) * (float) $l->quantity) : null)
            ?? ($l->reference_price !== null ? max(0, ((float) $l->reference_price - (float) $l->net_price) * (float) $l->quantity) : 0)), 2);
        $order->forceFill(['subtotal' => $sub, 'tax_total' => $tax, 'total' => round($sub + $tax, 2), 'discount_total' => $disc])->save();
    }

    /* ============================ guards (workflow) ============================ */

    public function confirmBlocker(SalesOrder $order, User $user): ?string
    {
        if ($m = $this->customerBlocker($order)) {
            return $m;
        }
        $excess = $this->creditExcess($order);

        return $excess > 0 ? 'Over the credit limit by KES ' . number_format($excess, 2) . ' — submit it for credit approval.' : null;
    }

    public function submitBlocker(SalesOrder $order, User $user): ?string
    {
        if ($m = $this->customerBlocker($order)) {
            return $m;
        }

        return $this->creditExcess($order) <= 0 ? 'Within credit — confirm it directly.' : null;
    }

    /** KES above the customer's limit if this order is confirmed (0 for cash customers). Stored on the order. */
    public function creditExcess(SalesOrder $order): float
    {
        $customer = $order->customer;
        if ($order->payment_mode !== 'credit' && ! config('sales.order.cash_requires_approval')) {
            return 0.0;
        }
        $exposure = $this->customers->exposure($customer, $order->id) + (float) $order->total;
        $excess   = max(0, round($exposure - (float) $customer->credit_limit, 2));
        if ((float) $order->credit_excess !== $excess) {
            $order->forceFill(['credit_excess' => $excess])->saveQuietly();
        }

        return $excess;
    }

    public function cancelBlocker(SalesOrder $order, User $user): ?string
    {
        return $order->deliveries()->exists() ? 'Goods were already delivered — close the order short instead.' : null;
    }

    public function closeBlocker(SalesOrder $order, User $user): ?string
    {
        return $order->deliveries()->exists() ? null : 'Nothing delivered yet — cancel the order instead.';
    }

    private function customerBlocker(SalesOrder $order): ?string
    {
        $c = $order->customer;
        if ($c->status !== 'active') {
            return "{$c->name} is " . str_replace('_', ' ', $c->status) . ($c->status_reason ? ": {$c->status_reason}" : '') . '.';
        }

        return $order->lines()->exists() ? null : 'The order has no lines.';
    }

    /* ============================ hooks ============================ */

    /** confirm / approve → stamp and allocate stock. */
    public function onConfirmed(SalesOrder $order, User $user): void
    {
        $order->forceFill(['confirmed_by' => $user->id, 'confirmed_at' => now()])->save();
        $this->allocate($order, $user);
        \App\Jobs\SendCustomerDocument::trigger('order_confirmed', $order->id);
    }

    /** cancel / close short → release holds, cancel what was not delivered. */
    public function onClosed(SalesOrder $order, User $user, ?string $note = null): void
    {
        foreach ($order->lines()->get() as $line) {
            $this->releaseLine($line, $user);
            $left = $line->outstanding();
            if ($left > 0) {
                $line->forceFill(['quantity_cancelled' => Qty::add(Qty::fmt($line->quantity_cancelled), Qty::fmt($left))])->save();
            }
        }
        $order->forceFill(['cancel_reason' => $note ? mb_substr($note, 0, 255) : null])->save();
        Flow::done($order, 'follow_up', 'cancelled', $user, 'Order ' . $order->status);
        $this->refreshFulfilment($order);
    }

    /* ============================ allocation ============================ */

    /** Hold available stock for every outstanding, unheld quantity. Returns [line_no => message] for what could not be held. */
    public function allocate(SalesOrder $order, User $by): array
    {
        if ($order->status !== 'confirmed') {
            throw ValidationException::withMessages(['order' => 'Only confirmed orders are allocated.']);
        }
        $warehouse = $order->warehouse;
        $short = [];

        foreach ($order->lines()->with('product')->get() as $line) {
            $this->syncReserved($line);
            $need = $line->backordered();
            if ($need <= 0) {
                continue;
            }
            $take = min($need, $this->stock->availableQty($line->product, $warehouse->id));
            if ($take > 0) {
                try {
                    $this->stock->reserve($line->product, $warehouse, $take, [
                        'source_type' => 'order', 'source_reference' => $line->id, 'customer_name' => mb_substr($order->customer->name, 0, 190),
                        'expires_at' => null, 'notes' => "{$order->number} line {$line->line_no}",
                    ], $by);
                } catch (ValidationException $e) {
                    $short[$line->line_no] = collect($e->errors())->flatten()->first();
                    continue;
                }
                $this->syncReserved($line);
            }
            if ($line->backordered() > 0) {
                $short[$line->line_no] = Qty::show($line->backordered()) . " {$line->product->sku} not in stock at {$warehouse->code}";
            }
        }

        $this->refreshFulfilment($order);
        if ($short) {
            $this->backorderTask($order, $short, $by);
        } else {
            Flow::done($order, 'follow_up', 'done', $by, 'Fully allocated');
        }
        Flow::event('sales_order.allocated', $order, ['fulfilment' => $order->fulfilment, 'short_lines' => array_keys($short)]);

        return $short;
    }

    public function releaseLine(SalesOrderLine $line, User $by): void
    {
        $line->reservations()->where('status', 'active')->get()->each(fn (StockReservation $r) => $this->stock->release($r, null, $by));
        $this->syncReserved($line);
    }

    /** quantity_reserved = what the line's active holds still keep (survives manual releases elsewhere). */
    public function syncReserved(SalesOrderLine $line): void
    {
        $held = round((float) $line->reservations()->where('status', 'active')->get()->sum(fn (StockReservation $r) => $r->open()), 4);
        if (abs($held - (float) $line->quantity_reserved) > 0.00005) {
            $line->forceFill(['quantity_reserved' => $held])->save();
        }
    }

    public function refreshFulfilment(SalesOrder $order): void
    {
        $lines = $order->lines()->get();
        $outstanding = $lines->sum(fn ($l) => $l->outstanding());
        $delivered   = $lines->sum(fn ($l) => (float) $l->quantity_delivered);
        $unheld      = $lines->sum(fn ($l) => $l->backordered());
        $held        = $lines->sum(fn ($l) => (float) $l->quantity_reserved);

        $state = match (true) {
            $outstanding <= 0.00005 && $delivered > 0 => 'delivered',
            $delivered > 0                             => 'partially_delivered',
            $outstanding > 0 && $unheld <= 0.00005     => 'allocated',
            $held > 0                                  => 'partially_allocated',
            default                                    => 'unallocated',
        };
        if ($order->fulfilment !== $state) {
            $order->forceFill(['fulfilment' => $state])->save();
        }
    }

    private function backorderTask(SalesOrder $order, array $short, User $by): void
    {
        $exists = Task::open()->where(['subject_type' => $order->getMorphClass(), 'subject_id' => $order->id, 'type' => 'follow_up'])->exists();
        if ($exists) {
            return;
        }
        Flow::task([
            'type' => 'follow_up', 'title' => "Source backorder for {$order->number} — {$order->customer->name}",
            'body' => collect($short)->map(fn ($m, $no) => "Line {$no}: {$m}")->implode("\n"), 'subject' => $order,
            'url' => route('orders.show', $order), 'assignee_permission' => config('sales.order.backorder_task_permission', 'purchase_orders.create'),
            'branch_id' => $order->branch_id, 'priority' => 'high',
        ], $by);
        Flow::event('sales_order.backordered', $order, ['lines' => $short]);
    }

    /* ============================ delivery ============================ */

    /**
     * Issue held stock to the customer under a delivery note.
     * @param array<string, float|string> $quantities order line id => quantity to deliver now (≤ held)
     */
    public function deliver(SalesOrder $order, array $quantities, array $data, User $by): SalesDelivery
    {
        if ($order->status !== 'confirmed') {
            throw ValidationException::withMessages(['order' => 'Only confirmed orders can be delivered.']);
        }
        $lines = $order->lines()->with('product')->get()->keyBy('id');
        $plan  = [];
        foreach ($quantities as $id => $q) {
            $q = round((float) $q, 4);
            if ($q <= 0) {
                continue;
            }
            $line = $lines->get($id) ?? throw ValidationException::withMessages(['quantities' => 'Unknown line.']);
            $this->syncReserved($line);
            if ($q > (float) $line->quantity_reserved + 0.00005) {
                throw ValidationException::withMessages(["quantities.{$id}" => "Line {$line->line_no}: only " . Qty::show($line->quantity_reserved) . ' held — allocate stock first.']);
            }
            $plan[$id] = $q;
        }
        if (! $plan) {
            throw ValidationException::withMessages(['quantities' => 'Enter at least one quantity to deliver.']);
        }

        return DB::transaction(function () use ($order, $plan, $lines, $data, $by) {
            $delivery = SalesDelivery::create([
                'number' => DocumentNumber::next(config('sales.order.delivery_prefix', 'DN')), 'sales_order_id' => $order->id,
                'delivery_date' => $data['delivery_date'] ?? today(), 'method' => ($data['method'] ?? 'delivery') === 'collection' ? 'collection' : 'delivery',
                'received_by' => $data['received_by'] ?? null,
                'vehicle_reg' => $data['vehicle_reg'] ?? null, 'notes' => $data['notes'] ?? null, 'created_by' => $by->id,
            ]);

            foreach ($plan as $id => $qty) {
                $line = $lines[$id];
                $left = $qty;
                foreach ($line->reservations()->where('status', 'active')->orderBy('created_at')->get() as $r) {
                    if ($left <= 0) {
                        break;
                    }
                    $take = round(min($left, $r->open()), 4);
                    if ($take > 0) {
                        $this->stock->issue($r, $take, $delivery->number, $by, 'sale');
                        $left = round($left - $take, 4);
                    }
                }
                SalesDeliveryLine::create(['sales_delivery_id' => $delivery->id, 'sales_order_line_id' => $line->id, 'product_id' => $line->product_id, 'quantity' => $qty]);
                $line->forceFill(['quantity_delivered' => Qty::add(Qty::fmt($line->quantity_delivered), Qty::fmt($qty))])->save();
                $this->syncReserved($line);
            }

            $this->refreshFulfilment($order->refresh());
            app(\App\Services\Finance\InvoiceService::class)->fromDelivery($delivery, $by);   // M009: tax invoice for what left the store
            Flow::event('sales_order.delivered', $order, ['delivery_id' => $delivery->id, 'number' => $delivery->number]);
            if ($order->fulfilment === 'delivered') {
                app(WorkflowEngine::class)->apply($order, 'sales_order', 'complete', $by, "Fully delivered ({$delivery->number})");
            }
            // Customer email: delivered → delivery email (the last one also says the order is complete);
            // collected in person and the order is now complete → completion email; partial collection → collection email.
            $done = $order->fulfilment === 'delivered';
            if ($delivery->method === 'collection' && $done) {
                \App\Jobs\SendCustomerDocument::trigger('order_completed', $order->id);
            } else {
                \App\Jobs\SendCustomerDocument::trigger('delivery', $delivery->id);
                if ($done && ! config('sales.customer_emails.delivery', true)) {
                    \App\Jobs\SendCustomerDocument::trigger('order_completed', $order->id);
                }
            }

            return $delivery;
        });
    }

    /* ============================ scheduled ============================ */

    /** Try to hold stock for backordered lines (oldest required date first). */
    public function allocateBackorders(User $system): int
    {
        $count = 0;
        SalesOrder::where('status', 'confirmed')->whereIn('fulfilment', ['unallocated', 'partially_allocated', 'partially_delivered'])
            ->orderByRaw('required_date IS NULL')->orderBy('required_date')->orderBy('confirmed_at')->limit(300)->get()
            ->each(function (SalesOrder $o) use ($system, &$count) {
                try {
                    $before = $o->fulfilment;
                    $this->allocate($o, $system);
                    $count += (int) ($o->refresh()->fulfilment !== $before);
                } catch (\Throwable $e) {
                    report($e);
                }
            });

        return $count;
    }
}
