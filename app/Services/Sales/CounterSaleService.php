<?php

namespace App\Services\Sales;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Access\AccessService;
use App\Services\Customers\CustomerService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Pricing\PricingService;
use App\Services\Stock\Qty;
use App\Services\Stock\StockService;
use App\Services\Workflow\Flow;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * M008 counter sale — a customer at the shop, no quotation.
 *
 *  1. Customer: existing, quick-created from name/phone/email, or the shared walk-in cash account.
 *  2. Lines priced by M013 exactly as on a quotation (customer price → lists → default) with the same controls:
 *     prices below floor need "Sell below floor price"; discount (KES vs list) must sit within the seller's own
 *     quotations.discount limit — anything larger goes through a quotation for approval.
 *  3. Sales order created with source = counter, confirmed (credit check applies to "on account"), stock reserved.
 *  4. "Collected now" posts a delivery note (method = collection) for everything held → the order completes and the
 *     customer gets the completion email (patch 10). Anything not in stock stays on backorder.
 */
class CounterSaleService
{
    public function __construct(private PricingService $pricing, private StockService $stock, private AccessService $access,
                                private CustomerService $customers, private SalesOrderService $orders, private WorkflowEngine $workflow) {}

    public function lookup(Product $product, ?Customer $customer, Warehouse $warehouse, float $qty): array
    {
        $price = $this->pricing->resolve($product, $customer, $warehouse->branch_id, $qty);

        return $price + ['available' => $this->stock->availableQty($product, $warehouse->id), 'unit' => $product->baseUnit?->code,
                         'sellable' => $product->isSellable(), 'tax_rate' => (float) ($product->taxClass?->rate ?? 0)];
    }

    /** @return array{order: SalesOrder, collected: bool, message: string} */
    public function create(array $data, User $by): array
    {
        $warehouse = Warehouse::where('is_active', true)->findOrFail($data['warehouse_id']);
        $customer  = $this->customer($data, $by);
        $walkIn    = $customer->source === 'walk_in_cash';
        $method    = $data['payment_method'];
        $collect   = ! empty($data['collect_now']);

        if ($method === 'credit' && ! $customer->isCredit()) {
            throw ValidationException::withMessages(['payment_method' => "{$customer->name} has no credit account — take payment now."]);
        }
        if (in_array($method, config('sales.counter.reference_required', []), true) && blank($data['payment_reference'] ?? null)) {
            throw ValidationException::withMessages(['payment_reference' => 'Enter the ' . config("sales.counter.payment_methods.{$method}") . ' reference (e.g. M-Pesa code).']);
        }
        if ($collect && ! Gate::forUser($by)->allows('orders.deliver')) {
            throw ValidationException::withMessages(['collect_now' => 'You may sell but not release goods. Leave "Collected now" off; the store will issue them.']);
        }

        [$rows, $discount, $belowFloor] = $this->price($data['lines'] ?? [], $customer, $warehouse);

        if ($belowFloor && ! $by->is_platform_admin && Gate::forUser($by)->denies('pricing.below_floor')) {
            throw ValidationException::withMessages(['lines' => 'Some prices are below the floor price. Raise a quotation for approval, or sell at or above floor.']);
        }
        if ($discount > 0.005 && ! $by->is_platform_admin && ! $this->access->allows($by, 'quotations.discount', $discount)) {
            throw ValidationException::withMessages(['lines' => 'Discount of KES ' . number_format($discount, 2) . ' is above your own limit. Reduce it, or raise a quotation for approval.']);
        }
        if ($walkIn) {
            foreach ($rows as $i => $r) {
                if ($r['available'] + 0.00005 < $r['quantity']) {
                    throw ValidationException::withMessages(["lines.{$i}.quantity" => "Only " . Qty::show($r['available']) . " in stock. To order the balance, capture the customer's name and phone so we can call them."]);
                }
            }
        }

        $total = round(array_sum(array_map(fn ($r) => $r['line_total'] * (1 + $r['tax_rate'] / 100), $rows)), 2);
        if ($method === 'cash' && filled($data['amount_tendered'] ?? null) && (float) $data['amount_tendered'] + 0.005 < $total) {
            throw ValidationException::withMessages(['amount_tendered' => 'Cash tendered is less than the total of KES ' . number_format($total, 2) . '.']);
        }

        return DB::transaction(function () use ($data, $by, $warehouse, $customer, $method, $collect, $rows) {
            $order = SalesOrder::create([
                'number' => DocumentNumber::next(config('sales.order.prefix', 'SO')), 'customer_id' => $customer->id, 'quotation_id' => null, 'acceptance_id' => null,
                'source' => 'counter', 'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id, 'status' => 'draft', 'fulfilment' => 'unallocated',
                'order_date' => today(), 'customer_reference' => $data['customer_reference'] ?? null, 'delivery_address' => $data['delivery_address'] ?? null,
                'payment_mode' => $method === 'credit' ? 'credit' : 'cash', 'credit_days' => $method === 'credit' ? $customer->credit_days : 0,
                'payment_method' => $method, 'payment_reference' => $data['payment_reference'] ?? null, 'amount_tendered' => $data['amount_tendered'] ?? null,
                'currency' => 'KES', 'notes' => $data['notes'] ?? null, 'created_by' => $by->id,
            ]);
            foreach ($rows as $i => $r) {
                SalesOrderLine::create([
                    'sales_order_id' => $order->id, 'line_no' => $i + 1, 'quotation_line_id' => null, 'product_id' => $r['product_id'], 'description' => $r['description'],
                    'quantity' => $r['quantity'], 'reference_price' => $r['reference_price'], 'price_source' => $r['price_source'], 'unit_price' => $r['unit_price'],
                    'discount_percent' => $r['discount_percent'], 'net_price' => $r['net_price'], 'below_floor' => $r['below_floor'], 'tax_class_id' => $r['tax_class_id'],
                    'tax_rate' => $r['tax_rate'], 'line_total' => $r['line_total'],
                ]);
            }
            $this->orders->recalculate($order);
            // M010: money taken at the counter is receipted now; it settles this order's invoice when the goods are issued.
            if ($method !== 'credit') {
                app(\App\Services\Finance\PaymentService::class)->receive($customer, ['method' => $method, 'amount' => (float) $order->refresh()->total,
                    'reference' => $data['payment_reference'] ?? null, 'sales_order_id' => $order->id, 'branch_id' => $warehouse->branch_id,
                    'notes' => "Counter sale {$order->number}", 'silent' => true], [], $by);
            }
            Flow::event('sales_order.created', $order, ['source' => 'counter', 'lines' => count($rows), 'total' => (float) $order->total]);

            // Confirm (reserves stock). On-account sales over the credit limit go to credit approval instead.
            if ($this->workflow->blocker($order, 'sales_order', 'confirm', $by) === null) {
                $this->workflow->apply($order, 'sales_order', 'confirm', $by, 'Counter sale');
            } elseif ($this->workflow->blocker($order, 'sales_order', 'submit', $by) === null) {
                $this->workflow->apply($order, 'sales_order', 'submit', $by, 'Counter sale over the credit limit');

                return ['order' => $order->refresh(), 'collected' => false, 'message' => "{$order->number} is waiting for credit approval — release the goods once it is approved."];
            } else {
                throw ValidationException::withMessages(['customer_id' => $this->workflow->blocker($order, 'sales_order', 'confirm', $by) ?? 'This sale cannot be confirmed.']);
            }

            $order->refresh()->load('lines');
            if (! $collect) {
                return ['order' => $order, 'collected' => false, 'message' => "{$order->number} confirmed. Stock is held; post the delivery note when the goods leave."];
            }
            $qty = $order->lines->mapWithKeys(fn ($l) => [$l->id => (float) $l->quantity_reserved])->filter(fn ($q) => $q > 0)->all();
            if (! $qty) {
                return ['order' => $order, 'collected' => false, 'message' => "{$order->number} confirmed, but nothing is in stock to hand over — it is on backorder."];
            }
            $dn = $this->orders->deliver($order, $qty, ['delivery_date' => today()->toDateString(), 'method' => 'collection',
                'received_by' => $data['collected_by'] ?? ($customer->source === 'walk_in_cash' ? null : $customer->name), 'notes' => 'Counter sale'], $by);
            $order->refresh();

            return ['order' => $order, 'collected' => true, 'delivery' => $dn,
                'message' => "{$order->number} done — {$dn->number} issued" . ($order->status === 'completed' ? '.' : '; the rest is on backorder.')];
        });
    }

    /* ---------------------------------------------------------------- */

    private function customer(array $data, User $by): Customer
    {
        if (filled($data['customer_id'] ?? null)) {
            $c = Customer::findOrFail($data['customer_id']);
            if ($c->status === 'blocked') {
                throw ValidationException::withMessages(['customer_id' => "{$c->name} is blocked."]);
            }

            return $c;
        }
        $name = trim((string) ($data['new_name'] ?? ''));
        if ($name !== '') {
            $parts = preg_split('/\s+/', $name, 2);

            return $this->customers->create(
                ['kind' => 'person', 'first_name' => $parts[0], 'last_name' => $parts[1] ?? null, 'display_name' => $name,
                 'phone' => $data['new_phone'] ?? null, 'email' => $data['new_email'] ?? null, 'kra_pin' => $data['new_kra_pin'] ?? null],
                ['type' => 'retail', 'source' => 'walk_in', 'branch_id' => Warehouse::find($data['warehouse_id'])?->branch_id],
                $by, null, (bool) ($data['confirm_new'] ?? false));
        }

        return $this->walkInAccount($by);
    }

    /** Shared cash account for buyers who give no details (created on first use). */
    public function walkInAccount(User $by): Customer
    {
        return Customer::where('source', 'walk_in_cash')->where('status', '!=', 'blocked')->oldest()->first()
            ?? $this->customers->create(['kind' => 'organization', 'display_name' => config('sales.counter.walk_in_name', 'Walk-in customer')],
                ['type' => 'retail', 'source' => 'walk_in_cash', 'notes' => 'Shared cash account for counter sales without customer details.'], $by, null, true);
    }

    /** @return array{0: array<int, array>, 1: float, 2: bool} rows, discount KES vs list, any below floor */
    private function price(array $lines, Customer $customer, Warehouse $warehouse): array
    {
        $lines = array_values(array_filter($lines, fn ($l) => filled($l['product_id'] ?? null)));
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => 'Add at least one item.']);
        }
        $products = Product::with('taxClass')->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $rows = [];
        $errors = [];
        $discount = 0.0;
        $belowFloor = false;
        foreach ($lines as $i => $l) {
            $p = $products->get($l['product_id']);
            $qty = round((float) ($l['quantity'] ?? 0), 4);
            if (! $p || ! $p->isSellable()) {
                $errors["lines.{$i}.product_id"] = ($p ? "{$p->sku} is " . strtolower($p->statusLabel()) : 'Unknown product') . '.';
                continue;
            }
            if ($qty <= 0) {
                $errors["lines.{$i}.quantity"] = 'Enter a quantity.';
                continue;
            }
            $price = $this->pricing->resolve($p, $customer, $warehouse->branch_id, $qty);
            $unit = filled($l['unit_price'] ?? null) ? round((float) $l['unit_price'], 4) : $price['reference_price'];
            if ($unit === null) {
                $errors["lines.{$i}.unit_price"] = "No list price for {$p->sku} — enter a price.";
                continue;
            }
            $disc = min(100, max(0, round((float) ($l['discount_percent'] ?? 0), 2)));
            $net = round($unit * (1 - $disc / 100), 4);
            $ref = $price['reference_price'] ?? $unit;
            $below = $price['floor'] !== null && $net + 0.00005 < (float) $price['floor'];
            $discount += max(0, ($ref - $net) * $qty);
            $belowFloor = $belowFloor || $below;
            $rows[] = ['product_id' => $p->id, 'description' => filled($l['description'] ?? null) ? mb_substr($l['description'], 0, 255) : null, 'quantity' => $qty,
                'reference_price' => $ref, 'price_source' => $price['reference_price'] !== null ? $price['source'] : 'manual', 'unit_price' => $unit, 'discount_percent' => $disc,
                'net_price' => $net, 'below_floor' => $below, 'tax_class_id' => $p->tax_class_id, 'tax_rate' => (float) ($p->taxClass?->rate ?? 0),
                'line_total' => round($net * $qty, 2), 'available' => $this->stock->availableQty($p, $warehouse->id)];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [$rows, round($discount, 2), $belowFloor];
    }
}
