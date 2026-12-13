<?php

namespace App\Integrations\Drivers\Mpesa;

use App\Integrations\Contracts\MpesaGateway;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Result;
use Illuminate\Support\Str;

/** Simulated M-Pesa: requests "succeed"; use "Simulate callback" on the transaction page to complete them. */
class MockMpesa extends Driver implements MpesaGateway
{
    public function stkPush(string $phone, int $amount, string $reference, string $description, string $callbackUrl): Result
    {
        $data = [
            'merchant_request_id' => 'MOCK-' . Str::upper(Str::random(10)),
            'checkout_request_id' => 'ws_CO_MOCK_' . now()->format('dmYHis') . Str::upper(Str::random(6)),
            'customer_message'    => 'Success. Request accepted for processing (mock)',
        ];
        $this->logMock('mpesa.stk_push', compact('phone', 'amount', 'reference', 'description'), $data);

        return Result::ok($data['customer_message'], $data['checkout_request_id'], $data);
    }

    public function stkQuery(string $checkoutRequestId): Result
    {
        $this->logMock('mpesa.stk_status', ['CheckoutRequestID' => $checkoutRequestId]);

        return Result::fail('Mock driver: use "Simulate callback" to complete or fail this payment.');
    }

    public function registerC2bUrls(string $confirmationUrl, string $validationUrl): Result
    {
        $this->logMock('mpesa.c2b_register', compact('confirmationUrl', 'validationUrl'));

        return Result::ok('Mock driver: URLs not registered with Safaricom.');
    }

    public function test(array $input = []): Result
    {
        $this->logMock('mpesa.test');

        return Result::ok('Mock driver: no connection made.');
    }
}
