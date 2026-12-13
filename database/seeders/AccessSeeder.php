<?php

namespace Database\Seeders;

use App\Services\Access\AccessSync;
use Illuminate\Database\Seeder;

class AccessSeeder extends Seeder
{
    public function run(AccessSync $sync): void
    {
        $result = $sync->run();
        $this->command?->info("Access synced: {$result['permissions']} permissions, {$result['system_roles']} system roles.");
    }
}
