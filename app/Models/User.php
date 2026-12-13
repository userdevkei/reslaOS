<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * @property string      $id
 * @property string      $first_name
 * @property string|null $middle_name
 * @property string      $last_name
 * @property-read string $name      First + middle + last
 * @property-read string $initials  First + last initial
 */
class User extends Authenticatable
{
    use Auditable, HasFactory, HasStringId, Notifiable, SoftDeletes;

    /** Login bookkeeping is tracked by auth events, not as record changes. */
    protected array $auditExclude = ['last_login_at', 'last_login_ip', 'remember_token', 'access_version'];

    // is_active / is_platform_admin are deliberately not mass-assignable.
    protected $fillable = ['first_name', 'middle_name', 'last_name', 'email', 'phone', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at'     => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
            'is_platform_admin' => 'boolean',
            'access_version'    => 'integer',
        ];
    }

    /** Read-only relation: write through AccessService::syncUserRoles(). */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withPivot(['branch_id', 'expires_at']);
    }

    /** M019: the employee record this login belongs to (if any). */
    public function branches(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'user_branches')->withTimestamps();
    }

    /** Customer portal login: the customer account this user signs in for (null = staff). */
    public function customer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function isCustomerLogin(): bool
    {
        return filled($this->customer_id);
    }

    public function employee(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Employee::class)->withoutGlobalScope(\App\Support\Scope\BranchScope::class);   // own record, whatever branch
    }

    /* ---------- Virtual attributes ---------- */

    protected function name(): Attribute
    {
        return Attribute::get(fn () => trim(implode(' ', array_filter([
            $this->first_name, $this->middle_name, $this->last_name,
        ]))));
    }

    protected function initials(): Attribute
    {
        return Attribute::get(fn () => Str::upper(
            Str::substr((string) $this->first_name, 0, 1) . Str::substr((string) $this->last_name, 0, 1)
        ) ?: '?');
    }

    /* ---------- Normalisation ---------- */

    protected function firstName(): Attribute
    {
        return Attribute::set(fn (?string $value) => self::cleanName($value));
    }

    protected function middleName(): Attribute
    {
        return Attribute::set(fn (?string $value) => self::cleanName($value) ?: null);
    }

    protected function lastName(): Attribute
    {
        return Attribute::set(fn (?string $value) => self::cleanName($value));
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value === null ? null : Str::lower(trim($value)));
    }

    private static function cleanName(?string $value): ?string
    {
        return $value === null ? null : trim(preg_replace('/\s+/u', ' ', $value));
    }
}
