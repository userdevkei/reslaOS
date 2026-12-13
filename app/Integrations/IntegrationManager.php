<?php

namespace App\Integrations;

use App\Integrations\Contracts\MapsProvider;
use App\Integrations\Contracts\MpesaGateway;
use App\Integrations\Contracts\SmsGateway;
use App\Integrations\Contracts\TaxInvoicing;
use App\Integrations\Contracts\Testable;
use App\Integrations\Contracts\WhatsAppChannel;
use App\Integrations\Exceptions\IntegrationDisabledException;
use App\Integrations\Support\IntegrationHttp;
use App\Models\Integration;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Resolves the configured driver for each connector.
 *   app(IntegrationManager::class)->sms()->send('254712345678', 'Hi');
 */
class IntegrationManager
{
    /** @var array<string, Integration> */
    private array $loaded = [];

    public function __construct(private IntegrationHttp $http) {}

    public function keys(): array
    {
        return array_keys(config('integrations.connectors', []));
    }

    /** Loads (or creates with safe defaults: disabled, mock/first driver) the connector row. */
    public function get(string $key): Integration
    {
        if (isset($this->loaded[$key])) {
            return $this->loaded[$key];
        }

        $definition = config("integrations.connectors.{$key}") ?? throw new InvalidArgumentException("Unknown integration [{$key}]");
        $drivers    = array_keys($definition['drivers']);

        $integration = Integration::firstOrCreate(['key' => $key], [
            'driver'      => in_array('mock', $drivers, true) ? 'mock' : $drivers[0],
            'environment' => 'sandbox',
            'enabled'     => false,
        ]);

        return $this->loaded[$key] = $integration;
    }

    public function all(): array
    {
        return array_map(fn (string $key) => $this->get($key), array_combine($this->keys(), $this->keys()));
    }

    public function forget(?string $key = null): void
    {
        if ($key === null) {
            $this->loaded = [];
        } else {
            unset($this->loaded[$key]);
        }
    }

    public function sms(): SmsGateway
    {
        return $this->driver('sms');
    }

    public function whatsapp(): WhatsAppChannel
    {
        return $this->driver('whatsapp');
    }

    public function mpesa(): MpesaGateway
    {
        return $this->driver('daraja');
    }

    public function maps(): MapsProvider
    {
        return $this->driver('maps');
    }

    public function etims(): TaxInvoicing
    {
        return $this->driver('etims');
    }

    /** Enabled driver instance; throws a clear error when the connector is off. */
    public function driver(string $key): object
    {
        $integration = $this->get($key);

        if (! $integration->enabled) {
            throw new IntegrationDisabledException($integration->label() . ' is not enabled. Configure it under Administration → Integrations.');
        }

        return $this->instantiate($integration);
    }

    /** Driver instance even when disabled (used by the "Test connection" button). */
    public function instantiate(Integration $integration): ?Testable
    {
        $class = $integration->driverDefinition()['class'] ?? null;

        return $class ? new $class($integration, $this->http) : null;
    }

    /** @var array|null Email connector settings, memoised per process. */
    private ?array $emailSettings = null;

    /**
     * Single place that decides how ALL mail is sent. Runs right after the mail manager is resolved,
     * before any mailer is built (and again after the Email connector is saved/tested).
     *
     * Root cause guarded here: when MAIL_MAILER is missing/empty/"null" in .env, mail.default is null and
     * MailManager::getConfig(null) throws a TypeError. mail.default must always name an existing mailer.
     */
    public function applyMailConfig(): void
    {
        $integration = $this->emailIntegration();
        $settings    = $this->emailSettings();

        // Multi-tenancy: a tenant without its own SMTP connector sends through the landlord's (platform) SMTP,
        // so welcome / password-reset / notification emails work from day one. The tenant's name stays the sender name.
        // Only the transport is borrowed: the sender stays the tenant's own (see mailFrom()).
        if (! self::sendsMail($integration) && ($platform = $this->platformEmail())) {
            [$integration, $settings] = $platform;
            $this->platformSettings = $settings;
        }

        if ($integration?->enabled && $integration->driver === 'smtp') {
            config([
                'mail.default'      => 'smtp',
                'mail.mailers.smtp' => array_merge((array) config('mail.mailers.smtp', []), [
                    'transport' => 'smtp',
                    'scheme'    => ($settings['encryption'] ?? 'tls') === 'ssl' ? 'smtps' : null,
                    'host'      => $settings['host'] ?? null,
                    'port'      => (int) ($settings['port'] ?? 587),
                    'username'  => $settings['username'] ?? null,
                    'password'  => $settings['password'] ?? null,
                    'timeout'   => 30,
                ]),
            ]);
        } elseif ($integration?->enabled && $integration->driver === 'brevo') {
            config([
                'mail.default'       => 'brevo',
                'mail.mailers.brevo' => [
                    'transport' => 'brevo',
                    'key'       => $settings['api_key'] ?? null,
                    'tag'       => $settings['tag'] ?? 'resla',
                    'sandbox'   => ($settings['sandbox'] ?? 'no') === 'yes',
                ],
            ]);
        } elseif ($integration?->enabled) {
            config(['mail.default' => 'log']);
        }

        if (! is_array(config('mail.mailers.log'))) {
            config(['mail.mailers.log' => ['transport' => 'log', 'channel' => env('MAIL_LOG_CHANNEL')]]);
        }

        $default = config('mail.default');
        if (! is_string($default) || $default === '' || ! is_array(config("mail.mailers.{$default}"))) {
            config(['mail.default' => 'log']); // never let mail crash the request; check Integrations → Email
        }

        [$address, $name] = $this->mailFrom();
        config(['mail.from' => ['address' => $address, 'name' => $name]]);

        if (! empty($settings['reply_to'])) {
            config(['mail.reply_to' => ['address' => $settings['reply_to'], 'name' => $name]]);
        }
    }

    /** The one sender identity used for every outgoing email: [address, name]. */
    public function mailFrom(): array
    {
        $settings = $this->emailSettings();

        // Multi-tenancy: a tenant's mail always goes out as the tenant — its Email connector's From, else its
        // organisation email (Settings → Organisation) and trading name — never as the landlord, even when it
        // borrows the landlord's SMTP. (Only the "your company is ready" email is sent as the landlord.)
        if ($tenant = $this->nonLandlordTenant()) {
            $orgName = setting('organization.trading_name') ?: setting('organization.legal_name') ?: $tenant->name;
            $tenantAddress = ($settings['from_address'] ?? null) ?: setting('organization.email');
            $borrowed = $this->usesPlatformSmtp();
            if ($borrowed && config('tenancy.mail_from', 'tenant') === 'platform') {
                // Strict SMTP providers (Microsoft 365, Gmail) reject other domains in From: send as the platform
                // address under the tenant's name; replies go to the tenant (mailReplyTo()).
                $address = ($this->platformSettings['from_address'] ?? null) ?: config('mail.from.address');
            } else {
                $address = $tenantAddress ?: ($this->platformSettings['from_address'] ?? null) ?: config('mail.from.address');
            }
            $name = ($settings['from_name'] ?? null) ?: $orgName;

            return [$address ?: 'noreply@localhost', (string) $name];
        }

        $address = ($settings['from_address'] ?? null)
            ?: config('mail.from.address')
            ?: 'noreply@' . (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');

        $name = ($settings['from_name'] ?? null)
            ?: setting('branding.mail_from_name')
            ?: config('app.name');

        return [$address, (string) $name];
    }

    /** Reply-To for tenant mail: the connector's reply-to, else the tenant's organisation email. Null for the landlord. */
    public function mailReplyTo(): ?string
    {
        if (! $this->nonLandlordTenant()) {
            return null;
        }
        $settings = $this->emailSettings();

        return ($settings['reply_to'] ?? null) ?: (($settings['from_address'] ?? null) ?: setting('organization.email')) ?: null;
    }

    private ?array $platformSettings = null;

    private function nonLandlordTenant(): ?\App\Models\Central\Tenant
    {
        $t = app(\App\Tenancy\TenantManager::class)->current();

        return $t && ! $t->is_landlord ? $t : null;
    }

    /** True when this tenant has no mail transport of its own (SMTP / Brevo) and sends through the landlord's. */
    private function usesPlatformSmtp(): bool
    {
        if (self::sendsMail($this->emailIntegration())) {
            return false;
        }
        if ($this->platformSettings === null && ($p = $this->platformEmail())) {
            $this->platformSettings = $p[1];
        }

        return $this->platformSettings !== null;
    }

    /** Call after the Email connector changes: next mail rebuilds with the new settings. */
    public function refreshMail(): void
    {
        $this->emailSettings = null;
        $this->forget('email');

        if (app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
            $this->applyMailConfig();
        }
    }

    /** [Integration, settings] of the landlord's enabled SMTP / Brevo connector, when running as a non-landlord tenant. */
    private function platformEmail(): ?array
    {
        $tm = app(\App\Tenancy\TenantManager::class);
        $tenant = $tm->current();
        if (! $tenant || $tenant->is_landlord) {
            return null;
        }
        try {
            // Read straight from the landlord's database (base connection) — no tenant switch while the mailer is being built.
            $i = Integration::on($tm->baseConnection())->where('key', 'email')->first();
        } catch (Throwable) {
            return null;
        }

        return self::sendsMail($i) ? [$i, $i->driverSettings()] : null;
    }

    /** An Email connector that really delivers (SMTP or Brevo API), as opposed to log-only / disabled. */
    public static function sendsMail(?Integration $i): bool
    {
        return (bool) ($i?->enabled && in_array($i->driver, ['smtp', 'brevo'], true));
    }

    private function tenantEmailSettings(): array
    {
        return $this->emailIntegration()?->driverSettings() ?? [];
    }

    private function emailIntegration(): ?Integration
    {
        try {
            return $this->loaded['email'] ??= Integration::where('key', 'email')->first();
        } catch (Throwable) {
            return null; // migrations not run yet
        }
    }

    private function emailSettings(): array
    {
        return $this->emailSettings ??= ($this->emailIntegration()?->driverSettings() ?? []);
    }

    /** Value for a "generate" field (e.g. WhatsApp verify token). */
    public static function generateValue(): string
    {
        return Str::random(32);
    }
}
