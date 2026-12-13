<?php

namespace App\Console\Commands;

use App\Services\Sales\SalesOrderService;
use App\Support\SystemUser;
use Illuminate\Console\Command;

/** M008: hold newly available stock for backordered order lines (oldest required date first). */
class AllocateBackorders extends Command
{
    protected $signature = 'orders:allocate-backorders';

    protected $description = 'Reserve stock for backordered sales order lines';

    public function handle(SalesOrderService $orders): int
    {
        $this->info($orders->allocateBackorders(SystemUser::get()) . ' order(s) changed allocation.');

        return self::SUCCESS;
    }
}
