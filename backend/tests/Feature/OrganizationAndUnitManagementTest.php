<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class OrganizationAndUnitManagementTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_owner_can_view_and_update_own_organization_with_document_mask_stripping(): void
    {
        $org = $this->createOrganizationWithRoles(['name' => 'Clínica Original']);
        $unit = $this->createUnitForOrg($org);
        $owner = $this->createUserForOrg($org, 'owner', [$unit]);

        $this->actingAs($owner)
            ->getJson('/api/organization')
            ->assertOk()
            ->assertJsonPath('data.name', 'Clínica Original')
            ->assertJsonPath('data.units_count', 1);

        $this->actingAs($owner)
            ->putJson('/api/organization', [
                'name' => 'Clínica Renovada',
                'legal_name' => 'Clínica Renovada LTDA',
                'slug' => 'clinica-renovada',
                'document' => '11.222.333/0001-81',
                'email' => 'contato@renovada.test',
                'phone' => '(11) 3333-4444',
                'status' => 'inactive', // Deve ser ignorado para evitar autodesativação do tenant
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Clínica Renovada')
            ->assertJsonPath('data.document', '11222333000181')
            ->assertJsonPath('data.status', 'active');

        $this->actingAs($owner)
            ->putJson('/api/organization', [
                'name' => 'Clínica Inválida',
                'slug' => 'clinica-invalida',
                'document' => '11.222.333/0001-00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['document']);
    }

    public function test_super_admin_can_create_organization_and_provision_default_roles(): void
    {
        $org = $this->createOrganizationWithRoles();
        $superAdmin = $this->createUserForOrg($org, 'owner', [], ['is_super_admin' => true]);

        $response = $this->actingAs($superAdmin)
            ->postJson('/api/organizations', [
                'name' => 'Clínica Nova Era',
                'document' => '11.222.333/0001-81',
            ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'clinica-nova-era');

        $newOrgId = $response->json('data.id');
        $this->assertDatabaseHasWithoutRls('roles', [
            'organization_id' => $newOrgId,
            'slug' => 'owner',
        ]);
    }

    public function test_units_crud_search_uniqueness_and_user_sync(): void
    {
        $orgA = $this->createOrganizationWithRoles();
        $unitA1 = $this->createUnitForOrg($orgA, ['name' => 'Unidade Centro', 'code' => 'CENTRO']);
        $ownerA = $this->createUserForOrg($orgA, 'owner', [$unitA1]);
        $staffA = $this->createUserForOrg($orgA, 'staff', []);

        $orgB = $this->createOrganizationWithRoles();
        $this->createUnitForOrg($orgB, ['name' => 'Centro B', 'code' => 'CENTRO']);

        // Mesmo código em organização A já existente falha, mas em org B era permitido
        $this->actingAs($ownerA)
            ->postJson('/api/units', [
                'name' => 'Duplicada',
                'code' => 'centro',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);

        // Cadastro com código único na org A e vínculo de usuários
        $created = $this->actingAs($ownerA)
            ->postJson('/api/units', [
                'name' => 'Unidade Zona Sul',
                'code' => 'sul',
                'phone' => '(11) 99999-0000',
                'email' => 'sul@clinica.test',
                'address' => 'Rua das Flores, 100',
                'user_ids' => [$ownerA->id, $staffA->id],
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'SUL');

        $unitId = $created->json('data.id');

        $this->assertDatabaseHasWithoutRls('unit_user', [
            'organization_id' => $orgA->id,
            'unit_id' => $unitId,
            'user_id' => $staffA->id,
        ]);

        // Pesquisa por nome ou código
        $this->actingAs($ownerA)
            ->getJson('/api/units?q=SUL')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $unitId);

        // Atualização e inativação
        $this->actingAs($ownerA)
            ->putJson("/api/units/{$unitId}", [
                'name' => 'Unidade Sul Atualizada',
                'code' => 'SUL',
                'status' => 'inactive',
                'user_ids' => [$ownerA->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseMissing('unit_user', [
            'organization_id' => $orgA->id,
            'unit_id' => $unitId,
            'user_id' => $staffA->id,
        ]);
    }
}
