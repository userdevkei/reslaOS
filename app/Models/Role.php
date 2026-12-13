<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    use Auditable, HasStringId;

    protected $fillable = ['name', 'description'];

    protected array $auditExclude = ['version', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'version' => 'integer'];
    }

    /** Read-only relation: write through AccessService::syncRolePermissions(). */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')
            ->withPivot(['scope', 'limit_amount', 'limit_currency']);
    }

    /** Read-only relation: write through AccessService::syncUserRoles(). */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_roles')->withPivot(['branch_id', 'expires_at']);
    }
}
