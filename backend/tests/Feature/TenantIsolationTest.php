<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\Role;
use App\Models\Unit;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_users_cannot_access_or_manipulate_resources_from_other_organizations(): void
    {
        $orgA = $this->createOrganizationWithRoles(['name' => 'Organização A']);
        $unitA = $this->createUnitForOrg($orgA, ['name' => 'Unidade A']);
        $ownerA = $this->createUserForOrg($orgA, 'owner', [$unitA]);

        $orgB = $this->createOrganizationWithRoles(['name' => 'Organização B']);
        $unitB = $this->createUnitForOrg($orgB, ['name' => 'Unidade B']);
        $ownerB = $this->createUserForOrg($orgB, 'owner', [$unitB]);
        $roleB = Role::withoutGlobalScope('organization')
            ->where('organization_id', $orgB->id)
            ->where('slug', 'staff')
            ->firstOrFail();

        $patientB = app(TenantContext::class)->runForOrganization($orgB, function () {
            return Patient::create([
                'name' => 'Paciente Secreto B',
                'cpf' => '52998224725',
                'status' => 'active',
            ]);
        });

        // Organização: A só vê a própria organização e não acessa B nem cria novas organizações
        $this->actingAs($ownerA)
            ->getJson('/api/organizations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orgA->id);

        $this->actingAs($ownerA)
            ->getJson("/api/organizations/{$orgB->id}")
            ->assertStatus(403);

        $this->actingAs($ownerA)
            ->putJson("/api/organizations/{$orgB->id}", [
                'name' => 'Hackeada',
                'slug' => 'hackeada',
            ])
            ->assertStatus(403);

        $this->actingAs($ownerA)
            ->postJson('/api/organizations', [
                'name' => 'Nova Org Não Autorizada',
                'slug' => 'nova-org',
            ])
            ->assertStatus(403);

        // Unidades: A não visualiza nem edita unidade de B
        $this->actingAs($ownerA)
            ->getJson("/api/units/{$unitB->id}")
            ->assertNotFound();

        $this->actingAs($ownerA)
            ->putJson("/api/units/{$unitB->id}", ['name' => 'Alterada'])
            ->assertNotFound();

        // Perfis: A não visualiza nem edita perfil de B
        $this->actingAs($ownerA)
            ->getJson("/api/roles/{$roleB->id}")
            ->assertNotFound();

        $this->actingAs($ownerA)
            ->putJson("/api/roles/{$roleB->id}", [
                'name' => 'Hack',
                'permission_ids' => [1],
            ])
            ->assertNotFound();

        // Usuários: A não visualiza, edita nem altera unidades de usuário de B
        $this->actingAs($ownerA)
            ->getJson("/api/users/{$ownerB->id}")
            ->assertNotFound();

        $this->actingAs($ownerA)
            ->putJson("/api/users/{$ownerB->id}", [
                'name' => 'Hack',
                'email' => $ownerB->email,
                'role_id' => Role::withoutGlobalScope('organization')->where('organization_id', $orgA->id)->first()->id,
            ])
            ->assertNotFound();

        $this->actingAs($ownerA)
            ->putJson("/api/users/{$ownerB->id}/units", [
                'unit_ids' => [$unitA->id],
            ])
            ->assertNotFound();

        // Tentativa de associar role_id ou unit_ids de B ao criar usuário em A falha na validação
        $roleA = Role::withoutGlobalScope('organization')
            ->where('organization_id', $orgA->id)
            ->where('slug', 'staff')
            ->firstOrFail();

        $this->actingAs($ownerA)
            ->postJson('/api/users', [
                'name' => 'Cruzado',
                'email' => 'cruzado@a.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role_id' => $roleB->id,
                'unit_ids' => [$unitB->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role_id', 'unit_ids.0']);

        // Pacientes: A não visualiza, lista nem edita paciente de B, e mass-assignment de organization_id é ignorado
        $this->actingAs($ownerA)
            ->getJson('/api/patients')
            ->assertOk()
            ->assertJsonPath('total', 0);

        $this->actingAs($ownerA)
            ->getJson("/api/patients/{$patientB->id}")
            ->assertNotFound();

        $this->actingAs($ownerA)
            ->putJson("/api/patients/{$patientB->id}", [
                'name' => 'Hack',
                'cpf' => '52998224725',
            ])
            ->assertNotFound();

        $created = $this->actingAs($ownerA)
            ->postJson('/api/patients', [
                'organization_id' => $orgB->id,
                'name' => 'Paciente A',
                'cpf' => '52998224725',
            ])
            ->assertCreated();

        $this->assertSame($orgA->id, $created->json('data.organization_id'));
    }

    public function test_belongs_to_organization_blocks_queries_and_writes_without_tenant_context(): void
    {
        $org = $this->createOrganizationWithRoles();
        $this->createUnitForOrg($org);

        app(TenantContext::class)->clear();

        $this->assertSame(0, Unit::query()->count());

        $this->expectException(LogicException::class);
        Patient::create([
            'name' => 'Sem Contexto',
            'cpf' => '52998224725',
        ]);
    }
}
