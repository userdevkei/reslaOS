<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\Result;

interface MpesaGateway extends Testable
{
    /** Result->data: merchant_request_id, checkout_request_id, customer_message */
    public function stkPush(string $phone, int $amount, string $reference, string $description, string $callbackUrl): Result;

    /** Result->data: result_code, result_desc */
    public function stkQuery(string $checkoutRequestId): Result;

    public function registerC2bUrls(string $confirmationUrl, string $validationUrl): Result;
}
