<?php

namespace App\Console\Commands;

use App\Services\Access\AccessSync;
use Illuminate\Console\Command;

class AccessSyncCommand extends Command
{
    protected $signature = 'access:sync';

    protected $description = 'Sync permissions from config/permissions.php and refresh system roles (run on every deploy)';

    public function handle(AccessSync $sync): int
    {
        $result = $sync->run();

        $this->info("Permissions: {$result['permissions']} active, {$result['deprecated']} newly deprecated. System roles: {$result['system_roles']}.");

        return self::SUCCESS;
    }
}
