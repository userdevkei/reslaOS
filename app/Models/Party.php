<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * FND-02 shared party: one record per real organisation or person, whatever roles it plays (supplier, customer…).
 * Matching keys (phone_norm, email_norm, name_key) are maintained by PartyService; merged parties keep a pointer.
 */
class Party extends Model
{
    use Auditable, HasStringId;

    public const KINDS = ['organization' => 'Organisation', 'person' => 'Person'];

    public const ROLES = [
        'supplier' => 'Supplier',
        'customer' => 'Customer',
        'fleet'    => 'Fleet owner',
        'partner'  => 'Partner',
        'lead'     => 'Lead / prospect',
        'agent'    => 'Sales agent',
        'other'    => 'Other',
    ];

    public const STATUSES = ['active' => ['Active', 'success'], 'inactive' => ['Inactive', ''], 'merged' => ['Merged', 'warning']];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['roles' => 'array'];
    }

    public function contacts(): HasMany { return $this->hasMany(PartyContact::class)->orderByDesc('is_primary')->orderBy('name'); }
    public function suppliers(): HasMany { return $this->hasMany(Supplier::class); }
    public function customers(): HasMany { return $this->hasMany(Customer::class); }
    public function consents(): HasMany { return $this->hasMany(Consent::class)->orderByDesc('captured_at'); }
    public function conversations(): HasMany { return $this->hasMany(Conversation::class); }
    public function mergedInto(): BelongsTo { return $this->belongsTo(self::class, 'merged_into_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles ?? [], true);
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function rolesLabel(): string
    {
        return collect($this->roles ?? [])->map(fn ($r) => self::ROLES[$r] ?? $r)->implode(', ');
    }

    public function getAuditLabel(): string
    {
        return $this->display_name;
    }
}
