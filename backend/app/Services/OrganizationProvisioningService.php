<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;

class OrganizationProvisioningService
{
    public function __construct(
        private RoleProvisioner $roleProvisioner
    ) {}

    /**
     * Cria uma nova organização e provisiona seus perfis padrão.
     */
    public function create(array $attributes): Organization
    {
        return DB::transaction(function () use ($attributes) {
            $organization = Organization::create($attributes);
            $this->roleProvisioner->seedForOrganization($organization);

            return $organization;
        });
    }
}
