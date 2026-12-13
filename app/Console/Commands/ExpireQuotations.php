<?php

namespace App\Console\Commands;

use App\Services\Sales\QuotationService;
use Illuminate\Console\Command;

/** M007: quotations past their validity date expire; partly accepted ones close with open lines marked expired. */
class ExpireQuotations extends Command
{
    protected $signature = 'quotations:expire';

    protected $description = 'Expire quotations past their validity date';

    public function handle(QuotationService $quotes): int
    {
        $this->info($quotes->expireDue() . ' quotation(s) expired.');

        return self::SUCCESS;
    }
}
