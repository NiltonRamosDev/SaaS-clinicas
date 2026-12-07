<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class RolesAndUsersManagementTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_owner_can_create_and_update_custom_roles_while_owner_role_is_protected(): void
    {
        $org = $this->createOrganizationWithRoles();
        $unit = $this->createUnitForOrg($org);
        $owner = $this->createUserForOrg($org, 'owner', [$unit]);

        $this->actingAs($owner)
            ->getJson('/api/permissions')
            ->assertOk();

        $patientViewId = Permission::where('name', 'patients.view')->value('id');
        $patientCreateId = Permission::where('name', 'patients.create')->value('id');

        $created = $this->actingAs($owner)
            ->postJson('/api/roles', [
                'name' => 'Atendimento Júnior',
                'description' => 'Perfil customizado',
                'permission_ids' => [$patientViewId],
            ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'atendimento-junior');

        $roleId = $created->json('data.id');

        $this->actingAs($owner)
            ->putJson("/api/roles/{$roleId}", [
                'name' => 'Atendimento Pleno',
                'permission_ids' => [$patientViewId, $patientCreateId],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.permissions');

        $ownerRole = Role::withoutGlobalScope('organization')
            ->where('organization_id', $org->id)
            ->where('slug', 'owner')
            ->firstOrFail();

        // Não permite inativar nem remover permissões administrativas do perfil Proprietário
        $this->actingAs($owner)
            ->putJson("/api/roles/{$ownerRole->id}", [
                'name' => 'Proprietário',
                'status' => 'inactive',
                'permission_ids' => [$patientViewId],
            ])
            ->assertStatus(422);

        $this->actingAs($owner)
            ->putJson("/api/roles/{$ownerRole->id}", [
                'name' => 'Proprietário',
                'status' => 'active',
                'permission_ids' => [$patientViewId],
            ])
            ->assertStatus(422);
    }

    public function test_owner_can_manage_users_and_unit_associations_with_safety_guards(): void
    {
        $org = $this->createOrganizationWithRoles();
        $unit1 = $this->createUnitForOrg($org, ['name' => 'Unidade 1']);
        $unit2 = $this->createUnitForOrg($org, ['name' => 'Unidade 2']);
        $owner = $this->createUserForOrg($org, 'owner', [$unit1]);

        $receptionistRole = Role::withoutGlobalScope('organization')
            ->where('organization_id', $org->id)
            ->where('slug', 'receptionist')
            ->firstOrFail();

        $created = $this->actingAs($owner)
            ->postJson('/api/users', [
                'name' => 'Maria Recepção',
                'email' => 'maria@clinica.test',
                'password' => 'senha1234',
                'password_confirmation' => 'senha1234',
                'role_id' => $receptionistRole->id,
                'unit_ids' => [$unit1->id],
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'receptionist')
            ->assertJsonCount(1, 'data.units');

        $mariaId = $created->json('data.id');

        // Atualiza unidades pelo endpoint dedicado
        $this->actingAs($owner)
            ->putJson("/api/users/{$mariaId}/units", [
                'unit_ids' => [$unit1->id, $unit2->id],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.units');

        // Pesquisa usuário
        $this->actingAs($owner)
            ->getJson('/api/users?q=Maria')
            ->assertOk()
            ->assertJsonPath('total', 1);

        // Proprietário não pode inativar a si mesmo nem remover o último proprietário ativo
        $ownerRole = Role::withoutGlobalScope('organization')
            ->where('organization_id', $org->id)
            ->where('slug', 'owner')
            ->firstOrFail();

        $this->actingAs($owner)
            ->putJson("/api/users/{$owner->id}", [
                'name' => $owner->name,
                'email' => $owner->email,
                'role_id' => $ownerRole->id,
                'status' => 'inactive',
            ])
            ->assertStatus(422);

        $this->actingAs($owner)
            ->putJson("/api/users/{$owner->id}", [
                'name' => $owner->name,
                'email' => $owner->email,
                'role_id' => $receptionistRole->id,
                'status' => 'active',
            ])
            ->assertStatus(422);
    }

    public function test_permissions_are_enforced_by_role_on_all_modules(): void
    {
        $org = $this->createOrganizationWithRoles();
        $unit = $this->createUnitForOrg($org);
        $staff = $this->createUserForOrg($org, 'staff', [$unit]);
        $receptionist = $this->createUserForOrg($org, 'receptionist', [$unit]);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $ownerRole = Role::withoutGlobalScope('organization')
            ->where('organization_id', $org->id)
            ->where('slug', 'owner')
            ->firstOrFail();

        // Staff só visualiza pacientes; não cria/edita pacientes e não administra unidades/usuários/perfis/organização
        $this->actingAs($staff)->getJson('/api/patients')->assertOk();
        $this->actingAs($staff)->postJson('/api/patients', [
            'name' => 'Teste',
            'cpf' => '52998224725',
        ])->assertStatus(403);
        $this->actingAs($staff)->getJson('/api/users')->assertStatus(403);
        $this->actingAs($staff)->getJson('/api/roles')->assertStatus(403);
        $this->actingAs($staff)->postJson('/api/units', ['name' => 'Nova'])->assertStatus(403);
        $this->actingAs($staff)->getJson('/api/organization')->assertStatus(403);

        // Recepção gerencia pacientes e visualiza unidades, mas não gerencia usuários/perfis/organização
        $this->actingAs($receptionist)->getJson('/api/units')->assertOk();
        $this->actingAs($receptionist)->postJson('/api/patients', [
            'name' => 'Paciente Recepção',
            'cpf' => '52998224725',
        ])->assertCreated();
        $this->actingAs($receptionist)->getJson('/api/users')->assertStatus(403);
        $this->actingAs($receptionist)->getJson('/api/roles')->assertStatus(403);

        // Admin não pode criar usuário com perfil Proprietário
        $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'Escalação',
            'email' => 'escalacao@clinica.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role_id' => $ownerRole->id,
        ])->assertStatus(403);
    }
}
