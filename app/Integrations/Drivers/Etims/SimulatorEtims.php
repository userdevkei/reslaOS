<?php

namespace App\Integrations\Drivers\Etims;

use App\Integrations\Contracts\TaxInvoicing;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Result;
use App\Models\Invoice;
use App\Services\Finance\Etims\SimulatorDriver;

class SimulatorEtims extends Driver implements TaxInvoicing
{
    public function name(): string { return 'simulator'; }

    public function transmit(Invoice $invoice, array $payload): array
    {
        $r = (new SimulatorDriver())->transmit($invoice, $payload);
        $this->logMock('etims.simulate_sale', ['invoice' => $invoice->number], $r['response'] ?? []);

        return $r;
    }

    public function test(array $input = []): Result
    {
        return app()->isProduction()
            ? Result::fail('The simulator is blocked in production. Use Manual or OSCU.')
            : Result::ok('Simulator: invoices get dummy CU numbers. Never use for real customers.');
    }
}
