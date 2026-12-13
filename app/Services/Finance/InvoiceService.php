<?php

namespace App\Services\Finance;

use App\Jobs\TransmitInvoiceToEtims;
use App\Models\Allocation;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Models\SalesDelivery;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use App\Models\TaxClass;
use App\Models\User;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Flow;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M009 tax invoices and credit notes.
 *  - Invoices follow the goods: each delivery note invoices exactly what left the store, at the order's prices.
 *  - Issued invoices go to KRA eTIMS (queued, retried); a transmitted invoice is never edited or cancelled — it is credited.
 *  - Credit notes need approval (amount = credit total), settle the original invoice first, and any remainder is customer credit.
 */
class InvoiceService
{
    public function __construct(private WorkflowEngine $workflow) {}

    /** Hook from SalesOrderService::deliver (inside its transaction). */
    public function fromDelivery(SalesDelivery $delivery, User $by): ?Invoice
    {
        if (! config('finance.invoicing.auto_on_delivery', true) || Invoice::where('sales_delivery_id', $delivery->id)->exists()) {
            return null;
        }
        $delivery->loadMissing(['lines.orderLine.product.baseUnit']);
        $order = SalesOrder::with('customer')->findOrFail($delivery->sales_order_id);
        $qty = $delivery->lines->mapWithKeys(fn ($l) => [$l->sales_order_line_id => (float) $l->quantity])->all();

        return $this->invoiceOrderLines($order, $qty, $by, $delivery);
    }

    /** Delivered-but-not-invoiced quantities of an order (orders delivered before invoicing was switched on). */
    public function fromOrder(SalesOrder $order, User $by): Invoice
    {
        $qty = $order->lines()->get()->mapWithKeys(fn ($l) => [$l->id => round((float) $l->quantity_delivered - (float) $l->quantity_invoiced, 4)])
            ->filter(fn ($q) => $q > 0.00005)->all();
        if (! $qty) {
            throw ValidationException::withMessages(['order' => 'Everything delivered on this order is already invoiced.']);
        }

        return $this->invoiceOrderLines($order->load('customer'), $qty, $by);
    }

    /** @param array<string, float> $qty order line id => quantity to invoice */
    private function invoiceOrderLines(SalesOrder $order, array $qty, User $by, ?SalesDelivery $delivery = null): Invoice
    {
        $c = $order->customer;
        $terms = $order->payment_mode === 'credit' ? (int) $order->credit_days : (int) config('finance.invoicing.default_terms_days', 0);
        $inv = Invoice::create([
            'number' => DocumentNumber::next('INV'), 'type' => 'invoice', 'customer_id' => $c->id, 'sales_order_id' => $order->id, 'sales_delivery_id' => $delivery?->id,
            'branch_id' => $order->branch_id, 'invoice_date' => $delivery?->delivery_date ?? today(), 'due_date' => ($delivery?->delivery_date ?? today())->copy()->addDays($terms),
            'currency' => $order->currency ?: 'KES', 'status' => 'draft', 'customer_name' => $c->name, 'customer_pin' => $c->kra_pin,
            'customer_reference' => $order->customer_reference, 'created_by' => $by->id,
        ]);
        $lines = SalesOrderLine::with(['product.baseUnit', 'product'])->whereIn('id', array_keys($qty))->orderBy('line_no')->get();
        $taxes = TaxClass::whereIn('id', $lines->pluck('tax_class_id'))->get()->keyBy('id');
        $no = 0;
        foreach ($lines as $l) {
            $q = round($qty[$l->id], 4);
            if ($q <= 0) {
                continue;
            }
            $net = round((float) $l->net_price * $q, 2);
            InvoiceLine::create(['invoice_id' => $inv->id, 'line_no' => ++$no, 'sales_order_line_id' => $l->id, 'product_id' => $l->product_id,
                'description' => mb_substr(trim(($l->product?->sku ? $l->product->sku . ' — ' : '') . ($l->product?->name ?? '') . ($l->description ? ' (' . $l->description . ')' : '')), 0, 255),
                'quantity' => $q, 'unit' => $l->product?->baseUnit?->code, 'unit_price' => $l->net_price, 'tax_class_id' => $l->tax_class_id, 'tax_rate' => $l->tax_rate,
                'etims_tax_code' => $this->taxCode($taxes[$l->tax_class_id] ?? null, (float) $l->tax_rate), 'line_total' => $net,
                'tax_amount' => round($net * (float) $l->tax_rate / 100, 2)]);
            $l->forceFill(['quantity_invoiced' => round((float) $l->quantity_invoiced + $q, 4)])->save();
        }
        $this->totals($inv);
        $this->issue($inv, $by);

        // Money already taken for this order at the counter settles its invoices first.
        foreach (Payment::where('sales_order_id', $order->id)->where('status', 'posted')->where('unallocated', '>', 0)->orderBy('created_at')->get() as $p) {
            app(PaymentService::class)->allocate($p, [$inv->id => min((float) $p->unallocated, (float) $inv->fresh()->balance)], $by);
        }

        return $inv->refresh();
    }

    public function issue(Invoice $inv, User $by): void
    {
        $inv->forceFill(['status' => 'issued', 'issued_at' => now(), 'issued_by' => $by->id, 'allocated' => 0, 'balance' => $inv->total,
            'etims_status' => 'pending'])->save();
        TransmitInvoiceToEtims::dispatch($inv->id)->afterCommit();
        if (! $inv->sales_delivery_id) {
            \App\Jobs\SendCustomerDocument::trigger('invoice', $inv->id);   // delivery invoices ride on the delivery / completion email
        }
        Flow::event($inv->isCredit() ? 'credit_note.issued' : 'invoice.issued', $inv, ['total' => (float) $inv->total, 'customer_id' => $inv->customer_id]);
    }

    public function totals(Invoice $inv): void
    {
        $lines = $inv->lines()->get();
        $sub = round((float) $lines->sum('line_total'), 2);
        $tax = round((float) $lines->sum('tax_amount'), 2);
        $inv->forceFill(['subtotal' => $sub, 'tax_total' => $tax, 'total' => round($sub + $tax, 2), 'balance' => round($sub + $tax, 2)])->save();
    }

    public function taxCode(?TaxClass $t, float $rate): string
    {
        if ($t?->etims_code) {
            return $t->etims_code;
        }
        $codes = config('finance.etims.tax_codes');

        return match (true) {
            $t?->treatment === 'exempt' => $codes['exempt'], $t?->treatment === 'non_vat' => $codes['non_vat'],
            $rate <= 0 => $codes['zero_rated'], $rate < 16 => $codes['reduced'], default => $codes['standard'],
        };
    }

    /** Recompute allocated / balance / status from active allocations. */
    public function refreshBalance(Invoice $inv): void
    {
        $inv->refresh();
        if ($inv->status === 'cancelled' || in_array($inv->status, ['draft', 'pending'], true)) {
            return;
        }
        $used = (float) ($inv->isCredit()
            ? Allocation::where('credit_note_id', $inv->id)->where('status', 'active')->sum('amount')
            : Allocation::where('invoice_id', $inv->id)->where('status', 'active')->sum('amount'));
        $balance = round((float) $inv->total - $used, 2);
        $status = $inv->isCredit() ? ($balance <= 0.004 ? 'paid' : 'issued') : ($balance <= 0.004 ? 'paid' : ($used > 0.004 ? 'partially_paid' : 'issued'));
        $inv->forceFill(['allocated' => round($used, 2), 'balance' => max(0, $balance), 'status' => $status])->save();
    }

    /* ---------------- cancellation ---------------- */

    public function cancel(Invoice $inv, string $reason, User $by): void
    {
        if ($inv->etims_status === 'transmitted') {
            throw ValidationException::withMessages(['reason' => 'Already signed by KRA eTIMS — raise a credit note instead.']);
        }
        if (Allocation::where(fn ($q) => $q->where('invoice_id', $inv->id)->orWhere('credit_note_id', $inv->id))->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['reason' => 'Money is allocated to it. Unallocate the receipts first.']);
        }
        if ($inv->issued_at && $inv->issued_at->lt(now()->subHours((int) config('finance.invoicing.cancel_window_hours', 24))) && ! $by->is_platform_admin) {
            throw ValidationException::withMessages(['reason' => 'Older than ' . config('finance.invoicing.cancel_window_hours') . ' hours — raise a credit note instead.']);
        }
        DB::transaction(function () use ($inv, $reason, $by) {
            foreach ($inv->lines()->whereNotNull('sales_order_line_id')->get() as $l) {
                if (! $inv->isCredit()) {
                    SalesOrderLine::whereKey($l->sales_order_line_id)->decrement('quantity_invoiced', (float) $l->quantity);
                }
            }
            $inv->forceFill(['status' => 'cancelled', 'balance' => 0, 'reason' => $reason, 'etims_status' => 'none'])->save();
            Flow::done($inv, 'etims_manual', 'cancelled', $by, 'Invoice cancelled');
            audit('invoice.cancelled', "{$inv->label()} cancelled: {$reason}", $inv);
        });
    }

    /* ---------------- credit notes ---------------- */

    /** @param array<string, float> $qty invoice line id => quantity to credit */
    public function draftCreditNote(Invoice $orig, array $qty, string $reason, User $by, array $returns = [], string $returnState = 'available'): Invoice
    {
        if ($orig->isCredit() || ! $orig->isIssued()) {
            throw ValidationException::withMessages(['invoice' => 'Credit notes are raised against issued invoices.']);
        }
        $already = InvoiceLine::whereHas('invoice', fn ($q) => $q->where('original_invoice_id', $orig->id)->where('type', 'credit_note')->where('status', '!=', 'cancelled'))
            ->get()->groupBy(fn ($l) => $l->sales_order_line_id ?? $l->service_job_line_id ?? '')->map->sum('quantity');
        $lines = $orig->lines()->get()->keyBy('id');
        $rows = [];
        foreach ($qty as $id => $q) {
            $q = round((float) $q, 4);
            if ($q <= 0) {
                continue;
            }
            $l = $lines[$id] ?? throw ValidationException::withMessages(['qty' => 'Unknown line.']);
            $left = (float) $l->quantity - (float) ($already[$l->sales_order_line_id ?? $l->service_job_line_id ?? $l->id] ?? 0);
            if ($q > $left + 0.00005) {
                throw ValidationException::withMessages(["qty.{$id}" => "Line {$l->line_no}: at most {$left} can still be credited."]);
            }
            $back = round((float) ($returns[$id] ?? 0), 4);
            if ($back < 0 || $back > $q + 0.00005) {
                throw ValidationException::withMessages(["return.{$id}" => "Line {$l->line_no}: back to stock cannot be more than the quantity credited ({$q})."]);
            }
            $rows[] = [$l, $q, $back];
        }
        if (! $rows) {
            throw ValidationException::withMessages(['qty' => 'Enter a quantity to credit on at least one line.']);
        }

        return DB::transaction(function () use ($orig, $rows, $reason, $by, $returnState) {
            $cn = Invoice::create(['number' => DocumentNumber::next('CN'), 'type' => 'credit_note', 'customer_id' => $orig->customer_id, 'sales_order_id' => $orig->sales_order_id,
                'original_invoice_id' => $orig->id, 'service_job_id' => $orig->service_job_id, 'branch_id' => $orig->branch_id, 'invoice_date' => today(), 'currency' => $orig->currency, 'status' => 'draft',
                'customer_name' => $orig->customer_name, 'customer_pin' => $orig->customer_pin, 'customer_reference' => $orig->customer_reference, 'reason' => $reason, 'created_by' => $by->id,
                'return_state' => collect($rows)->sum(fn ($r) => $r[2]) > 0 ? $returnState : null]);
            foreach ($rows as $i => [$l, $q, $back]) {
                $net = round((float) $l->unit_price * $q, 2);
                InvoiceLine::create(['invoice_id' => $cn->id, 'line_no' => $i + 1, 'sales_order_line_id' => $l->sales_order_line_id, 'service_job_line_id' => $l->service_job_line_id, 'product_id' => $l->product_id,
                    'description' => $l->description, 'quantity' => $q, 'unit' => $l->unit, 'unit_price' => $l->unit_price, 'tax_class_id' => $l->tax_class_id,
                    'tax_rate' => $l->tax_rate, 'etims_tax_code' => $l->etims_tax_code, 'line_total' => $net, 'tax_amount' => round($net * (float) $l->tax_rate / 100, 2), 'return_quantity' => $back]);
            }
            $this->totals($cn);
            $this->workflow->apply($cn, 'credit_note', 'submit', $by, $reason);

            return $cn->refresh();
        });
    }

    /** Workflow hook (credit note approved). */
    public function onCreditApproved(Invoice $cn, User $by): void
    {
        $this->issue($cn, $by);
        $orig = $cn->original()->first();
        $orig && app(PaymentService::class)->applyCredit($cn->refresh(), $orig, min((float) $cn->balance, (float) $orig->balance), $by);
        // Goods that came back go into stock now (same warehouse/bin/batch they left from, at the cost they left at).
        try {
            app(CreditReturnService::class)->postPlanned($cn->refresh(), $by);
        } catch (\Throwable $e) {
            report($e);
            Flow::notify($cn->created_by, "{$cn->number}: goods not returned to stock", 'Open the credit note and use "Return goods to stock". ' . $e->getMessage(), route('invoices.show', $cn), 'warning');
        }
        Flow::notify($cn->created_by, "Credit note {$cn->number} approved", 'KES ' . number_format((float) $cn->total, 2), route('invoices.show', $cn), 'success');
    }

    public function creditApprovalAmount(Invoice $cn): float
    {
        return (float) $cn->total;
    }
}
