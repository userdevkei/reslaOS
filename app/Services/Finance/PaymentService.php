<?php

namespace App\Services\Finance;

use App\Models\Allocation;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MpesaTransaction;
use App\Models\Payment;
use App\Models\User;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Flow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M010 receipts and allocations.
 *  - A receipt records money in (cash, M-Pesa, card, cheque, bank). It is allocated to invoices — chosen, or oldest first.
 *  - What is not allocated stays "on account" and can be allocated later.
 *  - Receipts are reversed (bounced cheque, wrong customer), never edited; reversal undoes their allocations.
 *  - M-Pesa: a receipt can be linked to the C2B/STK transaction (one transaction → one receipt). Paybill payments whose
 *    account reference is an invoice number or a customer code are receipted automatically (payments:match-mpesa).
 */
class PaymentService
{
    public function __construct(private InvoiceService $invoices) {}

    /** @param array<string, float>|null $allocate invoice id => amount; null = oldest open invoices first */
    public function receive(Customer $customer, array $data, ?array $allocate, ?User $by): Payment
    {
        $method = $data['method'];
        $amount = round((float) $data['amount'], 2);
        $ref = filled($data['reference'] ?? null) ? strtoupper(trim($data['reference'])) : null;
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter the amount received.']);
        }
        if (in_array($method, config('finance.payments.reference_required', []), true) && ! $ref) {
            throw ValidationException::withMessages(['reference' => 'Enter the ' . (config("finance.payments.methods.{$method}") ?? $method) . ' reference.']);
        }
        if ($ref && Payment::where('method', $method)->where('reference', $ref)->where('status', 'posted')->exists()) {
            throw ValidationException::withMessages(['reference' => "Reference {$ref} is already receipted."]);
        }
        $mpesa = null;
        if ($method === 'mpesa' && $ref) {
            $mpesa = ! empty($data['mpesa_transaction_id']) ? MpesaTransaction::find($data['mpesa_transaction_id']) : MpesaTransaction::where('mpesa_receipt', $ref)->where('status', 'completed')->first();
            if ($mpesa && Payment::where('mpesa_transaction_id', $mpesa->id)->exists()) {
                throw ValidationException::withMessages(['reference' => "M-Pesa {$ref} is already receipted."]);
            }
            if ($mpesa && abs((float) ($mpesa->paid_amount ?? $mpesa->amount) - $amount) > 0.5) {
                throw ValidationException::withMessages(['amount' => 'M-Pesa ' . $ref . ' was for KES ' . number_format((float) ($mpesa->paid_amount ?? $mpesa->amount), 2) . '.']);
            }
        }

        return DB::transaction(function () use ($customer, $data, $allocate, $by, $method, $amount, $ref, $mpesa) {
            $p = Payment::create([
                'number' => DocumentNumber::next('RCT'), 'customer_id' => $customer->id, 'branch_id' => $data['branch_id'] ?? $customer->branch_id, 'method' => $method,
                'amount' => $amount, 'allocated' => 0, 'unallocated' => $amount, 'received_on' => $data['received_on'] ?? today(), 'reference' => $ref,
                'mpesa_transaction_id' => $mpesa?->id, 'sales_order_id' => $data['sales_order_id'] ?? null, 'status' => 'posted', 'notes' => $data['notes'] ?? null,
                'received_by' => $by?->id,
            ]);
            if ($allocate !== null) {
                $this->allocate($p, $allocate, $by);
            } elseif (config('finance.payments.auto_allocate', true) && empty($data['sales_order_id'])) {
                $this->autoAllocate($p, $by);
            }
            Flow::event('payment.received', $p, ['amount' => $amount, 'method' => $method, 'customer_id' => $customer->id]);
            if (empty($data['silent'])) {
                \App\Jobs\SendCustomerDocument::trigger('receipt', $p->id);
            }

            return $p->refresh();
        });
    }

    /** @param array<string, float> $amounts invoice id => amount */
    public function allocate(Payment $p, array $amounts, ?User $by): void
    {
        DB::transaction(function () use ($p, $amounts, $by) {
            $p = Payment::lockForUpdate()->findOrFail($p->id);
            if ($p->status !== 'posted') {
                throw ValidationException::withMessages(['payment' => 'This receipt is reversed.']);
            }
            $left = (float) $p->unallocated;
            foreach ($amounts as $invoiceId => $amt) {
                $amt = round((float) $amt, 2);
                if ($amt <= 0) {
                    continue;
                }
                $inv = Invoice::lockForUpdate()->findOrFail($invoiceId);
                if ($inv->customer_id !== $p->customer_id || $inv->isCredit() || ! in_array($inv->status, ['issued', 'partially_paid'], true)) {
                    throw ValidationException::withMessages(['allocations' => "{$inv->number} cannot take this receipt."]);
                }
                if ($amt > (float) $inv->balance + 0.004) {
                    throw ValidationException::withMessages(['allocations' => "{$inv->number}: balance is KES " . number_format((float) $inv->balance, 2) . '.']);
                }
                if ($amt > $left + 0.004) {
                    throw ValidationException::withMessages(['allocations' => 'Allocations exceed the receipt by KES ' . number_format($amt - $left, 2) . '.']);
                }
                Allocation::create(['invoice_id' => $inv->id, 'payment_id' => $p->id, 'amount' => $amt, 'created_by' => $by?->id]);
                $left = round($left - $amt, 2);
                $this->invoices->refreshBalance($inv);
            }
            $this->refresh($p);
        });
    }

    public function autoAllocate(Payment $p, ?User $by): void
    {
        $left = (float) $p->fresh()->unallocated;
        $plan = [];
        foreach (Invoice::open()->where('customer_id', $p->customer_id)->orderBy('due_date')->orderBy('invoice_date')->get() as $inv) {
            if ($left <= 0.004) {
                break;
            }
            $take = min($left, (float) $inv->balance);
            $plan[$inv->id] = $take;
            $left = round($left - $take, 2);
        }
        $plan && $this->allocate($p, $plan, $by);
    }

    public function applyCredit(Invoice $cn, Invoice $inv, float $amount, User $by): void
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return;
        }
        if ($inv->customer_id !== $cn->customer_id || ! $cn->isCredit() || $amount > (float) $cn->balance + 0.004 || $amount > (float) $inv->balance + 0.004) {
            throw ValidationException::withMessages(['amount' => 'That credit cannot be applied to this invoice.']);
        }
        Allocation::create(['invoice_id' => $inv->id, 'credit_note_id' => $cn->id, 'amount' => $amount, 'created_by' => $by->id]);
        $this->invoices->refreshBalance($inv);
        $this->invoices->refreshBalance($cn);
    }

    public function unallocate(Allocation $a, User $by): void
    {
        DB::transaction(function () use ($a, $by) {
            $a->forceFill(['status' => 'reversed', 'reversed_by' => $by->id, 'reversed_at' => now()])->save();
            $this->invoices->refreshBalance($a->invoice);
            $a->payment && $this->refresh($a->payment);
            $a->creditNote && $this->invoices->refreshBalance($a->creditNote);
            audit('allocation.reversed', 'Unallocated KES ' . number_format((float) $a->amount, 2) . " from {$a->invoice->number} ({$a->sourceLabel()})", $a->invoice);
        });
    }

    public function reverse(Payment $p, string $reason, User $by): void
    {
        if ($p->status === 'reversed') {
            return;
        }
        if ($p->received_by === $by->id && ! $by->is_platform_admin) {
            throw ValidationException::withMessages(['reason' => 'Maker-checker: someone other than the cashier who took it must reverse a receipt.']);
        }
        DB::transaction(function () use ($p, $reason, $by) {
            foreach ($p->allocations()->get() as $a) {
                $a->forceFill(['status' => 'reversed', 'reversed_by' => $by->id, 'reversed_at' => now()])->save();
                $this->invoices->refreshBalance($a->invoice);
            }
            $p->forceFill(['status' => 'reversed', 'allocated' => 0, 'unallocated' => 0, 'reversed_by' => $by->id, 'reversed_at' => now(), 'reversal_reason' => $reason])->save();
            if ($p->bank_line_id) {   // a reversed receipt cannot explain a statement line any more
                \App\Models\BankLine::whereKey($p->bank_line_id)->where('status', 'matched')->update(['status' => 'unmatched', 'match_method' => null, 'matched_by' => null, 'matched_at' => null]);
                \App\Models\Payment::where('bank_line_id', $p->bank_line_id)->update(['bank_line_id' => null]);
            }
            audit('payment.reversed', "Receipt {$p->number} (KES " . number_format((float) $p->amount, 2) . ") reversed: {$reason}", $p);
            Flow::event('payment.reversed', $p, ['amount' => (float) $p->amount]);
        });
    }

    public function refresh(Payment $p): void
    {
        $used = (float) Allocation::where('payment_id', $p->id)->where('status', 'active')->sum('amount');
        $p->forceFill(['allocated' => round($used, 2), 'unallocated' => max(0, round((float) $p->amount - $used, 2))])->save();
    }

    /* ---------------- M-Pesa ---------------- */

    /** Unreceipted completed M-Pesa transactions. */
    public function unmatchedMpesa()
    {
        return MpesaTransaction::where('status', 'completed')->whereNotNull('mpesa_receipt')
            ->where('created_at', '>=', now()->subDays((int) config('finance.payments.mpesa_match_window_days', 60)))
            ->whereNotIn('id', Payment::whereNotNull('mpesa_transaction_id')->select('mpesa_transaction_id'))->latest('transaction_time');
    }

    /** Auto-receipt paybill payments whose account reference names an invoice or a customer. */
    public function matchMpesa(): int
    {
        $n = 0;
        foreach ($this->unmatchedMpesa()->limit(500)->get() as $tx) {
            $ref = strtoupper(trim((string) $tx->account_reference));
            $inv = $ref !== '' ? Invoice::open()->where('number', $ref)->first() : null;
            $customer = $inv?->customer ?? ($ref !== '' ? Customer::where('code', $ref)->first() : null);
            if (! $customer) {
                continue;   // left for a person to match
            }
            try {
                $this->receive($customer, ['method' => 'mpesa', 'amount' => (float) ($tx->paid_amount ?? $tx->amount), 'reference' => $tx->mpesa_receipt,
                    'mpesa_transaction_id' => $tx->id, 'received_on' => ($tx->transaction_time ?? $tx->created_at)->toDateString(),
                    'notes' => 'Auto-matched from M-Pesa account reference ' . $ref], $inv ? [$inv->id => min((float) $inv->balance, (float) ($tx->paid_amount ?? $tx->amount))] : null, null);
                $n++;
            } catch (ValidationException) {
                continue;
            }
        }

        return $n;
    }
}
