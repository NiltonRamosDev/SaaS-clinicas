<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class PatientManagementTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_patient_crud_cpf_mask_stripping_search_pagination_and_org_uniqueness(): void
    {
        $orgA = $this->createOrganizationWithRoles();
        $unitA = $this->createUnitForOrg($orgA);
        $userA = $this->createUserForOrg($orgA, 'receptionist', [$unitA]);

        $orgB = $this->createOrganizationWithRoles();
        $unitB = $this->createUnitForOrg($orgB);
        $userB = $this->createUserForOrg($orgB, 'receptionist', [$unitB]);

        // Cadastro com CPF formatado -> armazena sem pontuação
        $created = $this->actingAs($userA)
            ->postJson('/api/patients', [
                'name' => 'Ana Beatriz Silva',
                'social_name' => 'Bia Silva',
                'cpf' => '529.982.247-25',
                'birth_date' => '1992-05-10',
                'phone' => '(11) 98888-7777',
                'email' => 'ana@paciente.test',
            ])
            ->assertCreated()
            ->assertJsonPath('data.cpf', '52998224725')
            ->assertJsonPath('data.status', 'active');

        $patientId = $created->json('data.id');

        $this->assertDatabaseHasWithoutRls('patients', [
            'id' => $patientId,
            'organization_id' => $orgA->id,
            'cpf' => '52998224725',
        ]);

        // CPF duplicado na mesma organização é rejeitado
        $this->actingAs($userA)
            ->postJson('/api/patients', [
                'name' => 'Outro Paciente',
                'cpf' => '52998224725',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cpf']);

        // Mesmo CPF em organização diferente é permitido
        $this->actingAs($userB)
            ->postJson('/api/patients', [
                'name' => 'Paciente Org B',
                'cpf' => '529.982.247-25',
            ])
            ->assertCreated()
            ->assertJsonPath('data.cpf', '52998224725');

        // CPF inválido é rejeitado
        $this->actingAs($userA)
            ->postJson('/api/patients', [
                'name' => 'CPF Inválido',
                'cpf' => '111.111.111-11',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cpf']);

        // Visualização e atualização
        $this->actingAs($userA)
            ->getJson("/api/patients/{$patientId}")
            ->assertOk()
            ->assertJsonPath('data.social_name', 'Bia Silva');

        $this->actingAs($userA)
            ->putJson("/api/patients/{$patientId}", [
                'name' => 'Ana Beatriz Souza',
                'social_name' => 'Bia Souza',
                'cpf' => '529.982.247-25',
                'status' => 'inactive',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ana Beatriz Souza')
            ->assertJsonPath('data.status', 'inactive');

        // Pesquisa por nome, nome social, CPF formatado e filtro de situação + paginação
        app(TenantContext::class)->runForOrganization($orgA, function () {
            Patient::create([
                'name' => 'Carlos Eduardo',
                'cpf' => '15350946056',
                'status' => 'active',
            ]);
        });

        $this->actingAs($userA)
            ->getJson('/api/patients?q=529.982')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $patientId);

        $this->actingAs($userA)
            ->getJson('/api/patients?q=carlos&status=active&per_page=1&page=1')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('per_page', 1)
            ->assertJsonPath('data.0.name', 'Carlos Eduardo');
    }
}
