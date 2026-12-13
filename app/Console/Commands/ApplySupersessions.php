<?php

namespace App\Console\Commands;

use App\Services\Catalogue\SupersessionService;
use Illuminate\Console\Command;

/** Flags old parts "superseded" when a verified, future-dated link reaches its effective date. Scheduled daily. */
class ApplySupersessions extends Command
{
    protected $signature = 'products:apply-supersessions';

    protected $description = 'Apply verified supersession links whose effective date has arrived';

    public function handle(SupersessionService $chain): int
    {
        $count = $chain->applyDue();
        $this->info($count ? "{$count} product(s) marked superseded." : 'Nothing due.');

        return self::SUCCESS;
    }
}
