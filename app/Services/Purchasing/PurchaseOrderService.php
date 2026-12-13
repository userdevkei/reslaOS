<?php

namespace App\Services\Purchasing;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Supplier;
use App\Models\TaxClass;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Catalogue\SupersessionService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Flow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * LPO lifecycle: draft → submitted → approved → (partially_)received → closed, or cancelled.
 * Approval is maker-checker and within the approver's purchase_orders.approve value ceiling (KES, incl. VAT).
 * Stock is untouched here: goods enter stock only when a GRN is posted.
 */
class PurchaseOrderService
{
    public function __construct(private AccessService $access, private SupersessionService $chain) {}

    /** Can this user approve this LPO right now (status, permission, maker-checker)? Used by the screens. */
    public function canApprove(PurchaseOrder $po, User $by): bool
    {
        if (! $this->access->allows($by, 'purchase_orders.approve')) {
            return false;
        }
        if ($by->is_platform_admin) {
            return in_array($po->status, ['draft', 'submitted'], true);
        }

        return $po->status === 'submitted' && ! in_array($by->id, array_filter([$po->created_by, $po->submitted_by]), true);
    }

    public function create(array $header, User $by): PurchaseOrder
    {
        $supplier = Supplier::findOrFail($header['supplier_id']);

        return DB::transaction(fn () => PurchaseOrder::create($this->headerData($header, $supplier) + [
            'number'     => DocumentNumber::next('LPO'),
            'status'     => 'draft',
            'created_by' => $by->id,
        ]));
    }

    /** Save header + lines of a draft. $lines: [{product_id, description?, quantity, unit_price, discount_percent?, tax_class_id?}] */
    public function update(PurchaseOrder $po, array $header, array $lines, User $by): PurchaseOrder
    {
        $this->assertStatus($po, ['draft'], 'edited');
        $supplier = Supplier::findOrFail($header['supplier_id']);

        $products = Product::with('taxClass')->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $taxes    = TaxClass::all()->keyBy('id');
        $errors   = [];

        foreach (array_values($lines) as $i => $line) {
            $p = $products->get($line['product_id']);
            if (! $p) {
                $errors["lines.{$i}.product_id"] = 'Choose a product.';
                continue;
            }
            if ($p->product_type === 'service') {
                $errors["lines.{$i}.product_id"] = "{$p->sku} is a service, not a stock item.";
            } elseif (in_array($p->status, ['discontinued', 'superseded', 'inactive'], true)) {
                $s = $this->chain->suggestion($p);
                $errors["lines.{$i}.product_id"] = "{$p->sku} is " . strtolower($p->statusLabel()) . '.' . ($s['sell'] && ! $s['sell']->is($p) ? " Order {$s['sell']->sku} instead." : '');
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($po, $header, $supplier, $lines, $products, $taxes) {
            $po->fill($this->headerData($header, $supplier))->save();
            $po->lines()->get()->each->delete();

            foreach (array_values($lines) as $i => $line) {
                $product = $products->get($line['product_id']);
                $tax     = $taxes->get($line['tax_class_id'] ?? null) ?? $product->taxClass;
                $qty     = round((float) $line['quantity'], 4);
                $price   = round((float) $line['unit_price'], 4);
                $disc    = round((float) ($line['discount_percent'] ?? 0), 2);

                PurchaseOrderLine::create([
                    'purchase_order_id' => $po->id,
                    'line_no'           => $i + 1,
                    'product_id'        => $product->id,
                    'description'       => filled($line['description'] ?? null) ? mb_substr($line['description'], 0, 255) : null,
                    'quantity'          => $qty,
                    'unit_price'        => $price,
                    'discount_percent'  => $disc,
                    'tax_class_id'      => $tax->id,
                    'tax_rate'          => $tax->rate,
                    'line_total'        => round($qty * $price * (1 - $disc / 100), 2),
                ]);
            }

            return $this->recalculate($po);
        });
    }

    public function recalculate(PurchaseOrder $po): PurchaseOrder
    {
        $lines    = $po->lines()->get();
        $subtotal = round((float) $lines->sum('line_total'), 2);
        $tax      = round((float) $lines->sum(fn ($l) => (float) $l->line_total * (float) $l->tax_rate / 100), 2);
        $total    = round($subtotal + $tax, 2);

        $po->forceFill([
            'subtotal'   => $subtotal,
            'tax_total'  => $tax,
            'total'      => $total,
            'total_base' => round($total * (float) $po->exchange_rate, 2),
        ])->save();

        return $po;
    }

    /** Submit for approval. A super admin's LPO needs no second approval: it is approved in the same step. */
    public function submit(PurchaseOrder $po, User $by, bool $autoApprove = true): void
    {
        $this->assertStatus($po, ['draft'], 'submitted');
        if (! $po->lines()->exists()) {
            throw ValidationException::withMessages(['po' => 'Add at least one line before submitting.']);
        }
        $this->assertSupplierUsable($po);

        $po->forceFill(['status' => 'submitted', 'submitted_by' => $by->id, 'submitted_at' => now(), 'approval_note' => null])->save();
        Flow::event('purchase_order.submitted', $po, ['total_base' => (float) $po->total_base]);

        if (! ($autoApprove && $by->is_platform_admin)) {
            Flow::task([
                'type' => 'approval', 'title' => "Approve {$po->number} — {$po->supplier->name}",
                'body' => "{$po->currency} " . number_format((float) $po->total, 2) . ($po->currency !== 'KES' ? ' (KES ' . number_format((float) $po->total_base, 2) . ')' : '') . " · raised by {$by->name}",
                'subject' => $po, 'url' => route('purchase-orders.show', $po), 'assignee_permission' => 'purchase_orders.approve',
                'branch_id' => $po->warehouse?->branch_id, 'amount' => (float) $po->total_base, 'priority' => 'normal',
            ], $by);
        }

        if ($autoApprove && $by->is_platform_admin) {
            $this->approve($po, $by, 'Raised by a super admin — no second approval required.');
        }
    }

    /**
     * Approve a submitted LPO. A super admin is exempt from maker-checker and may approve straight from draft
     * (the LPO is submitted and approved in one step, both recorded).
     */
    public function approve(PurchaseOrder $po, User $by, ?string $note = null): void
    {
        if ($by->is_platform_admin && $po->status === 'draft') {
            $this->submit($po, $by, false);
            $po->refresh();
        }
        $this->assertStatus($po, ['submitted'], 'approved');
        $this->assertSupplierUsable($po);

        if (! $by->is_platform_admin && in_array($by->id, [$po->created_by, $po->submitted_by], true)) {
            throw ValidationException::withMessages(['po' => 'Maker-checker: the person who raised or submitted this LPO cannot approve it.']);
        }
        if (! $this->access->allows($by, 'purchase_orders.approve', (float) $po->total_base)) {
            $limit = $this->access->grants($by)['purchase_orders.approve']['limit'] ?? 0;
            throw ValidationException::withMessages(['po' => 'This LPO (KES ' . number_format((float) $po->total_base, 2) . ') is above your approval limit of KES ' . number_format((float) $limit, 2) . '.']);
        }

        $po->forceFill(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now(), 'approval_note' => $note])->save();
        Flow::done($po, 'approval', 'done', $by, 'Approved');
        Flow::event('purchase_order.approved', $po, ['total_base' => (float) $po->total_base]);
        Flow::notify($po->created_by, "{$po->number} approved", "Approved by {$by->name}.", route('purchase-orders.show', $po), 'success');
    }

    /** Send a submitted LPO back to draft with a reason. */
    public function reject(PurchaseOrder $po, User $by, string $note): void
    {
        $this->assertStatus($po, ['submitted'], 'returned');
        if (! $by->is_platform_admin && in_array($by->id, [$po->created_by, $po->submitted_by], true)) {
            throw ValidationException::withMessages(['po' => 'Maker-checker: ask another approver to return it, or cancel it.']);
        }

        $po->forceFill(['status' => 'draft', 'approval_note' => 'Returned by ' . $by->name . ': ' . $note, 'submitted_by' => null, 'submitted_at' => null])->save();
        Flow::done($po, 'approval', 'done', $by, 'Returned: ' . $note);
        Flow::event('purchase_order.returned', $po, ['note' => $note]);
        Flow::notify($po->created_by, "{$po->number} returned to draft", $note, route('purchase-orders.show', $po), 'warning');
    }

    public function cancel(PurchaseOrder $po, User $by, string $reason): void
    {
        $this->assertStatus($po, ['draft', 'submitted', 'approved'], 'cancelled');
        if ($po->lines()->where('quantity_received', '>', 0)->exists()) {
            throw ValidationException::withMessages(['po' => 'Goods have been received on this LPO; close it instead.']);
        }
        if ($po->receipts()->whereNotIn('status', ['cancelled', 'posted'])->exists()) {
            throw ValidationException::withMessages(['po' => 'A goods-received note is in progress for this LPO. Cancel it first.']);
        }

        $po->forceFill(['status' => 'cancelled', 'cancelled_by' => $by->id, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
        Flow::done($po, null, 'cancelled', $by, 'LPO cancelled: ' . $reason);
        Flow::event('purchase_order.cancelled', $po, ['reason' => $reason]);
    }

    /** Short-close a partly received LPO (the rest will not be delivered). */
    public function close(PurchaseOrder $po, User $by, string $reason): void
    {
        $this->assertStatus($po, ['partially_received', 'approved'], 'closed');
        if ($po->receipts()->where('status', 'draft')->exists()) {
            throw ValidationException::withMessages(['po' => 'A draft goods-received note exists for this LPO. Post or cancel it first.']);
        }

        $po->forceFill(['status' => 'closed', 'cancelled_by' => $by->id, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
        Flow::done($po, null, 'cancelled', $by, 'LPO closed: ' . $reason);
        Flow::event('purchase_order.closed', $po, ['reason' => $reason]);
    }

    /** Called after a GRN against this LPO is posted. */
    public function refreshReceiptStatus(PurchaseOrder $po): void
    {
        $lines = $po->lines()->get();
        $any   = $lines->contains(fn ($l) => (float) $l->quantity_received > 0);
        $all   = $lines->every(fn ($l) => $l->outstanding() <= 0);

        $before = $po->status;
        $po->forceFill(['status' => $all ? 'received' : ($any ? 'partially_received' : $po->status)])->save();
        if ($po->status !== $before) {
            Flow::event('purchase_order.' . $po->status, $po);
        }
    }

    private function headerData(array $header, Supplier $supplier): array
    {
        $currency = strtoupper($header['currency'] ?? $supplier->currency ?? 'KES');

        return [
            'supplier_id'        => $supplier->id,
            'warehouse_id'       => $header['warehouse_id'],
            'order_date'         => $header['order_date'] ?? now()->toDateString(),
            'expected_date'      => $header['expected_date'] ?? null,
            'currency'           => $currency,
            'exchange_rate'      => $currency === 'KES' ? 1 : round((float) ($header['exchange_rate'] ?? 1), 6),
            'supplier_reference' => $header['supplier_reference'] ?? null,
            'notes'              => $header['notes'] ?? null,
            'terms'              => $header['terms'] ?? null,
        ];
    }

    private function assertStatus(PurchaseOrder $po, array $allowed, string $action): void
    {
        if (! in_array($po->status, $allowed, true)) {
            throw ValidationException::withMessages(['po' => "{$po->number} is " . strtolower(PurchaseOrder::STATUSES[$po->status][0] ?? $po->status) . " and cannot be {$action}."]);
        }
    }

    /** M006: LPOs only go to approved, active suppliers (not draft, pending, suspended or blocked). */
    private function assertSupplierUsable(PurchaseOrder $po): void
    {
        $supplier = $po->supplier;
        if (! $supplier->canTransact()) {
            throw ValidationException::withMessages(['po' => "Supplier {$supplier->name} is " . strtolower($supplier->statusLabel()) . ' — only approved, active suppliers can be put on an LPO.']);
        }
    }
}
