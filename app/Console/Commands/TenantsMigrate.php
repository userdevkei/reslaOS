<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/** Run pending migrations on every tenant database (and the central one). Use this instead of `migrate` once tenancy is on. */
class TenantsMigrate extends Command
{
    protected $signature = 'tenants:migrate {--tenant=* : Only these tenant slugs}';

    protected $description = 'Migrate the central database and every tenant database';

    public function handle(TenantManager $tenancy): int
    {
        if (! $tenancy->installed()) {
            return Artisan::call('migrate', ['--force' => true], $this->output);
        }
        $this->info('Central');
        Artisan::call('migrate', ['--database' => 'central', '--path' => 'database/migrations/central', '--force' => true], $this->output);

        $q = Tenant::with('domains')->whereIn('status', ['active', 'suspended'])->orderByDesc('is_landlord')->orderBy('name');
        if ($only = (array) $this->option('tenant')) {
            $q->whereIn('slug', $only);
        }
        $failed = 0;
        foreach ($q->get() as $tenant) {
            $this->info("{$tenant->name} ({$tenant->database})");
            try {
                $tenancy->run($tenant, fn () => Artisan::call('migrate', ['--database' => 'tenant', '--force' => true], $this->output));
            } catch (\Throwable $e) {
                report($e);
                $this->error($e->getMessage());
                $failed++;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
