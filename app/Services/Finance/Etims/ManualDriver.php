<?php

namespace App\Services\Finance\Etims;

use App\Models\Invoice;

/** The invoice is signed outside the system (KRA eTIMS client / portal); staff enter the CU invoice number back. */
class ManualDriver implements EtimsDriver
{
    public function name(): string { return 'manual'; }

    public function transmit(Invoice $invoice, array $payload): array
    {
        return ['ok' => false, 'manual' => true, 'request' => $payload, 'error' => null];
    }
}
