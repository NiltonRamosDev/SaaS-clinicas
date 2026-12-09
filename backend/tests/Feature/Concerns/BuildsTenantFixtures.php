<?php

namespace Tests\Feature\Concerns;

use App\Models\Organization;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\OrganizationProvisioningService;
use App\Support\PostgresRls;
use App\Support\TenantContext;
use Illuminate\Support\Str;

trait BuildsTenantFixtures
{
    protected function createOrganizationWithRoles(array $overrides = []): Organization
    {
        $name = $overrides['name'] ?? 'Clínica ' . Str::random(6);

        return app(OrganizationProvisioningService::class)->create(array_merge([
            'name' => $name,
            'slug' => Str::slug($name) . '-' . Str::lower(Str::random(4)),
            'status' => 'active',
        ], $overrides));
    }

    protected function createUnitForOrg(Organization $organization, array $overrides = []): Unit
    {
        return app(TenantContext::class)->runForOrganization($organization, function () use ($overrides) {
            return Unit::create(array_merge([
                'name' => 'Unidade ' . Str::random(5),
                'code' => strtoupper(Str::random(6)),
                'status' => 'active',
            ], $overrides));
        });
    }

    protected function createUserForOrg(
        Organization $organization,
        string $roleSlug = 'owner',
        array $units = [],
        array $overrides = []
    ): User {
        return app(TenantContext::class)->runForOrganization($organization, function () use (
            $organization,
            $roleSlug,
            $units,
            $overrides
        ) {
            $role = Role::query()
                ->where('organization_id', $organization->id)
                ->where('slug', $roleSlug)
                ->firstOrFail();

            $isSuperAdmin = $overrides['is_super_admin'] ?? false;
            unset($overrides['is_super_admin']);

            $user = User::create(array_merge([
                'organization_id' => $organization->id,
                'name' => 'Usuário ' . Str::random(5),
                'email' => Str::lower(Str::random(8)) . '@clinica.test',
                'password' => 'password123',
                'role' => $role->slug,
                'role_id' => $role->id,
                'status' => 'active',
            ], $overrides));

            if ($isSuperAdmin) {
                $user->is_super_admin = true;
                $user->save();
            }

            if ($units !== []) {
                $unitIds = array_map(fn ($unit) => $unit instanceof Unit ? $unit->id : (int) $unit, $units);
                $user->syncUnits($unitIds);
            }

            return $user;
        });
    }

    protected function findRoleForOrg(Organization $organization, string $slug): Role
    {
        return app(TenantContext::class)->runForOrganization($organization, function () use ($organization, $slug) {
            return Role::query()
                ->where('organization_id', $organization->id)
                ->where('slug', $slug)
                ->firstOrFail();
        });
    }

    protected function assertDatabaseHasWithoutRls(string $table, array $data): void
    {
        PostgresRls::withoutRls(fn () => $this->assertDatabaseHas($table, $data));
    }
}
