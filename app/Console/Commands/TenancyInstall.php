<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Models\Central\TenantDomain;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One-off switch to multi-tenancy:
 *   1. creates the central database (CENTRAL_DB_DATABASE, default resla_central) and its tables,
 *   2. adopts the current database (DB_DATABASE) as the landlord tenant with the given domain(s), all modules on.
 * Then set TENANCY_ENABLED=true. Safe to re-run: it only adds missing domains.
 */
class TenancyInstall extends Command
{
    protected $signature = 'tenancy:install {--domain=* : Landlord domain(s), e.g. --domain=erp.polparts.co.ke --domain=relsaos.test (first = primary)}
                                            {--name= : Landlord company name (default: Organisation legal name)}';

    protected $description = 'Create the central database and adopt the current database as the landlord tenant';

    public function handle(TenantManager $tenancy): int
    {
        $domains = array_values(array_filter(array_map([TenantDomain::class, 'normalize'], (array) $this->option('domain'))));
        if (! $domains) {
            $this->error('Give at least one domain the landlord site is reached on: --domain=erp.polparts.co.ke (and --domain=relsaos.test for local).');

            return self::FAILURE;
        }
        $base = $tenancy->baseConnection();
        $central = (string) config('tenancy.central_database');
        $landlordDb = (string) config("database.connections.{$base}.database");
        if ($central === $landlordDb) {
            $this->error('CENTRAL_DB_DATABASE must differ from DB_DATABASE.');

            return self::FAILURE;
        }

        $this->info("Central database: {$central}");
        DB::connection($base)->statement("CREATE DATABASE IF NOT EXISTS `" . str_replace('`', '', $central) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        DB::purge('central');
        Artisan::call('migrate', ['--database' => 'central', '--path' => 'database/migrations/central', '--force' => true], $this->output);

        $tenant = Tenant::where('is_landlord', true)->first();
        if (! $tenant) {
            $name = $this->option('name') ?: (rescue(fn () => setting('organization.legal_name'), null, false) ?: 'Landlord');
            $tenant = Tenant::create(['name' => $name, 'slug' => Str::limit(Str::slug($name, '_'), 40, ''), 'database' => $landlordDb, 'is_landlord' => true,
                'status' => 'active', 'modules' => array_keys(config('tenancy.modules')), 'created_by' => 'tenancy:install']);
            $tenant->log('created', ['landlord' => true, 'database' => $landlordDb], 'tenancy:install');
            $this->info("Landlord tenant: {$tenant->name} → database {$landlordDb}");
        } else {
            $this->line("Landlord already set up: {$tenant->name} ({$tenant->database}).");
        }

        foreach ($domains as $i => $d) {
            $existing = TenantDomain::where('domain', $d)->first();
            if ($existing && $existing->tenant_id !== $tenant->id) {
                $this->warn("{$d} already belongs to another tenant — skipped.");
                continue;
            }
            if (! $existing) {
                TenantDomain::create(['tenant_id' => $tenant->id, 'domain' => $d, 'is_primary' => $i === 0 && ! $tenant->domains()->where('is_primary', true)->exists()]);
                $this->line("  domain {$d}");
            }
        }

        $this->newLine();
        $this->info('Done. Next:');
        $this->line('  1. Stop the queue worker; let pending jobs finish first (jobs now live in the central database).');
        $this->line('  2. .env: TENANCY_ENABLED=true   (and SESSION_DOMAIN empty, so each domain keeps its own login)');
        $this->line('  3. php artisan optimize:clear && php artisan tenants:run access:sync');
        $this->line('  4. Restart the queue worker and the scheduler.');

        return self::SUCCESS;
    }
}
