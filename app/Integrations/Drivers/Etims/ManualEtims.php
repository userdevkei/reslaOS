<?php

namespace App\Integrations\Drivers\Etims;

use App\Integrations\Contracts\TaxInvoicing;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Result;
use App\Models\Invoice;
use App\Services\Finance\Etims\ManualDriver;

class ManualEtims extends Driver implements TaxInvoicing
{
    public function name(): string { return 'manual'; }

    public function transmit(Invoice $invoice, array $payload): array
    {
        return (new ManualDriver())->transmit($invoice, $payload);
    }

    public function test(array $input = []): Result
    {
        return Result::ok('Manual mode: nothing is sent to KRA. Each invoice creates a task to sign it on the eTIMS portal and enter the CU number.');
    }
}
