<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One row per connector. Credentials live in `settings` (encrypted with APP_KEY), keyed by driver:
 *   ['smtp' => ['host' => …, 'password' => …], 'log' => [...]]
 * so switching drivers back and forth keeps each driver's values.
 */
class Integration extends Model
{
    use HasStringId;

    protected $fillable = ['key', 'driver', 'environment', 'enabled'];

    protected $hidden = ['settings', 'webhook_token'];

    protected function casts(): array
    {
        return [
            'settings'        => 'encrypted:array',
            'enabled'         => 'boolean',
            'last_checked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Integration $integration) {
            $integration->webhook_token ??= Str::random(48);
        });
    }

    public function definition(): array
    {
        return config("integrations.connectors.{$this->key}", []);
    }

    public function driverDefinition(?string $driver = null): array
    {
        return $this->definition()['drivers'][$driver ?? $this->driver] ?? [];
    }

    public function label(): string
    {
        return $this->definition()['label'] ?? Str::headline($this->key);
    }

    /** Current driver's setting, falling back to the field default. */
    public function setting(string $field, mixed $default = null): mixed
    {
        $value = ($this->settings ?? [])[$this->driver][$field] ?? null;

        return $value ?? $this->driverDefinition()['fields'][$field]['default'] ?? $default;
    }

    public function driverSettings(?string $driver = null): array
    {
        return ($this->settings ?? [])[$driver ?? $this->driver] ?? [];
    }

    public function isLive(): bool
    {
        return $this->environment === 'live';
    }

    public function isMock(): bool
    {
        return $this->driver === 'mock';
    }

    public function webhookUrl(string $event = ''): string
    {
        return route('webhooks.receive', array_filter([
            'integration' => $this->key,
            'token'       => $this->webhook_token,
            'event'       => $event !== '' ? $event : null,
        ]));
    }
}
