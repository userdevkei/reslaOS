<?php

namespace App\Tenancy;

use App\Models\Central\Tenant;
use App\Models\Central\TenantDomain;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Landlord-side tenant management: create (own database, migrations, reference data, first administrator),
 * modules, domains, suspend / reactivate. Only reachable from the landlord's site (tenants.manage).
 */
class TenantProvisioner
{
    public function __construct(private TenantManager $tenancy) {}

    /**
     * @param array{name:string, slug:string, domains:array<int,string>, modules:array<int,string>,
     *              admin_first_name:string, admin_middle_name:?string, admin_last_name:string, admin_email:string, admin_password:?string} $d
     */
    public function create(array $d, User $by): Tenant
    {
        @set_time_limit(900);
        $slug = Str::of($d['slug'])->lower()->replaceMatches('/[^a-z0-9_]+/', '_')->trim('_')->limit(40, '')->toString();
        $domains = $this->cleanDomains($d['domains']);
        $this->assertFree($slug, $domains);
        $database = Str::limit(config('tenancy.database_prefix') . $slug, 64, '');
        if (DB::connection('central')->selectOne('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?', [$database])) {
            throw ValidationException::withMessages(['slug' => "A database named {$database} already exists on the server — choose another short name."]);
        }
        $byLabel = $by->name . ' <' . $by->email . '>';

        $tenant = Tenant::create(['name' => $d['name'], 'slug' => $slug, 'database' => $database, 'is_landlord' => false, 'status' => 'provisioning',
            'modules' => $this->cleanModules($d['modules']), 'created_by' => $byLabel]);
        foreach ($domains as $i => $domain) {
            TenantDomain::create(['tenant_id' => $tenant->id, 'domain' => $domain, 'is_primary' => $i === 0]);
        }
        $tenant->log('created', ['database' => $database, 'domains' => $domains, 'modules' => $tenant->modules], $byLabel);

        try {
            DB::connection('central')->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            File::ensureDirectoryExists($tenant->filesRoot());

            $adminId = null;
            $this->tenancy->run($tenant->fresh('domains'), function () use ($d, $tenant, &$adminId) {
                $this->artisan('migrate', ['--database' => 'tenant', '--force' => true]);
                foreach (['AccessSeeder', 'ReferenceDataSeeder', 'SpecAttributeSeeder'] as $seeder) {
                    $this->artisan('db:seed', ['--class' => "Database\\Seeders\\{$seeder}", '--force' => true]);
                }
                $this->artisan('access:sync');

                $admin = new User();
                $admin->forceFill([
                    'first_name' => $d['admin_first_name'], 'middle_name' => $d['admin_middle_name'] ?: null, 'last_name' => $d['admin_last_name'],
                    // No password typed → a random one nobody knows; the administrator sets their own from the reset email.
                    'email' => Str::lower($d['admin_email']), 'password' => filled($d['admin_password'] ?? null) ? $d['admin_password'] : Str::password(32), 'is_active' => true, 'is_platform_admin' => true,
                    'email_verified_at' => now(),
                ])->save();
                if ($role = Role::where('name', 'Administrator')->value('id')) {
                    app(AccessService::class)->syncUserRoles($admin, [$role], $admin);
                }
                $adminId = $admin->id;
                app(SettingsService::class)->set('organization', ['legal_name' => $tenant->name, 'trading_name' => $tenant->name]);
                app(SettingsService::class)->set('branding', ['system_name' => $tenant->name, 'mail_from_name' => $tenant->name]);
            });

            $tenant->forceFill(['status' => 'active', 'last_error' => null, 'admin_user_id' => $adminId, 'admin_email' => Str::lower($d['admin_email'])])->save();
            $tenant->log('provisioned', [], $byLabel);
        } catch (\Throwable $e) {
            report($e);
            $tenant->forceFill(['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 4000)])->save();
            $tenant->log('failed', ['error' => mb_substr($e->getMessage(), 0, 500)], $byLabel);
            throw ValidationException::withMessages(['tenant' => "{$tenant->name} was registered but setup failed: " . $e->getMessage() . ' — open it and click "Retry setup".']);
        }

        return $tenant->refresh();
    }

    /** Re-run setup for a tenant whose provisioning failed (database already created or not). */
    public function retry(Tenant $tenant, array $admin, User $by): Tenant
    {
        abort_if($tenant->is_landlord || $tenant->status !== 'failed', 422);
        $domains = $tenant->domains()->pluck('domain')->all();
        $modules = (array) $tenant->modules;
        $data = ['name' => $tenant->name, 'slug' => $tenant->slug, 'domains' => $domains, 'modules' => $modules] + $admin;
        DB::connection('central')->statement('DROP DATABASE IF EXISTS `' . str_replace('`', '', $tenant->database) . '`');
        $tenant->log('retry', [], $by->name . ' <' . $by->email . '>');
        $tenant->domains()->delete();
        $tenant->delete();

        return $this->create($data, $by);
    }

    /* ---------------- emails ---------------- */

    /** "Your company is ready" (sent from the landlord) + a password-reset link (from the tenant's own site). Returns problems, if any. */
    public function sendWelcome(Tenant $tenant): array
    {
        $problems = [];
        $admin = $this->admin($tenant);
        if (! $admin) {
            return ['No administrator found in the tenant.'];
        }
        try {
            \Illuminate\Support\Facades\Mail::to($admin['email'], $admin['name'])->send(new \App\Mail\SystemNotification(
                "{$tenant->name} is ready on RESLA",
                "Your company's RESLA site has been set up.\n\nAddress: " . $tenant->url('/') . "\nSign-in email: {$admin['email']}\nModules: " . $this->moduleSummary($tenant)
                    . "\n\nA separate email has a link to set your password. As the administrator you add your users, branches and roles.",
                $tenant->url('/login'), 'success', $admin['first_name']));
        } catch (\Throwable $e) {
            report($e);
            $problems[] = 'Welcome email not sent: ' . $e->getMessage();
        }
        if ($p = $this->sendPasswordReset($tenant)) {
            $problems[] = $p;
        }

        return $problems;
    }

    /** Password-reset email to the tenant's administrator; the link opens on the tenant's own domain. Returns an error or null. */
    public function sendPasswordReset(Tenant $tenant): ?string
    {
        $admin = $this->admin($tenant);
        if (! $admin) {
            return 'No administrator found in the tenant.';
        }
        try {
            $status = $this->onTenantUrl($tenant, fn () => \Illuminate\Support\Facades\Password::broker()->sendResetLink(['email' => $admin['email']]));
            if ($status !== \Illuminate\Support\Facades\Password::RESET_LINK_SENT) {
                return 'Password reset not sent: ' . __($status);
            }
        } catch (\Throwable $e) {
            report($e);

            return 'Password reset not sent: ' . $e->getMessage();
        }

        return null;
    }

    /* ---------------- details (read / write inside the tenant DB) ---------------- */

    /** @return array{id:string, first_name:string, middle_name:?string, last_name:string, email:string, name:string}|null */
    public function admin(Tenant $tenant): ?array
    {
        if (! in_array($tenant->status, ['active', 'suspended'], true)) {
            return null;
        }

        return $this->tenancy->run($tenant, function () use ($tenant) {
            $u = ($tenant->admin_user_id ? User::find($tenant->admin_user_id) : null)
                ?? User::where('is_platform_admin', true)->orderBy('created_at')->first();

            return $u ? ['id' => $u->id, 'first_name' => $u->first_name, 'middle_name' => $u->middle_name, 'last_name' => $u->last_name, 'email' => $u->email, 'name' => $u->name] : null;
        });
    }

    public function company(Tenant $tenant): array
    {
        if (! in_array($tenant->status, ['active', 'suspended'], true)) {
            return [];
        }

        return $this->tenancy->run($tenant, fn () => app(SettingsService::class)->group('organization'));
    }

    public function updateCompany(Tenant $tenant, array $org, User $by): void
    {
        $before = $this->company($tenant);
        $this->tenancy->run($tenant, function () use ($org, $tenant) {
            app(SettingsService::class)->set('organization', $org);
            if (! $tenant->is_landlord && filled($org['trading_name'] ?? $org['legal_name'] ?? null)) {
                app(SettingsService::class)->set('branding', ['system_name' => $org['trading_name'] ?: $org['legal_name'], 'mail_from_name' => $org['trading_name'] ?: $org['legal_name']]);
            }
        });
        $changed = array_keys(array_diff_assoc(array_map('strval', array_intersect_key($org, $before)), array_map('strval', array_intersect_key($before, $org))));
        if ($changed) {
            $tenant->log('company_updated', ['fields' => $changed], $by->name . ' <' . $by->email . '>');
        }
    }

    public function updateAdmin(Tenant $tenant, array $d, User $by): bool
    {
        $current = $this->admin($tenant) ?? throw ValidationException::withMessages(['admin_email' => 'No administrator found in this tenant.']);
        $email = Str::lower(trim($d['admin_email']));
        $emailChanged = $email !== Str::lower($current['email']);

        $this->tenancy->run($tenant, function () use ($current, $d, $email) {
            if (User::withTrashed()->where('email', $email)->whereKeyNot($current['id'])->exists()) {
                throw ValidationException::withMessages(['admin_email' => "{$email} is already a user in this tenant."]);
            }
            User::whereKey($current['id'])->first()->forceFill(['first_name' => $d['admin_first_name'], 'middle_name' => $d['admin_middle_name'] ?: null,
                'last_name' => $d['admin_last_name'], 'email' => $email])->save();
        });
        $tenant->forceFill(['admin_user_id' => $current['id'], 'admin_email' => $email])->save();
        $tenant->log('admin_updated', ['email_changed' => $emailChanged, 'from' => $emailChanged ? $current['email'] : null, 'to' => $emailChanged ? $email : null], $by->name . ' <' . $by->email . '>');

        return $emailChanged;
    }

    private function moduleSummary(Tenant $tenant): string
    {
        $all = config('tenancy.modules');

        return collect($tenant->moduleKeys())->map(fn ($k) => Str::before($all[$k]['label'] ?? $k, ' ('))->implode(', ');
    }

    /** Run as the tenant with links built on its own domain (reset links must not point at the landlord's site). */
    private function onTenantUrl(Tenant $tenant, callable $fn): mixed
    {
        $root = rtrim((string) $tenant->url('/'), '/');

        return $this->tenancy->run($tenant, function () use ($root, $fn) {
            \Illuminate\Support\Facades\URL::forceRootUrl($root);
            try {
                return $fn();
            } finally {
                \Illuminate\Support\Facades\URL::forceRootUrl(null);
            }
        });
    }

    public function update(Tenant $tenant, array $d, User $by): void
    {
        $before = ['name' => $tenant->name, 'modules' => $tenant->moduleKeys()];
        $tenant->name = $d['name'];
        if (! $tenant->is_landlord) {
            $tenant->modules = $this->cleanModules($d['modules'] ?? []);
        }
        $tenant->save();
        $after = ['name' => $tenant->name, 'modules' => $tenant->moduleKeys()];
        if ($before !== $after) {
            $tenant->log('updated', ['before' => $before, 'after' => $after], $by->name . ' <' . $by->email . '>');
        }
    }

    public function addDomain(Tenant $tenant, string $domain, bool $primary, User $by): void
    {
        $domain = $this->cleanDomains([$domain])[0] ?? throw ValidationException::withMessages(['domain' => 'Enter a domain such as erp.company.co.ke.']);
        $this->assertFree(null, [$domain]);
        DB::connection('central')->transaction(function () use ($tenant, $domain, $primary) {
            if ($primary) {
                $tenant->domains()->update(['is_primary' => false]);
            }
            TenantDomain::create(['tenant_id' => $tenant->id, 'domain' => $domain, 'is_primary' => $primary || ! $tenant->domains()->exists()]);
        });
        $tenant->log('domain_added', ['domain' => $domain, 'primary' => $primary], $by->name . ' <' . $by->email . '>');
    }

    public function removeDomain(Tenant $tenant, TenantDomain $domain, User $by): void
    {
        abort_unless($domain->tenant_id === $tenant->id, 404);
        if ($tenant->domains()->count() <= 1) {
            throw ValidationException::withMessages(['domain' => 'A tenant needs at least one domain.']);
        }
        if ($tenant->is_landlord && TenantDomain::normalize(request()->getHost()) === $domain->domain) {
            throw ValidationException::withMessages(['domain' => 'You are signed in on this domain — remove it from another of the landlord\'s domains.']);
        }
        $domain->delete();
        if (! $tenant->domains()->where('is_primary', true)->exists()) {
            $tenant->domains()->first()?->update(['is_primary' => true]);
        }
        $tenant->log('domain_removed', ['domain' => $domain->domain], $by->name . ' <' . $by->email . '>');
    }

    public function suspend(Tenant $tenant, string $reason, User $by): void
    {
        if ($tenant->is_landlord) {
            throw ValidationException::withMessages(['reason' => 'The landlord cannot be suspended.']);
        }
        $tenant->forceFill(['status' => 'suspended', 'suspended_reason' => $reason, 'suspended_at' => now()])->save();
        $tenant->log('suspended', ['reason' => $reason], $by->name . ' <' . $by->email . '>');
    }

    public function activate(Tenant $tenant, User $by): void
    {
        abort_unless($tenant->status === 'suspended', 422, 'Only suspended tenants can be reactivated.');
        $tenant->forceFill(['status' => 'active', 'suspended_reason' => null, 'suspended_at' => null])->save();
        $tenant->log('activated', [], $by->name . ' <' . $by->email . '>');
    }

    private function cleanModules(array $modules): array
    {
        $valid = array_keys(array_filter(config('tenancy.modules'), fn ($m) => empty($m['always'])));

        return array_values(array_intersect($valid, $modules));
    }

    private function cleanDomains(array $domains): array
    {
        $out = [];
        foreach ($domains as $d) {
            $d = TenantDomain::normalize((string) $d);
            if ($d === '') {
                continue;
            }
            if (! preg_match('/^(?=.{3,190}$)([a-z0-9](-*[a-z0-9])*)(\.[a-z0-9](-*[a-z0-9])*)+$/', $d)) {
                throw ValidationException::withMessages(['domains' => "\"{$d}\" is not a valid domain (e.g. erp.company.co.ke)."]);
            }
            $out[] = $d;
        }
        if (! $out) {
            throw ValidationException::withMessages(['domains' => 'Enter at least one domain.']);
        }

        return array_values(array_unique($out));
    }

    private function assertFree(?string $slug, array $domains): void
    {
        if ($slug !== null && Tenant::where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => "The short name {$slug} is taken."]);
        }
        if ($taken = TenantDomain::whereIn('domain', $domains)->pluck('domain')->all()) {
            throw ValidationException::withMessages(['domains' => 'Already used by a tenant: ' . implode(', ', $taken) . '.']);
        }
    }

    private function artisan(string $command, array $params = []): void
    {
        $code = Artisan::call($command, $params);
        if ($code !== 0) {
            throw new \RuntimeException("{$command} failed: " . trim(Artisan::output()));
        }
    }
}
