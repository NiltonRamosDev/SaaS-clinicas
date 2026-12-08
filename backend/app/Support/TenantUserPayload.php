<?php

namespace App\Support;

use App\Models\User;
use App\Services\SubscriptionService;

final class TenantUserPayload
{
    /**
     * Monta o payload padronizado do usuário autenticado com organização, perfil, permissões e unidades vinculadas.
     *
     * @return array<string, mixed>
     */
    public static function build(User $user): array
    {
        $user->loadMissing('organization:id,name,slug,legal_name,document,email,phone,status');

        $resolve = function () use ($user): array {
            $user->clearPermissionCache();
            $role = $user->resolveRole();
            $permissions = $user->permissionNames();

            $units = $user->units()
                ->withoutGlobalScope('organization')
                ->where('units.organization_id', $user->organization_id)
                ->where('units.status', 'active')
                ->orderBy('units.name')
                ->get(['units.id', 'units.name', 'units.code', 'units.status'])
                ->map(fn ($unit) => [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'code' => $unit->code,
                    'status' => $unit->status,
                ])
                ->values()
                ->all();

            return [$role, $permissions, $units];
        };

        if ($user->organization) {
            [$role, $permissions, $units] = app(TenantContext::class)
                ->runForOrganization($user->organization, $resolve);
        } else {
            [$role, $permissions, $units] = $resolve();
        }

        $subscription = $user->organization
            ? app(SubscriptionService::class)->currentForOrganization($user->organization)
            : null;

        return [
            'id' => $user->id,
            'organization_id' => $user->organization_id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $role?->slug ?? $user->role,
            'role_id' => $role?->id ?? $user->role_id,
            'role_label' => $role?->name ?? ucfirst((string) $user->role),
            'status' => $user->status ?? 'active',
            'is_super_admin' => (bool) $user->is_super_admin,
            'organization' => $user->organization ? [
                'id' => $user->organization->id,
                'name' => $user->organization->name,
                'slug' => $user->organization->slug,
                'legal_name' => $user->organization->legal_name,
                'document' => $user->organization->document,
                'email' => $user->organization->email,
                'phone' => $user->organization->phone,
                'status' => $user->organization->status,
            ] : null,
            'subscription' => $subscription ? [
                'status' => $subscription->status,
                'plan_name' => $subscription->plan?->name,
                'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                'is_blocked' => $subscription->isBlocked(),
                'suspension_reason' => $subscription->suspension_reason,
            ] : null,
            'permissions' => $permissions,
            'units' => $units,
        ];
    }
}
