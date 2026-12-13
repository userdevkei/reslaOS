<?php

namespace App\Services\Payments;

use App\Integrations\IntegrationManager;
use App\Integrations\Support\Phone;
use App\Models\ApiClient;
use App\Models\MpesaTransaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * M-Pesa business logic, independent of the driver (Daraja or mock).
 * Receipts are unique (mpesa_receipt) so a callback delivered twice can never create two payments.
 * Allocation of receipts to invoices belongs to M010 Payments and builds on mpesa_transactions.
 */
class MpesaService
{
    public function __construct(private IntegrationManager $integrations) {}

    public function requestPayment(string $phone, float|int|string $amount, string $reference, ?string $description = null, ?User $by = null, ?ApiClient $client = null): MpesaTransaction
    {
        $msisdn = Phone::normalize($phone);
        if (! $msisdn || ! Phone::isKenyanMobile($msisdn)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid Safaricom number, e.g. 0712 345 678.']);
        }

        $whole = (int) round((float) $amount);
        if ($whole < 1 || $whole > 250000) {
            throw ValidationException::withMessages(['amount' => 'Amount must be between KES 1 and KES 250,000 (whole shillings).']);
        }

        $gateway     = $this->integrations->mpesa();          // throws if disabled
        $integration = $this->integrations->get('daraja');

        $tx = MpesaTransaction::create([
            'type'              => 'stk',
            'status'            => 'pending',
            'phone'             => $msisdn,
            'amount'            => $whole,
            'account_reference' => mb_substr(trim($reference), 0, 12),
            'description'       => mb_substr(trim($description ?: 'Payment'), 0, 13),
            'shortcode'         => $integration->setting('shortcode'),
            'driver'            => $integration->driver,
            'environment'       => $integration->isMock() ? 'mock' : $integration->environment,
            'initiated_by'      => $by?->getKey(),
            'api_client_id'     => $client?->getKey(),
        ]);

        $result = $gateway->stkPush($msisdn, $whole, $tx->account_reference, $tx->description, $integration->webhookUrl('stk'));

        $tx->update($result->ok
            ? ['merchant_request_id' => $result->data['merchant_request_id'] ?? null, 'checkout_request_id' => $result->data['checkout_request_id'] ?? null, 'result_desc' => $result->message]
            : ['status' => 'failed', 'result_desc' => mb_substr($result->message, 0, 255)]);

        audit('mpesa.stk_requested', "Requested KES {$whole} from {$msisdn} via M-Pesa" . ($result->ok ? '' : ' (rejected)'), $tx, meta: [
            'reference' => $tx->account_reference,
            'result'    => $result->message,
            'via'       => $client ? 'API: ' . $client->name : 'web',
        ]);

        return $tx;
    }

    /** Body.stkCallback from Safaricom (or the simulator). Idempotent: only pending transactions change. */
    public function handleStkCallback(array $payload): void
    {
        $callback = $payload['Body']['stkCallback'] ?? null;
        if (! $callback || empty($callback['CheckoutRequestID'])) {
            return;
        }

        $tx = MpesaTransaction::where('checkout_request_id', $callback['CheckoutRequestID'])->first();
        if (! $tx) {
            Log::warning('M-Pesa STK callback for unknown CheckoutRequestID', ['id' => $callback['CheckoutRequestID']]);
            return;
        }
        if ($tx->status !== 'pending') {
            return;
        }

        $items = collect($callback['CallbackMetadata']['Item'] ?? [])->mapWithKeys(fn ($i) => [$i['Name'] => $i['Value'] ?? null]);
        $code  = (int) ($callback['ResultCode'] ?? -1);

        $tx->update([
            'status'           => match ($code) { 0 => 'completed', 1032 => 'cancelled', default => 'failed' },
            'result_code'      => $code,
            'result_desc'      => mb_substr((string) ($callback['ResultDesc'] ?? ''), 0, 255),
            'mpesa_receipt'    => $items['MpesaReceiptNumber'] ?? null,
            'paid_amount'      => $items['Amount'] ?? null,
            'transaction_time' => $this->parseTime($items['TransactionDate'] ?? null),
            'raw_callback'     => $payload,
        ]);
    }

    /** C2B confirmation (customer paid to paybill/till). Duplicate TransID is ignored. */
    public function handleC2bConfirmation(array $p): void
    {
        if (empty($p['TransID'])) {
            return;
        }

        MpesaTransaction::createOrFirst(['mpesa_receipt' => $p['TransID']], [
            'type'              => 'c2b',
            'status'            => 'completed',
            'phone'             => mb_substr((string) ($p['MSISDN'] ?? ''), 0, 64) ?: null,
            'amount'            => (float) ($p['TransAmount'] ?? 0),
            'paid_amount'       => (float) ($p['TransAmount'] ?? 0),
            'account_reference' => mb_substr((string) ($p['BillRefNumber'] ?? ''), 0, 40) ?: null,
            'payer_name'        => mb_substr(trim(($p['FirstName'] ?? '') . ' ' . ($p['MiddleName'] ?? '') . ' ' . ($p['LastName'] ?? '')), 0, 150) ?: null,
            'shortcode'         => $p['BusinessShortCode'] ?? null,
            'transaction_time'  => $this->parseTime($p['TransTime'] ?? null),
            'result_code'       => 0,
            'result_desc'       => 'C2B payment received',
            'driver'            => $this->integrations->get('daraja')->driver,
            'environment'       => $this->integrations->get('daraja')->environment,
            'raw_callback'      => $p,
        ]);
    }

    /**
     * C2B validation (only called if External Validation is enabled on the shortcode by Safaricom).
     * Hook for M010: reject unknown account numbers by returning ResultCode "C2B00012".
     */
    public function validateC2b(array $payload): array
    {
        return ['ResultCode' => '0', 'ResultDesc' => 'Accepted'];
    }

    /** Ask Safaricom for the outcome when no callback arrived. */
    public function refreshStatus(MpesaTransaction $tx): string
    {
        if ($tx->status !== 'pending' || ! $tx->checkout_request_id) {
            return 'This transaction is no longer pending.';
        }

        $result = $this->integrations->mpesa()->stkQuery($tx->checkout_request_id);
        if (! $result->ok) {
            return $result->message;
        }

        $code = $result->data['result_code'];
        $tx->update([
            'status'      => match ($code) { 0 => 'completed', 1032 => 'cancelled', default => 'failed' },
            'result_code' => $code,
            'result_desc' => mb_substr($result->data['result_desc'], 0, 255),
        ]);

        return $result->data['result_desc'] . ($code === 0 ? ' (receipt number arrives with the callback)' : '');
    }

    /** Builds a Safaricom-shaped callback for the mock driver so the full path can be tested end to end. */
    public function simulatedCallback(MpesaTransaction $tx, bool $success): array
    {
        $callback = [
            'MerchantRequestID' => $tx->merchant_request_id,
            'CheckoutRequestID' => $tx->checkout_request_id,
            'ResultCode'        => $success ? 0 : 1032,
            'ResultDesc'        => $success ? 'The service request is processed successfully.' : 'Request cancelled by user',
        ];
        if ($success) {
            $callback['CallbackMetadata'] = ['Item' => [
                ['Name' => 'Amount', 'Value' => (float) $tx->amount],
                ['Name' => 'MpesaReceiptNumber', 'Value' => 'MOCK' . strtoupper(substr(md5($tx->id), 0, 6))],
                ['Name' => 'TransactionDate', 'Value' => (int) now('Africa/Nairobi')->format('YmdHis')],
                ['Name' => 'PhoneNumber', 'Value' => (int) $tx->phone],
            ]];
        }

        return ['Body' => ['stkCallback' => $callback]];
    }

    private function parseTime(mixed $value): ?Carbon
    {
        if (! $value || ! preg_match('/^\d{14}$/', (string) $value)) {
            return null;
        }

        return Carbon::createFromFormat('YmdHis', (string) $value, 'Africa/Nairobi')->utc();
    }
}
