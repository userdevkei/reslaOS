<?php

namespace App\Providers;

use App\Integrations\IntegrationManager;
use App\Integrations\Support\IntegrationHttp;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Access\PermissionRegistry;
use App\Services\Audit\Auditor;
use App\Services\Audit\AuthActivityRecorder;
use App\Services\Settings\SettingsService;
use App\Support\Crud\ResourceRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Symfony\Component\Mime\Address;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
        $this->app->singleton(Auditor::class);
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(AccessService::class);
        $this->app->scoped(\App\Support\Scope\BranchContext::class);   // per request (BR22)
        $this->app->singleton(IntegrationHttp::class);
        $this->app->singleton(IntegrationManager::class);
        $this->app->singleton(ResourceRegistry::class);

        // Multi-tenancy: the "central" connection = same server as the default one, central database name.
        $this->app->singleton(\App\Tenancy\TenantManager::class);
        config(['database.connections.central' => array_merge((array) config('database.connections.' . config('database.default')),
            ['database' => config('tenancy.central_database')])]);
        if (config('tenancy.enabled')) {
            // One queue for every tenant, in the central database; each job carries its tenant (see boot()).
            config(['queue.connections.database.connection' => 'central', 'queue.batching.database' => 'central', 'queue.failed.database' => 'central']);
        }

        // Email connector settings are applied when the mailer is first needed (no cost on other requests).
        // Every mail manager instance (TenantManager forgets it on each tenant switch) gets the Brevo transport,
        // then the connector's mail config. Registering once at boot is not enough: the next instance would not know "brevo".
        $this->app->afterResolving('mail.manager', function (\Illuminate\Mail\MailManager $manager) {
            $manager->extend('brevo', fn (array $config) => new \App\Integrations\Mail\BrevoTransport(
                (string) ($config['key'] ?? ''), $config['tag'] ?? null, (bool) ($config['sandbox'] ?? false)));
            app(IntegrationManager::class)->applyMailConfig();
        });
    }

    public function boot(): void
    {
        // Tenancy-ready: business tables live in database/migrations/tenant. Until stancl/tenancy is installed
        // they run with the normal `php artisan migrate`; at the switch, this line is removed and stancl runs them per tenant.
        $this->loadMigrationsFrom(database_path('migrations/tenant'));

        $this->registerSchemaMacros();
        \App\Tenancy\TenancyHooks::boot();

        Password::defaults(fn () => Password::min(10)->letters()->mixedCase()->numbers()->symbols());

        // Every ability listed in config/permissions.php is resolved here; others fall through to normal gates/policies.
        // A numeric argument is treated as an amount and checked against the role's limit: can('po.approve', 250000).
        Gate::before(function ($user, string $ability, array $arguments) {
            if (! $user instanceof User) {
                return null;
            }
            // Modules not given to this tenant (and landlord-only abilities on other tenants) are denied for everyone.
            if (($group = app(PermissionRegistry::class)->groupOf($ability)) !== null && ! app(\App\Tenancy\TenantManager::class)->groupEnabled($group)) {
                return false;
            }
            if ($user->is_platform_admin) {
                return true;
            }
            if (! app(PermissionRegistry::class)->has($ability)) {
                return null;
            }

            $amount = null;
            foreach ($arguments as $argument) {
                if (is_int($argument) || is_float($argument)) {
                    $amount = (float) $argument;
                    break;
                }
            }

            return app(AccessService::class)->allows($user, $ability, $amount);
        });

        Event::subscribe(AuthActivityRecorder::class);

        // Every email leaves from the configured sender, whatever a mailable/notification set
        // (SMTP providers such as Office 365/Gmail reject other From addresses anyway).
        // BR21: audit entries know whether they came from a queued job or a scheduled integration command.
        Event::listen(\Illuminate\Queue\Events\JobProcessing::class, fn () => \App\Services\Audit\AuditContext::push('queue'));
        Event::listen(\Illuminate\Queue\Events\JobProcessed::class, fn () => \App\Services\Audit\AuditContext::pop());
        Event::listen(\Illuminate\Queue\Events\JobFailed::class, fn () => \App\Services\Audit\AuditContext::pop());
        Event::listen(\Illuminate\Console\Events\CommandStarting::class, function ($e) {
            if ($e->command && $e->command !== 'tenants:run') {
                \App\Services\Audit\AuditContext::command($e->command . ' ' . (method_exists($e->input, '__toString') ? (string) $e->input : ''));
            }
        });

        Event::listen(MessageSending::class, function (MessageSending $event) {
            [$address, $name] = app(IntegrationManager::class)->mailFrom();
            $event->message->from(new Address($address, $name));
            // Tenants: replies go to the tenant's own mailbox (matters when its mail borrows the landlord's SMTP).
            if (! $event->message->getReplyTo() && ($reply = app(IntegrationManager::class)->mailReplyTo())) {
                $event->message->replyTo(new Address($reply, $name));
            }
        });

        // Every sent email leaves a row in the integration log.
        Event::listen(MessageSent::class, function (MessageSent $event) {
            try {
                app(IntegrationHttp::class)->log('email', 'mail.send', [
                    'request' => json_encode([
                        'to'      => collect($event->message->getTo())->map->getAddress()->all(),
                        'subject' => $event->message->getSubject(),
                        'mailer'  => config('mail.default'),
                    ]),
                    'response' => config('mail.default') === 'brevo' ? json_encode(['messageId' => $event->sent->getMessageId()]) : null,
                ]);
            } catch (\Throwable) {
                // never block mail on logging
            }
        });

        // API rate limit: per key, as configured on the API client.
        RateLimiter::for('api-client', function (Request $request) {
            $client = $request->attributes->get('api_client');

            return Limit::perMinute($client?->rate_limit_per_minute ?? 30)->by($client?->getKey() ?? $request->ip());
        });

        Paginator::defaultView('partials.pagination');
        Paginator::defaultSimpleView('partials.pagination');

        View::composer('*', function ($view) {
            $all = app(SettingsService::class)->all();
            $view->with([
                'brand' => $all['branding'],
                'org'   => $all['organization'],
                'prefs' => $all['preferences'],
            ]);
        });

        self::applySettings();   // again for each tenant when it is initialised (TenantManager)
    }

    /** Branding / preferences that live in config for the request. */
    public static function applySettings(): void
    {
        $all = app(SettingsService::class)->all(); // returns defaults if tables don't exist yet
        config([
            'app.name'         => $all['branding']['system_name'],
            'mail.from.name'   => $all['branding']['mail_from_name'],
            'session.lifetime' => (int) $all['preferences']['session_lifetime'],
        ]);
    }

    private function registerSchemaMacros(): void
    {
        // Case-sensitive, compact ID columns on MySQL/MariaDB; plain string elsewhere (e.g. SQLite tests).
        $binary = function ($column) {
            return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
                ? $column->charset('ascii')->collation('ascii_bin')
                : $column;
        };

        Blueprint::macro('sid', function (string $name = 'id') use ($binary) {
            /** @var Blueprint $this */
            return $binary($this->string($name, 12))->primary();
        });

        Blueprint::macro('sidRef', function (string $name) use ($binary) {
            /** @var Blueprint $this */
            return $binary($this->string($name, 12));
        });
    }
}
