<?php

namespace App\Services\Access;

use App\Models\Permission;
use App\Models\Role;

/** Mirrors config/permissions.php into the database and refreshes the locked system roles. */
class AccessSync
{
    public function __construct(private PermissionRegistry $registry, private AccessService $access) {}

    public function run(): array
    {
        $all = $this->registry->all();

        $newKeys = array_diff(array_keys($all), Permission::pluck('key')->all());

        foreach ($all as $key => $permission) {
            Permission::updateOrCreate(['key' => $key], [
                'group'          => $permission['group'],
                'label'          => $permission['label'],
                'supports_limit' => $permission['limit'],
                'deprecated'     => false,
            ]);
        }

        $deprecated = Permission::whereNotIn('key', array_keys($all))->where('deprecated', false)->update(['deprecated' => true]);

        $roles = 0;
        foreach (config('permissions.system_roles', []) as $name => $definition) {
            $role = Role::firstOrNew(['name' => $name]);
            $role->description = $definition['description'] ?? null;
            $role->is_system   = true;
            $role->save();

            $keys = ($definition['permissions'] ?? []) === '*' ? array_keys($all) : (array) $definition['permissions'];
            $this->access->syncRolePermissions($role, $keys, null);
            $roles++;
        }

        // Patch 24: branch scope arrived. Custom roles keep seeing every branch until an administrator narrows them,
        // so the upgrade itself takes nobody's access away. Runs once — when data.all_branches is first registered.
        if (in_array('data.all_branches', $newKeys, true)) {
            foreach (Role::where('is_system', false)->get() as $custom) {
                $keys = $custom->permissions()->pluck('key')->push('data.all_branches')->unique()->all();
                $this->access->syncRolePermissions($custom, $keys, null);
            }
        }

        return ['permissions' => count($all), 'deprecated' => $deprecated, 'system_roles' => $roles];
    }
}
