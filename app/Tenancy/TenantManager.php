<?php

namespace App\Tenancy;

use App\Models\Central\Tenant;
use App\Models\Central\TenantDomain;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Switches the whole application to one tenant: default DB connection, cache, files disk, backup paths,
 * per-tenant singletons (settings, integrations, access) and — outside a web request — the URL root.
 *
 * Without a tenant (artisan with no tenant, before tenancy is installed) the app runs on the base connection,
 * which is the landlord's (Polparts') database: everything keeps working as it did before tenancy.
 */
class TenantManager
{
    private ?Tenant $current = null;

    /** Base (landlord) connection name and the config values a tenant overrides, captured once. */
    private string $baseConnection;

    private array $originals;

    /** Singletons that hold tenant data and must be rebuilt after a switch. */
    private const TENANT_SINGLETONS = [
        \App\Services\Settings\SettingsService::class, \App\Integrations\IntegrationManager::class,
        \App\Services\Access\AccessService::class, \App\Services\Access\PermissionRegistry::class,
        \App\Support\Scope\BranchContext::class, \App\Support\Crud\ResourceRegistry::class,
        'mail.manager', 'mailer', 'cache', 'cache.store', \Illuminate\Cache\RateLimiter::class,
        'auth.password', 'auth.password.broker',   // reset tokens live in the tenant DB (the broker holds its connection)
    ];

    public function __construct()
    {
        $this->baseConnection = (string) config('database.default');
        $this->originals = [
            'cache.prefix'                   => config('cache.prefix'),
            'cache.stores.file.path'         => config('cache.stores.file.path'),
            'filesystems.disks.files.root'   => config('filesystems.disks.files.root'),
            'hr.backups.path'                => config('hr.backups.path'),
            'hr.backups.files_path'          => config('hr.backups.files_path'),
            // Mail is reconfigured per site by IntegrationManager::applyMailConfig(); start each tenant from the .env values.
            'mail.default'                   => config('mail.default'),
            'mail.mailers.smtp'              => config('mail.mailers.smtp'),
            'mail.from'                      => config('mail.from'),
            'mail.reply_to'                  => config('mail.reply_to'),
        ];
    }

    public function current(): ?Tenant
    {
        return $this->current;
    }

    public function initialized(): bool
    {
        return $this->current !== null;
    }

    public function baseConnection(): string
    {
        return $this->baseConnection;
    }

    /** Tenancy switched on (TENANCY_ENABLED=true after `php artisan tenancy:install`). */
    public function installed(): bool
    {
        return (bool) config('tenancy.enabled');
    }

    public function findByDomain(string $host): ?Tenant
    {
        $domain = TenantDomain::with('tenant.domains')->where('domain', TenantDomain::normalize($host))->first();

        return $domain?->tenant;
    }

    public function landlord(): ?Tenant
    {
        return $this->installed() ? Tenant::with('domains')->where('is_landlord', true)->first() : null;
    }

    public function initialize(Tenant $tenant, bool $force = false): void
    {
        if (! $force && $this->current?->id === $tenant->id) {
            return;
        }
        $tenant->loadMissing('domains');

        // 1. Database: a "tenant" connection cloned from the base one, pointing at the tenant's database.
        config(['database.connections.tenant' => array_merge((array) config('database.connections.' . $this->baseConnection), ['database' => $tenant->database])]);
        DB::purge('tenant');
        DB::setDefaultConnection('tenant');

        // Mail: back to the .env baseline; the tenant's own connector (or the landlord's SMTP) is applied when the mailer is next built.
        $this->restore(['mail.default', 'mail.mailers.smtp', 'mail.from', 'mail.reply_to']);

        // 2. Cache: separate key space and file-store folder (database cache already lives in the tenant DB).
        config([
            'cache.prefix' => rtrim((string) $this->originals['cache.prefix'], '_') . '_t' . $tenant->id . '_',
            'cache.stores.file.path' => $this->originals['cache.stores.file.path'] ? rtrim($this->originals['cache.stores.file.path'], '/\\') . DIRECTORY_SEPARATOR . 't_' . $tenant->id : null,
        ]);

        // 3. Files and backups: the landlord keeps its folders; other tenants get their own.
        if (! $tenant->is_landlord) {
            $root = $tenant->filesRoot();
            config([
                'filesystems.disks.files.root' => $root,
                'hr.backups.files_path' => $root,
                'hr.backups.path' => rtrim((string) config('tenancy.backups_root'), '/\\') . DIRECTORY_SEPARATOR . $tenant->slug,
            ]);
        } else {
            $this->restore(['filesystems.disks.files.root', 'hr.backups.files_path', 'hr.backups.path']);
        }
        Storage::forgetDisk('files');

        $this->current = $tenant;
        $this->resetSingletons();
        \App\Providers\AppServiceProvider::applySettings();

        // 4. Links built in queued jobs / scheduled commands point at the tenant's own domain.
        if (app()->runningInConsole() && ($domain = $tenant->primaryDomain())) {
            URL::forceRootUrl(config('tenancy.scheme', 'https') . '://' . $domain);
        }
        Log::shareContext(['tenant' => $tenant->slug]);
    }

    /** Back to no tenant (base connection = landlord database). */
    public function end(): void
    {
        if (! $this->current) {
            return;
        }
        DB::setDefaultConnection($this->baseConnection);
        DB::purge('tenant');
        $this->restore(array_keys($this->originals));
        Storage::forgetDisk('files');
        $this->current = null;
        $this->resetSingletons();
        rescue(fn () => \App\Providers\AppServiceProvider::applySettings(), null, false);
        if (app()->runningInConsole()) {
            URL::forceRootUrl(null);
        }
        Log::shareContext(['tenant' => null]);
    }

    /** Run a callback as a tenant, then return to whatever was current before. */
    public function run(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->current;
        $this->initialize($tenant, true);
        try {
            return $callback($tenant);
        } finally {
            $previous ? $this->initialize($previous, true) : $this->end();
        }
    }

    /* ---------------- modules ---------------- */

    /** Module key that owns a permission group. */
    public function moduleOfGroup(string $group): ?string
    {
        foreach (config('tenancy.modules', []) as $key => $m) {
            if (in_array($group, $m['groups'] ?? [], true)) {
                return $key;
            }
        }

        return null;
    }

    /** Is a permission group available on the current site? (No tenant = everything, as before tenancy.) */
    public function groupEnabled(string $group): bool
    {
        if (! $this->current) {
            return ! in_array($group, config('tenancy.landlord_groups', []), true);   // before tenancy: no tenant management
        }
        if (in_array($group, config('tenancy.landlord_groups', []), true)) {
            return $this->current->is_landlord;
        }
        $module = $this->moduleOfGroup($group);

        return $module === null || $this->current->hasModule($module);
    }

    public function hasModule(string $module): bool
    {
        return ! $this->current || $this->current->hasModule($module);
    }

    private function restore(array $keys): void
    {
        foreach ($keys as $k) {
            config([$k => $this->originals[$k]]);
        }
    }

    private function resetSingletons(): void
    {
        foreach (self::TENANT_SINGLETONS as $abstract) {
            app()->forgetInstance($abstract);
        }
        Cache::clearResolvedInstances();
        Mail::clearResolvedInstances();
        \Illuminate\Support\Facades\Password::clearResolvedInstances();
        \Illuminate\Support\Facades\RateLimiter::clearResolvedInstances();
    }
}
