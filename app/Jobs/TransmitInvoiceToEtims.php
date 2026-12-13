<?php

namespace App\Jobs;

use App\Models\Invoice;
use App\Services\Finance\EtimsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class TransmitInvoiceToEtims implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    public function __construct(public string $invoiceId) {}

    public function backoff(): array { return [60, 300, 900, 1800, 3600, 7200, 14400]; }

    public function handle(EtimsService $etims): void
    {
        if ($inv = Invoice::find($this->invoiceId)) {
            $etims->transmit($inv);
        }
    }
}
