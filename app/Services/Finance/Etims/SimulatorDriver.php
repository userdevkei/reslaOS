<?php

namespace App\Services\Finance\Etims;

use App\Models\Invoice;

/** Development only — never use in production: the numbers are not KRA numbers. */
class SimulatorDriver implements EtimsDriver
{
    public function name(): string { return 'simulator'; }

    public function transmit(Invoice $invoice, array $payload): array
    {
        if (app()->isProduction()) {
            return ['ok' => false, 'error' => 'The eTIMS simulator is disabled in production. Set ETIMS_DRIVER=manual.', 'request' => $payload];
        }
        $serial = 'KRASIM' . str_pad((string) crc32(config('app.name')), 10, '0', STR_PAD_LEFT);
        $no = $serial . '/' . str_pad((string) (crc32($invoice->number) % 9999999), 7, '0', STR_PAD_LEFT);

        return ['ok' => true, 'invoice_no' => $no, 'cu_serial' => $serial, 'signature' => strtoupper(substr(hash('sha256', $invoice->number . $invoice->total), 0, 16)),
                'qr' => 'https://etims-sbx.kra.go.ke/common/link/etims/receipt/indexEtimsReceiptData?Data=SIMULATED' . urlencode($invoice->number),
                'request' => $payload, 'response' => ['simulated' => true]];
    }
}
