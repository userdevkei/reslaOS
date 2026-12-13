<?php

namespace App\Services\Access;

/** Reads permission definitions from config/permissions.php. */
class PermissionRegistry
{
    private ?array $flat = null;

    /** Permission groups available on the current site (modules the tenant has; landlord-only groups on the landlord). */
    public function groups(): array
    {
        $tenancy = app(\App\Tenancy\TenantManager::class);

        return array_filter(config('permissions.groups', []), fn ($g) => $tenancy->groupEnabled($g), ARRAY_FILTER_USE_KEY);
    }

    /** Group of any defined permission, whether or not its module is enabled (null = not a registry permission). */
    public function groupOf(string $ability): ?string
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (config('permissions.groups', []) as $group => $definition) {
                foreach (array_keys($definition['permissions'] ?? []) as $key) {
                    $map[$key] = $group;
                }
            }
        }

        return $map[$ability] ?? null;
    }

    /** @return array<string, array{key:string, group:string, group_label:string, label:string, limit:bool}> */
    public function all(): array
    {
        if ($this->flat !== null) {
            return $this->flat;
        }

        $out = [];
        foreach (config('permissions.groups', []) as $group => $definition) {   // every permission (DB sync); UI uses available()
            foreach ($definition['permissions'] ?? [] as $key => $permission) {
                $permission = is_array($permission) ? $permission : ['label' => $permission];
                $out[$key] = [
                    'key'         => $key,
                    'group'       => $group,
                    'group_label' => $definition['label'] ?? $group,
                    'label'       => $permission['label'] ?? $key,
                    'limit'       => (bool) ($permission['limit'] ?? false),
                ];
            }
        }

        return $this->flat = $out;
    }

    /** Permissions of the modules this site has — what role screens offer and accept. */
    public function available(): array
    {
        $groups = $this->groups();

        return array_filter($this->all(), fn ($p) => isset($groups[$p['group']]));
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    public function keys(): array
    {
        return array_keys($this->all());
    }
}
