<?php

namespace App\Models\Central;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A company on RESLA (central database). */
class Tenant extends Model
{
    use HasStringId;

    protected $connection = 'central';

    protected $guarded = ['id'];

    public const STATUSES = ['provisioning' => ['Provisioning', 'info'], 'active' => ['Active', 'success'], 'suspended' => ['Suspended', 'danger'], 'failed' => ['Setup failed', 'danger']];

    protected function casts(): array
    {
        return ['modules' => 'array', 'is_landlord' => 'boolean', 'suspended_at' => 'datetime'];
    }

    public function domains(): HasMany { return $this->hasMany(TenantDomain::class)->orderByDesc('is_primary')->orderBy('domain'); }
    public function events(): HasMany { return $this->hasMany(TenantEvent::class)->latest('id'); }

    /** Absolute URL on the tenant's primary domain, e.g. url('/login'). */
    public function url(string $path = '/'): ?string
    {
        $d = $this->primaryDomain();

        return $d ? config('tenancy.scheme', 'https') . '://' . $d . '/' . ltrim($path, '/') : null;
    }

    public function primaryDomain(): ?string
    {
        return $this->domains->firstWhere('is_primary', true)?->domain ?? $this->domains->first()?->domain;
    }

    /** Enabled module keys, always including the "always on" ones. The landlord always has everything. */
    public function moduleKeys(): array
    {
        $all = config('tenancy.modules', []);
        if ($this->is_landlord) {
            return array_keys($all);
        }
        $always = array_keys(array_filter($all, fn ($m) => ! empty($m['always'])));

        return array_values(array_unique(array_merge($always, array_intersect((array) $this->modules, array_keys($all)))));
    }

    public function hasModule(string $key): bool
    {
        return in_array($key, $this->moduleKeys(), true);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function filesRoot(): string
    {
        return $this->files_root ?: ($this->is_landlord ? base_path('files') : rtrim(config('tenancy.files_root'), '/\\') . DIRECTORY_SEPARATOR . $this->slug);
    }

    public function log(string $event, array $data = [], ?string $by = null): void
    {
        TenantEvent::create(['tenant_id' => $this->id, 'event' => $event, 'data' => $data ?: null, 'by' => $by]);
    }
}
