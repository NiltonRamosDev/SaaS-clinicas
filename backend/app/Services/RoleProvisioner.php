<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Support\RoleCatalog;
use App\Support\TenantContext;

class RoleProvisioner
{
    public function __construct(
        private TenantContext $tenantContext
    ) {}

    /**
     * Garante que todas as permissões do catálogo existam na tabela permissions.
     *
     * @return array<string, Permission>
     */
    public function syncPermissionsCatalog(): array
    {
        $byName = [];

        foreach (RoleCatalog::permissions() as $definition) {
            $permission = Permission::updateOrCreate(
                ['name' => $definition['name']],
                [
                    'label' => $definition['label'],
                    'module' => $definition['module'],
                    'description' => $definition['description'],
                ]
            );

            $byName[$permission->name] = $permission;
        }

        return $byName;
    }

    /**
     * Cria ou atualiza os perfis padrão e suas permissões para uma organização.
     *
     * @return array<string, Role>
     */
    public function seedForOrganization(Organization $organization): array
    {
        $permissionsByName = $this->syncPermissionsCatalog();

        return $this->tenantContext->runForOrganization($organization, function () use ($permissionsByName) {
            $rolesBySlug = [];

            foreach (RoleCatalog::defaultRoles() as $slug => $definition) {
                $role = Role::firstOrCreate(
                    ['slug' => $slug],
                    [
                        'name' => $definition['name'],
                        'description' => $definition['description'],
                        'is_system' => $definition['is_system'],
                        'status' => 'active',
                    ]
                );

                if ($role->wasRecentlyCreated) {
                    $permissionNames = $definition['permissions'] === '*'
                        ? array_keys($permissionsByName)
                        : $definition['permissions'];

                    $permissionIds = array_values(array_filter(array_map(
                        fn (string $name) => $permissionsByName[$name]?->id ?? null,
                        $permissionNames
                    )));

                    $role->syncPermissions($permissionIds);
                }

                $rolesBySlug[$slug] = $role;
            }

            return $rolesBySlug;
        });
    }
}
