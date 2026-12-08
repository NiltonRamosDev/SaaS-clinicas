<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;

class OrganizationProvisioningService
{
    public function __construct(
        private RoleProvisioner $roleProvisioner,
        private SubscriptionService $subscriptionService
    ) {}

    /**
     * Cria uma nova organização, provisiona seus perfis padrão e inicia a assinatura de teste.
     */
    public function create(array $attributes): Organization
    {
        return DB::transaction(function () use ($attributes) {
            $organization = Organization::create($attributes);
            $this->roleProvisioner->seedForOrganization($organization);
            $this->subscriptionService->provisionTrialForOrganization($organization);

            return $organization;
        });
    }
}
