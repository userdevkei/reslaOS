<?php

namespace App\Services\Finance;

use App\Integrations\IntegrationManager;
use App\Models\EtimsSubmission;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Finance\Etims\EtimsDriver;
use App\Services\Finance\Etims\ManualDriver;
use App\Services\Finance\Etims\SimulatorDriver;
use App\Services\Workflow\Flow;
use Illuminate\Validation\ValidationException;
use Throwable;

/** M009 KRA eTIMS: builds the payload, calls the configured driver, records every attempt. */
class EtimsService
{
    /**
     * Driver comes from Administration → Integrations → KRA eTIMS (credentials stored encrypted there).
     * Connector disabled → ETIMS_DRIVER from .env (manual | simulator), so nothing reaches KRA by accident.
     */
    public function driver(): EtimsDriver
    {
        $manager = app(IntegrationManager::class);
        $connector = $manager->get('etims');

        if ($connector->enabled && ($driver = $manager->instantiate($connector)) instanceof EtimsDriver) {
            return $driver;
        }

        return match (config('finance.etims.driver', 'manual')) {
            'simulator' => new SimulatorDriver(),
            default     => new ManualDriver(),
        };
    }

    /** Name of the driver invoices will use right now: manual | simulator | oscu. */
    public function activeDriverName(): string
    {
        return $this->driver()->name();
    }

    /**
     * "Send to KRA now" from the invoice page: runs in the request (no queue worker needed) and reports the outcome.
     * @return array{0: bool, 1: string}
     */
    public function sendNow(Invoice $inv, User $by): array
    {
        if (! $inv->isIssued() || $inv->etims_status === 'transmitted') {
            return [false, 'Only issued invoices not yet signed by KRA can be sent.'];
        }
        $inv->forceFill(['etims_status' => 'pending', 'etims_attempts' => 0, 'etims_error' => null])->save();

        try {
            $this->transmit($inv);
        } catch (Throwable) {
            // transmit() throws after recording a failure so queued runs retry; the reason is on the invoice.
        }
        $inv->refresh();
        audit('invoice.etims_sent', "eTIMS send for {$inv->label()}: {$inv->etims_status}", $inv, meta: ['by' => $by->id, 'error' => $inv->etims_error]);

        return match ($inv->etims_status) {
            'transmitted' => [true, "Signed by KRA. CU invoice no. {$inv->etims_invoice_no}."],
            'manual'      => [false, 'Not sent automatically (manual mode, or the original invoice was signed on the portal). Sign it on the eTIMS portal and enter the CU number.'],
            default       => [false, 'KRA did not sign it: ' . ($inv->etims_error ?: 'unknown error') . ' It will retry automatically.'],
        };
    }

    public function payload(Invoice $inv): array
    {
        $inv->loadMissing(['lines', 'original']);

        return [
            'trader_pin' => setting('organization.kra_pin'), 'branch_id' => config('finance.etims.branch_id'), 'device_serial' => config('finance.etims.device_serial'),
            'type' => $inv->isCredit() ? 'credit_note' : 'invoice', 'number' => $inv->number, 'original' => $inv->original?->etims_invoice_no,
            'date' => $inv->invoice_date->format('Ymd'), 'customer_pin' => $inv->customer_pin, 'customer_name' => $inv->customer_name,
            'totals' => ['taxable' => (float) $inv->subtotal, 'tax' => (float) $inv->tax_total, 'total' => (float) $inv->total],
            'items' => $inv->lines->map(fn ($l) => ['no' => $l->line_no, 'description' => $l->description, 'qty' => (float) $l->quantity, 'unit' => $l->unit,
                'price' => (float) $l->unit_price, 'tax_code' => $l->etims_tax_code, 'taxable' => (float) $l->line_total, 'tax' => (float) $l->tax_amount])->all(),
        ];
    }

    public function transmit(Invoice $inv): void
    {
        if (! in_array($inv->etims_status, ['pending', 'failed'], true) || in_array($inv->status, ['draft', 'pending', 'cancelled'], true)) {
            return;
        }
        if ($inv->etims_status === 'failed' && $inv->etims_attempts >= (int) config('finance.etims.max_attempts', 8)) {
            return;   // gave up and raised a task already; "Send to KRA now" resets the count
        }
        $driver = $this->driver();
        $payload = $this->payload($inv);
        try {
            $r = $driver->transmit($inv, $payload);
        } catch (Throwable $e) {
            $r = ['ok' => false, 'error' => $e->getMessage(), 'request' => $payload];
        }
        EtimsSubmission::create(['invoice_id' => $inv->id, 'driver' => $driver->name(), 'status' => $r['ok'] ? 'ok' : (! empty($r['manual']) ? 'manual' : 'failed'),
            'request' => $r['request'] ?? $payload, 'response' => $r['response'] ?? null, 'error' => isset($r['error']) ? mb_substr((string) $r['error'], 0, 500) : null]);

        if ($r['ok']) {
            $inv->forceFill(['etims_status' => 'transmitted', 'etims_invoice_no' => $r['invoice_no'] ?? null, 'etims_cu_serial' => $r['cu_serial'] ?? null,
                'etims_signature' => $r['signature'] ?? null, 'etims_qr' => $r['qr'] ?? null, 'etims_sent_at' => now(), 'etims_error' => null,
                'etims_rcpt_no' => $r['rcpt_no'] ?? null, 'etims_total_rcpt_no' => $r['total_rcpt_no'] ?? null, 'etims_internal_data' => $r['internal_data'] ?? null,
                'etims_sdc_at' => $r['sdc_at'] ?? null, 'etims_mrc_no' => $r['mrc_no'] ?? null])->save();
        } elseif (! empty($r['manual'])) {
            $inv->forceFill(['etims_status' => 'manual'])->save();
            Flow::task(['type' => 'etims_manual', 'title' => "Sign {$inv->label()} on eTIMS and enter the CU number", 'subject' => $inv,
                'url' => route('invoices.show', $inv), 'assignee_permission' => 'invoices.etims', 'due_hours' => 24, 'branch_id' => $inv->branch_id, 'unique' => true], \App\Support\SystemUser::get());
        } elseif (! empty($r['setup'])) {
            // Set-up problem: one task for the administrators (not one per invoice per person). The invoice keeps its
            // attempt count and is retried by finance:housekeeping every 15 minutes until the set-up is fixed.
            $inv->forceFill(['etims_status' => 'failed', 'etims_error' => mb_substr((string) $r['error'], 0, 500)])->save();
            Flow::task(['type' => 'etims_setup', 'title' => 'KRA eTIMS is not set up: invoices are waiting', 'body' => $r['error'],
                'url' => route('integrations.edit', 'etims'), 'assignee_permission' => 'integrations.manage', 'priority' => 'high', 'due_hours' => 8,
                'unique' => true], \App\Support\SystemUser::get());
        } else {
            $inv->forceFill(['etims_status' => 'failed', 'etims_attempts' => $inv->etims_attempts + 1, 'etims_error' => mb_substr((string) ($r['error'] ?? 'Unknown error'), 0, 500)])->save();
            if ($inv->etims_attempts >= (int) config('finance.etims.max_attempts', 8)) {
                Flow::task(['type' => 'etims_failed', 'title' => "eTIMS keeps rejecting {$inv->label()}", 'body' => $inv->etims_error, 'subject' => $inv,
                    'url' => route('invoices.show', $inv), 'assignee_permission' => 'invoices.etims', 'priority' => 'high', 'due_hours' => 4,
                    'branch_id' => $inv->branch_id, 'unique' => true], \App\Support\SystemUser::get());
            } else {
                throw new \RuntimeException('eTIMS: ' . $inv->etims_error);   // queue retries with backoff
            }
        }
    }

    /** CU invoice number / QR typed in from the eTIMS client (manual driver, or after an outage). */
    public function recordManual(Invoice $inv, array $data, User $by): void
    {
        if ($inv->etims_status === 'transmitted') {
            throw ValidationException::withMessages(['etims_invoice_no' => 'Already transmitted.']);
        }
        $inv->forceFill(['etims_status' => 'transmitted', 'etims_invoice_no' => $data['etims_invoice_no'], 'etims_cu_serial' => $data['etims_cu_serial'] ?? null,
            'etims_qr' => $data['etims_qr'] ?? null, 'etims_sent_at' => now(), 'etims_error' => null])->save();
        EtimsSubmission::create(['invoice_id' => $inv->id, 'driver' => 'manual', 'status' => 'ok', 'request' => null,
            'response' => ['entered_by' => $by->name, 'cu' => $data['etims_invoice_no']]]);
        Flow::done($inv, 'etims_manual', 'done', $by, 'CU number entered');
        audit('invoice.etims_manual', "eTIMS CU number {$data['etims_invoice_no']} recorded for {$inv->label()}", $inv);
    }
}
