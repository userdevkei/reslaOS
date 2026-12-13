<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use Illuminate\Console\Command;

class TenantsList extends Command
{
    protected $signature = 'tenants:list';

    protected $description = 'List tenants, their databases, domains and modules';

    public function handle(): int
    {
        $this->table(['Slug', 'Name', 'Status', 'Database', 'Domains', 'Modules'], Tenant::with('domains')->orderByDesc('is_landlord')->orderBy('name')->get()->map(fn ($t) => [
            $t->slug . ($t->is_landlord ? ' (landlord)' : ''), $t->name, $t->status, $t->database, $t->domains->pluck('domain')->implode(', '), implode(', ', $t->moduleKeys()),
        ])->all());

        return self::SUCCESS;
    }
}
