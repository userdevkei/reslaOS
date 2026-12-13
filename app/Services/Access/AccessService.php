<?php

namespace App\Services\Access;

use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Single source of truth for "can this user do X?" and for changing role/permission assignments.
 * Platform admins (users.is_platform_admin) bypass all checks (see Gate::before in AppServiceProvider).
 */
class AccessService
{
    private const RANK = ['own' => 1, 'branch' => 2, 'all' => 3];

    public function __construct(private PermissionRegistry $registry) {}

    /** @return array<string, array{scope:string, limit:float|null, currency:string|null}> */
    public function grants(User $user): array
    {
        if ($user->is_platform_admin) {
            return array_fill_keys($this->registry->keys(), ['scope' => 'all', 'limit' => null, 'currency' => null]);
        }

        // X-05 break-glass: every permission for the session's life (not access.review — nobody reviews their own).
        if ($bg = $this->breakGlass($user)) {
            $all = array_fill_keys($this->registry->keys(), ['scope' => 'all', 'limit' => null, 'currency' => null]);
            unset($all['access.review']);

            return $all;
        }

        return $this->roleGrants($user);
    }

    /** What the user's roles grant (no platform-admin or break-glass widening) — used by access reviews (NF-04). */
    public function roleGrants(User $user): array
    {
        // access_version changes whenever the user's roles or those roles' permissions change.
        $cacheKey = 'access:' . $user->getKey() . ':' . (int) $user->access_version;

        return Cache::remember($cacheKey, 600, function () use ($user) {
            $rows = DB::table('user_roles as ur')
                ->join('role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
                ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('ur.user_id', $user->getKey())
                ->where('p.deprecated', false)
                ->where(fn ($q) => $q->whereNull('ur.expires_at')->orWhere('ur.expires_at', '>', now()))
                ->get(['p.key', 'rp.scope', 'rp.limit_amount', 'rp.limit_currency']);

            $out = [];
            foreach ($rows as $row) {
                $grant = $out[$row->key] ?? ['scope' => 'own', 'limit' => 0.0, 'currency' => null];

                // Several roles granting the same permission: widest scope and highest limit win.
                if (self::RANK[$row->scope] > self::RANK[$grant['scope']]) {
                    $grant['scope'] = $row->scope;
                }
                if ($row->limit_amount === null) {
                    $grant['limit'] = null;
                } elseif ($grant['limit'] !== null) {
                    $grant['limit'] = max($grant['limit'], (float) $row->limit_amount);
                }
                $grant['currency'] ??= $row->limit_currency;

                $out[$row->key] = $grant;
            }

            return $out;
        });
    }

    /** Active emergency-access session for this user, memoised for the request. */
    public function breakGlass(User $user): ?\App\Models\BreakGlassSession
    {
        static $memo = [];
        $k = $user->getKey();
        if (! array_key_exists($k, $memo) || ($memo[$k] && ! $memo[$k]->isActive())) {
            $memo[$k] = \App\Models\BreakGlassSession::where('user_id', $k)->whereNull('ended_at')->where('expires_at', '>', now())->latest('started_at')->first();
        }

        return $memo[$k];
    }

    /** @param float|null $amount value being approved/discounted; checked against the role limit */
    public function allows(User $user, string $permission, ?float $amount = null): bool
    {
        $grant = $this->grants($user)[$permission] ?? null;

        if ($grant === null) {
            return false;
        }

        return $amount === null || $grant['limit'] === null || $amount <= $grant['limit'];
    }

    public function heldKeys(User $user): array
    {
        return array_keys($this->grants($user));
    }

    /** Roles the actor may hand out: only those whose permissions the actor holds (no privilege escalation). */
    public function assignableRoleIds(User $actor): array
    {
        if ($actor->is_platform_admin) {
            return Role::query()->pluck('id')->all();
        }

        $held = $this->heldKeys($actor);

        return Role::query()->with('permissions:id,key')->get()
            ->filter(fn (Role $role) => $role->permissions->pluck('key')->diff($held)->isEmpty())
            ->pluck('id')->all();
    }

    /**
     * Replace a role's permissions. Keys the actor doesn't hold are neither added nor removed
     * (pass $actor = null for system sync).
     */
    public function syncRolePermissions(Role $role, array $keys, ?User $actor): void
    {
        DB::transaction(function () use ($role, $keys, $actor) {
            $valid   = $this->registry->keys();
            $keys    = array_values(array_intersect(array_unique($keys), $valid));
            $current = $role->permissions()->pluck('permissions.key')->all();
            // Permissions of modules this tenant doesn't have are not on the form: keep them as they are.
            $hidden  = array_diff($valid, array_keys($this->registry->available()));
            $keys    = array_values(array_unique(array_merge($keys, array_intersect($current, $hidden))));

            if ($actor && ! $actor->is_platform_admin) {
                $held = $this->heldKeys($actor);
                $keys = array_values(array_unique(array_merge(
                    array_intersect($keys, $held),        // what they may change
                    array_diff($current, $held),          // untouchable: keep as is
                )));
            }

            $remove = array_values(array_diff($current, $keys));
            $add    = array_values(array_diff($keys, $current));

            if ($remove === [] && $add === []) {
                return;
            }

            if ($remove !== []) {
                RolePermission::where('role_id', $role->getKey())
                    ->whereIn('permission_id', Permission::whereIn('key', $remove)->pluck('id'))
                    ->delete();
            }

            $ids = Permission::whereIn('key', $add)->pluck('id', 'key');
            foreach ($add as $key) {
                if (! isset($ids[$key])) {
                    throw new RuntimeException("Permission [{$key}] is not in the database. Run: php artisan access:sync");
                }
                RolePermission::create(['role_id' => $role->getKey(), 'permission_id' => $ids[$key], 'scope' => 'all']);
            }

            $role->forceFill(['version' => $role->version + 1, 'updated_by' => $actor?->getKey()])->save();

            sort($current);
            sort($keys);
            audit('role.permissions_updated', "Changed permissions of role {$role->name}", $role,
                ['permissions' => $current],
                ['permissions' => $keys],
                ['added' => $add, 'removed' => $remove],
            );

            $this->bumpRoleHolders($role);
        });
    }

    /**
     * Replace a user's (all-branch) roles. Roles the actor can't assign are neither added nor removed.
     */
    public function syncUserRoles(User $user, array $roleIds, User $actor): void
    {
        DB::transaction(function () use ($user, $roleIds, $actor) {
            $assignable = $this->assignableRoleIds($actor);
            $current    = UserRole::where('user_id', $user->getKey())->whereNull('branch_id')->pluck('role_id')->all();

            $desired = array_values(array_unique(array_merge(
                array_intersect($roleIds, $assignable),
                array_diff($current, $assignable),
            )));

            $remove = array_values(array_diff($current, $desired));
            $add    = array_values(array_diff($desired, $current));

            if ($remove === [] && $add === []) {
                return;
            }

            if ($remove !== []) {
                UserRole::where('user_id', $user->getKey())->whereNull('branch_id')->whereIn('role_id', $remove)->delete();
            }
            foreach ($add as $roleId) {
                UserRole::create(['user_id' => $user->getKey(), 'role_id' => $roleId, 'granted_by' => $actor->getKey()]);
            }

            $names = Role::whereIn('id', array_merge($current, $desired))->pluck('name', 'id');
            $old = array_values(array_map(fn ($id) => $names[$id] ?? $id, $current));
            $new = array_values(array_map(fn ($id) => $names[$id] ?? $id, $desired));
            sort($old);
            sort($new);

            audit('user.roles_updated', "Changed roles of {$user->name}", $user, ['roles' => $old], ['roles' => $new]);

            User::withTrashed()->whereKey($user->getKey())->increment('access_version');
        });
    }

    /**
     * Active users who hold a permission (through any role), optionally above an amount (their limit allows it).
     * Platform admins are included only when nobody else holds it, so they are not flooded with every queue.
     */
    public function usersWithPermission(string $key, ?float $amount = null): \Illuminate\Support\Collection
    {
        $ids = DB::table('user_roles as ur')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.key', $key)
            ->where(fn ($q) => $q->whereNull('ur.expires_at')->orWhere('ur.expires_at', '>', now()))
            ->when($amount !== null, fn ($q) => $q->where(fn ($l) => $l->whereNull('rp.limit_amount')->orWhere('rp.limit_amount', '>=', $amount)))
            ->distinct()->pluck('ur.user_id');

        $users = User::whereIn('id', $ids)->where('is_active', true)->get();

        return $users->isNotEmpty() ? $users : User::where('is_platform_admin', true)->where('is_active', true)->get();
    }

    /** Current ceilings of a role's limit-capable permissions: [key => amount|null]. */
    public function roleLimits(Role $role): array
    {
        return DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $role->getKey())
            ->where('p.supports_limit', true)
            ->pluck('rp.limit_amount', 'p.key')
            ->map(fn ($v) => $v === null ? null : (float) $v)
            ->all();
    }

    /**
     * Set value ceilings (KES) on a role's limit-capable permissions; blank = no ceiling.
     * A non-super actor may only set limits on permissions they hold, and never above their own ceiling.
     */
    public function syncRoleLimits(Role $role, array $limits, ?User $actor): void
    {
        $current = $this->roleLimits($role);
        $mine    = $actor && ! $actor->is_platform_admin ? $this->grants($actor) : null;
        $changes = [];

        foreach ($current as $key => $old) {
            if (! array_key_exists($key, $limits)) {
                continue;
            }
            $raw = $limits[$key];
            $new = $raw === null || $raw === '' ? null : round((float) $raw, 2);

            if ($mine !== null) {
                if (! isset($mine[$key])) {
                    continue;                                       // can't touch what they don't hold
                }
                $own = $mine[$key]['limit'];
                if ($own !== null && ($new === null || $new > $own)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["limits.{$key}" => 'You cannot set a limit above your own (' . number_format($own, 2) . ').']);
                }
            }
            if ($old === $new || ($old !== null && $new !== null && abs($old - $new) < 0.005)) {
                continue;
            }

            DB::table('role_permissions')
                ->where('role_id', $role->getKey())
                ->where('permission_id', Permission::where('key', $key)->value('id'))
                ->update(['limit_amount' => $new, 'limit_currency' => $new === null ? null : 'KES']);
            $changes[$key] = [$old, $new];
        }

        if ($changes) {
            audit('role.permissions_updated', "Changed approval limits of role {$role->name}", $role,
                ['limits' => array_map(fn ($c) => $c[0], $changes)],
                ['limits' => array_map(fn ($c) => $c[1], $changes)],
            );
            $this->bumpRoleHolders($role);
        }
    }

    public function bumpRoleHolders(Role $role): void
    {
        $userIds = UserRole::where('role_id', $role->getKey())->pluck('user_id');

        if ($userIds->isNotEmpty()) {
            User::withTrashed()->whereIn('id', $userIds)->increment('access_version');
        }
    }
}
