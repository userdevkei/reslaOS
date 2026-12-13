<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Run an artisan command once per active tenant: php artisan tenants:run "crm:housekeeping leads" [--tenant=slug].
 * Tenants without the command's module (config tenancy.command_modules) are skipped. Before tenancy is enabled,
 * the command simply runs once (single company).
 */
class TenantsRun extends Command
{
    protected $signature = 'tenants:run {cmd : Artisan command with its arguments, quoted} {--tenant=* : Only these tenant slugs}';

    protected $description = 'Run an artisan command for every active tenant';

    public function handle(TenantManager $tenancy): int
    {
        $cmd = trim((string) $this->argument('cmd'));
        if (! $tenancy->installed()) {
            return Artisan::call($cmd, [], $this->output);
        }
        $name = strtok($cmd, ' ');
        $module = config('tenancy.command_modules')[$name] ?? null;
        $q = Tenant::with('domains')->where('status', 'active')->orderByDesc('is_landlord')->orderBy('name');
        if ($only = (array) $this->option('tenant')) {
            $q->whereIn('slug', $only);
        }
        $failed = 0;
        foreach ($q->get() as $tenant) {
            if ($module && ! $tenant->hasModule($module)) {
                continue;
            }
            $this->line("<comment>[{$tenant->slug}]</comment> {$cmd}");
            try {
                $code = $tenancy->run($tenant, fn () => Artisan::call($cmd, [], $this->output));
                $failed += $code === 0 ? 0 : 1;
            } catch (\Throwable $e) {
                report($e);
                $this->error("[{$tenant->slug}] " . $e->getMessage());
                $failed++;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
