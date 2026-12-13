<?php

namespace App\Services\Finance\Etims;

use App\Models\Invoice;

interface EtimsDriver
{
    public function name(): string;

    /**
     * Send one invoice / credit note to KRA.
     * @return array{ok: bool, manual?: bool, invoice_no?: ?string, cu_serial?: ?string, signature?: ?string, qr?: ?string, error?: ?string, request?: ?array, response?: ?array}
     */
    public function transmit(Invoice $invoice, array $payload): array;
}
