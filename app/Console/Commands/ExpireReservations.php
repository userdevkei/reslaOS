<?php

namespace App\Console\Commands;

use App\Services\Stock\StockService;
use Illuminate\Console\Command;

class ExpireReservations extends Command
{
    protected $signature = 'stock:expire-reservations';

    protected $description = 'Release stock reservations that have passed their expiry time';

    public function handle(StockService $stock): int
    {
        $n = $stock->expireDue();
        $this->info($n ? "{$n} reservation(s) expired and released." : 'Nothing due.');

        return self::SUCCESS;
    }
}
