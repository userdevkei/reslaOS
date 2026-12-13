<?php

namespace App\Jobs;

use App\Mail\CustomerDocumentMail;
use App\Models\ConversationMessage;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\SalesDelivery;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Crm\ThreadService;
use App\Services\Workflow\Flow;
use App\Support\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Customer emails with the document PDF attached:
 *   quotation_sent · order_confirmed · delivery (delivered / collected; also "order complete" when it is the last one) · order_completed
 * Runs on the queue after the transaction commits. Each document is emailed once (emailed_at columns).
 * Every attempt is logged in the customer's conversation thread (M016); a missing address notifies the salesperson.
 */
class SendCustomerDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 12;
    public array $backoff = [60, 300];

    public function __construct(public string $kind, public string $id, public bool $waitForEtims = true) {}

    /**
     * Dispatch unless switched off in config/sales.php → customer_emails.
     * Not named queue(): Laravel's Bus Dispatcher treats a job method called queue() as a custom queueing hook
     * and calls it as queue($queueConnection, $job).
     */
    public static function trigger(string $kind, string $id): void
    {
        if (config("sales.customer_emails.{$kind}", true)) {
            static::dispatch($kind, $id)->afterCommit();
        }
    }

    public function handle(ThreadService $threads): void
    {
        [$customer, $owner, $subject, $greeting, $lines, $view, $data, $file, $title, $stamp] = match ($this->kind) {
            'quotation_sent'  => $this->quotation(),
            'order_confirmed' => $this->orderConfirmed(),
            'delivery'        => $this->delivery(),
            'order_completed' => $this->orderCompleted(),
            'invoice'         => $this->invoice(),
            'receipt'         => $this->receipt(),
            'statement'       => $this->statement(),
            default           => [null, null, null, null, null, null, null, null, null, null],
        };
        if (! $customer || ! $stamp) {
            return;   // unknown kind, record gone, or already emailed
        }

        if ($customer->source === 'walk_in_cash') {
            $stamp();   // shared walk-in account: nobody to email
            return;
        }
        $to = $customer->email ?: $customer->party?->email;
        if (! $to || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->log($threads, $customer, null, $subject, "Not emailed: {$customer->name} has no valid email address.", 'failed', $owner);
            if ($owner) {
                Flow::notify($owner->id, "Not emailed to {$customer->name}: no email address", $subject . ' — add an email to the customer record and use the PDF button to send it yourself.', route('customers.show', $customer), 'warning');
            }
            $stamp();   // do not retry endlessly; the salesperson has been told

            return;
        }

        // Tax invoices wait (up to ~10 minutes) for their KRA eTIMS signature so the emailed copy carries the CU number and QR.
        $invoices = $this->invoicesFor();
        if ($this->waitForEtims && $invoices->contains(fn ($i) => $i->etims_status === 'pending') && $this->attempts() < 10) {
            $this->release(60);

            return;
        }
        $files = $view ? [[$this->render($view, $data, $title), $file]] : [];
        foreach ($invoices as $inv) {
            $files[] = [$this->render('invoices.pdf', ['invoice' => $inv->load(['lines', 'customer.party', 'branch', 'original', 'order'])], $inv->label()), str_replace('/', '-', $inv->number) . '.pdf'];
        }

        $mail = Mail::to($to);
        if ($bcc = config('sales.customer_emails.bcc')) {
            $mail->bcc($bcc);
        }
        try {
            $mail->send(new CustomerDocumentMail($subject, $greeting, array_values(array_filter($lines, fn ($l) => $l !== '')), $files, $owner?->email, $owner?->name));
        } catch (Throwable $e) {
            $this->log($threads, $customer, $to, $subject, implode("\n", $lines) . "\n\n[Not sent: " . Str::limit($e->getMessage(), 200) . ']', 'failed', $owner);
            throw $e;   // let the queue retry
        }
        $stamp();
        \App\Models\Invoice::whereIn('id', $invoices->pluck('id'))->update(['emailed_at' => now()]);
        $this->log($threads, $customer, $to, $subject, implode("\n", $lines) . "\n\n[Attached: " . implode(', ', array_column($files, 1)) . ']', 'sent', $owner);
    }

    /* ---------------------------------------------------------------- documents */

    private function quotation(): array
    {
        $q = Quotation::with(['customer.party', 'vehicle.vehicleModel.make', 'branch', 'warehouse', 'lines.product.baseUnit', 'creator'])->find($this->id);
        if (! $q || $q->emailed_at) {
            return array_fill(0, 10, null);
        }
        $ref = $q->reference();

        return [$q->customer, $q->creator, "Quotation {$ref}", 'Dear ' . ($q->contact_name ?: $q->customer->name) . ',', [
            "Please find attached our quotation {$ref} for KES " . number_format((float) $q->total, 2) . ' (incl. VAT).',
            'It is valid until ' . $q->valid_until->format('d M Y') . '. Prices and availability are confirmed when you accept.',
            $q->customer_reference ? "Your reference: {$q->customer_reference}." : '',
            'To proceed, reply with the lines you accept — you may accept some lines and not others.',
        ], 'quotations.pdf', ['quote' => $q, 'final' => true], str_replace('/', '-', $ref) . '.pdf', "Quotation {$ref}",
            fn () => $q->forceFill(['emailed_at' => now()])->saveQuietly()];
    }

    private function orderConfirmed(): array
    {
        $o = SalesOrder::with(['customer.party', 'quotation', 'branch', 'warehouse.branch', 'lines.product.baseUnit', 'creator', 'confirmer'])->find($this->id);
        // A counter sale handed over on the spot gets only the completion email, not a confirmation first.
        if (! $o || $o->confirmation_emailed_at || ! in_array($o->status, ['confirmed', 'completed'], true) || ($o->source === 'counter' && $o->status === 'completed')) {
            return array_fill(0, 10, null);
        }
        $short = $o->lines->filter(fn ($l) => (float) $l->quantity_reserved + (float) $l->quantity_delivered + 0.00005 < (float) $l->quantity);

        return [$o->customer, $o->creator, "Order confirmed: {$o->number}", "Dear {$o->customer->name},", [
            "Thank you — your order {$o->number}" . ($o->customer_reference ? " (your ref. {$o->customer_reference})" : '') . ' is confirmed. Total KES ' . number_format((float) $o->total, 2) . ' (incl. VAT).',
            $short->isEmpty() ? 'All items are reserved for you and will be ready for ' . ($o->delivery_address ? 'delivery' : 'collection') . ' shortly.'
                : $short->count() . ' item(s) are on order from our supplier; we will deliver the rest as soon as they arrive and keep you informed.',
            $o->required_date ? 'Required by: ' . $o->required_date->format('d M Y') . '.' : '',
            'The order confirmation is attached.',
        ], 'orders.pdf', ['order' => $o], "{$o->number}.pdf", "Order {$o->number}",
            fn () => $o->forceFill(['confirmation_emailed_at' => now()])->saveQuietly()];
    }

    private function delivery(): array
    {
        $d = SalesDelivery::with(['lines.orderLine', 'lines.product.baseUnit', 'creator'])->find($this->id);
        if (! $d || $d->emailed_at) {
            return array_fill(0, 10, null);
        }
        $o = SalesOrder::with(['customer.party', 'warehouse.branch', 'creator'])->findOrFail($d->sales_order_id);
        $collected = $d->method === 'collection';
        $done = $o->status === 'completed';
        $verb = $collected ? 'collected' : 'delivered';
        $items = $d->lines->map(fn ($l) => '• ' . rtrim(rtrim(number_format((float) $l->quantity, 4), '0'), '.') . ' × ' . ($l->product?->name ?? 'item'))->take(25)->implode("\n");

        return [$o->customer, $o->creator, ($done ? "Order {$o->number} complete — " : '') . ($collected ? 'Goods collected' : 'Goods delivered') . " ({$d->number})", "Dear {$o->customer->name},", [
            "The following items on order {$o->number} were {$verb} on " . $d->delivery_date->format('d M Y') . ($d->received_by ? ", received by {$d->received_by}" : '') . ($d->vehicle_reg ? " (vehicle {$d->vehicle_reg})" : '') . ':',
            $items,
            $done ? 'This completes your order. Thank you for your business.' : 'The remaining items will follow; we will let you know when they are ready.',
            "Delivery note {$d->number} is attached. Please tell us within 48 hours if anything is missing or damaged.",
        ], 'orders.delivery-pdf', ['order' => $o, 'delivery' => $d], "{$d->number}.pdf", "Delivery note {$d->number}",
            function () use ($d, $o, $done) {
                $d->forceFill(['emailed_at' => now()])->saveQuietly();
                if ($done) {
                    $o->forceFill(['completion_emailed_at' => now()])->saveQuietly();   // this email already says "complete"
                }
            }];
    }

    private function orderCompleted(): array
    {
        $o = SalesOrder::with(['customer.party', 'quotation', 'branch', 'warehouse.branch', 'lines.product.baseUnit', 'creator', 'confirmer'])->find($this->id);
        if (! $o || $o->completion_emailed_at || $o->status !== 'completed') {
            return array_fill(0, 10, null);
        }

        $last = $o->deliveries()->latest('created_at')->first();
        $inPerson = $last?->method === 'collection';

        return [$o->customer, $o->creator, $inPerson ? "Thank you for your purchase — order {$o->number}" : "Order {$o->number} complete", "Dear {$o->customer->name},", [
            $inPerson
                ? "Thank you for your purchase. Your order {$o->number} was collected" . ($last->received_by ? " by {$last->received_by}" : '') . ' on ' . $last->delivery_date->format('d M Y') . ' and is now complete.'
                : "Your order {$o->number} has been fully supplied. Thank you for your business.",
            'Total KES ' . number_format((float) $o->total, 2) . ' (incl. VAT).' . ($o->customer_reference ? " Your reference: {$o->customer_reference}." : ''),
            'The order summary is attached. Please tell us within 48 hours if anything is not right.',
        ], 'orders.pdf', ['order' => $o], "{$o->number}.pdf", "Order {$o->number}",
            function () use ($o, $last) {
                $o->forceFill(['completion_emailed_at' => now()])->saveQuietly();
                $last?->forceFill(['emailed_at' => now()])->saveQuietly();
            }];
    }

    private function render(string $view, array $data, string $title): string
    {
        $mpdf = Pdf::make(['title' => $title]);
        $mpdf->WriteHTML(view($view, $data + ['pdf' => true])->render());

        return $mpdf->Output('', 'S');
    }

    /** Tax invoices to attach: the delivery's invoice; the order's invoices on completion. */
    private function invoicesFor(): \Illuminate\Support\Collection
    {
        return match ($this->kind) {
            'delivery'        => \App\Models\Invoice::where('sales_delivery_id', $this->id)->where('status', '!=', 'cancelled')->get(),
            'order_completed' => \App\Models\Invoice::where('sales_order_id', $this->id)->where('type', 'invoice')->where('status', '!=', 'cancelled')->whereNull('emailed_at')->get(),
            'invoice'         => \App\Models\Invoice::whereKey($this->id)->get(),
            default           => collect(),
        };
    }

    private function invoice(): array
    {
        $i = \App\Models\Invoice::with(['customer.party', 'creator', 'order'])->find($this->id);
        if (! $i || $i->emailed_at || in_array($i->status, ['draft', 'pending', 'cancelled'], true)) {
            return array_fill(0, 10, null);
        }
        $credit = $i->isCredit();

        return [$i->customer, $i->creator, ($credit ? 'Credit note ' : 'Tax invoice ') . $i->number, "Dear {$i->customer->name},", [
            $credit ? "Please find attached credit note {$i->number} for KES " . number_format((float) $i->total, 2) . ($i->reason ? " ({$i->reason})" : '') . '.'
                    : "Please find attached tax invoice {$i->number} for KES " . number_format((float) $i->total, 2) . '.',
            ! $credit && $i->due_date ? 'Due by ' . $i->due_date->format('d M Y') . '. Pay by M-Pesa using account number ' . $i->number . ' so the payment is matched automatically.' : '',
        ], null, [], null, $i->label(), fn () => $i->forceFill(['emailed_at' => now()])->saveQuietly()];
    }

    private function receipt(): array
    {
        $p = \App\Models\Payment::with(['customer.party', 'receiver', 'allocations.invoice'])->find($this->id);
        if (! $p || $p->emailed_at || $p->status !== 'posted') {
            return array_fill(0, 10, null);
        }

        return [$p->customer, $p->receiver, "Payment received — {$p->number}", "Dear {$p->customer->name},", [
            'Thank you. We received KES ' . number_format((float) $p->amount, 2) . ' by ' . $p->methodLabel() . ($p->reference ? " ({$p->reference})" : '') . ' on ' . $p->received_on->format('d M Y') . '.',
            $p->allocations->isNotEmpty() ? 'Applied to: ' . $p->allocations->map(fn ($a) => $a->invoice->number . ' KES ' . number_format((float) $a->amount, 2))->implode(', ') . '.' : '',
            (float) $p->unallocated > 0.004 ? 'KES ' . number_format((float) $p->unallocated, 2) . ' is held on your account as credit.' : '',
            'Your receipt is attached.',
        ], 'payments.pdf', ['payment' => $p], "{$p->number}.pdf", "Receipt {$p->number}", fn () => $p->forceFill(['emailed_at' => now()])->saveQuietly()];
    }

    /** id = "customerId|Y-m-d|Y-m-d" */
    private function statement(): array
    {
        [$cid, $from, $to] = array_pad(explode('|', $this->id), 3, null);
        $c = \App\Models\Customer::with(['party', 'accountManager'])->find($cid);
        if (! $c) {
            return array_fill(0, 10, null);
        }
        $st = app(\App\Services\Finance\CollectionsService::class)->statement($c, \Illuminate\Support\Carbon::parse($from), \Illuminate\Support\Carbon::parse($to));

        return [$c, $c->accountManager, 'Statement of account — ' . $st['to']->format('d M Y'), "Dear {$c->name},", [
            'Your statement for ' . $st['from']->format('d M Y') . ' – ' . $st['to']->format('d M Y') . ' is attached.',
            'Balance due: KES ' . number_format(max(0, $st['closing']), 2) . '.',
            $st['closing'] > 0 ? 'Pay by M-Pesa with your customer number ' . $c->code . ' (or the invoice number) as the account number.' : '',
        ], 'collections.statement-pdf', ['st' => $st], "statement-{$c->code}.pdf", 'Statement ' . $c->code, function () use ($c, $st) {
            \App\Models\CollectionNote::create(['customer_id' => $c->id, 'kind' => 'statement', 'note' => 'Statement emailed, balance KES ' . number_format($st['closing'], 2)]);
        }];
    }

    private function log(ThreadService $threads, Customer $customer, ?string $to, string $subject, string $body, string $status, ?User $owner): void
    {
        try {
            $conv = $threads->conversationFor($customer->party, $to ?? $customer->email, $customer->name);
            $at = now();
            ConversationMessage::create(['conversation_id' => $conv->id, 'channel' => 'email', 'direction' => 'out', 'handle' => $to, 'subject' => Str::limit($subject, 185),
                'body' => trim(preg_replace("/\n{3,}/", "\n\n", $body)), 'status' => $status, 'user_id' => $owner?->id, 'occurred_at' => $at->format('Y-m-d H:i:s.u')]);
            $conv->forceFill(['last_message_at' => $at, 'last_channel' => 'email', 'last_preview' => Str::limit($subject, 180)])->save();
        } catch (Throwable $e) {
            report($e);   // the thread log must never block the email
        }
    }
}
