<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class ClinicalCatalogAndProfessionalsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_specialties_services_rooms_and_professionals_crud_with_tenant_isolation(): void
    {
        $orgA = $this->createOrganizationWithRoles();
        $unitA1 = $this->createUnitForOrg($orgA, ['name' => 'Unidade Centro']);
        $unitA2 = $this->createUnitForOrg($orgA, ['name' => 'Unidade Sul']);
        $adminA = $this->createUserForOrg($orgA, 'admin', [$unitA1, $unitA2]);

        $orgB = $this->createOrganizationWithRoles();
        $unitB = $this->createUnitForOrg($orgB, ['name' => 'Unidade B']);
        $adminB = $this->createUserForOrg($orgB, 'admin', [$unitB]);

        // 1. Especialidade
        $specRes = $this->actingAs($adminA)
            ->postJson('/api/specialties', [
                'name' => 'Cardiologia',
                'code' => 'CARDIO',
            ])
            ->assertCreated();
        $specialtyId = $specRes->json('data.id');

        // 2. Serviço vinculado à especialidade e unidades
        $servRes = $this->actingAs($adminA)
            ->postJson('/api/services', [
                'specialty_id' => $specialtyId,
                'name' => 'Consulta Cardiológica',
                'code' => 'CONS-CARDIO',
                'duration_minutes' => 45,
                'price' => 320.50,
                'unit_ids' => [$unitA1->id, $unitA2->id],
            ])
            ->assertCreated()
            ->assertJsonPath('data.duration_minutes', 45);
        $serviceId = $servRes->json('data.id');

        // 3. Sala por unidade com recursos
        $roomRes = $this->actingAs($adminA)
            ->postJson('/api/rooms', [
                'unit_id' => $unitA1->id,
                'name' => 'Consultório 101',
                'type' => 'consultorio',
                'capacity' => 2,
                'resources' => ['Eletrocardiógrafo', 'Maca elétrica'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.resources.0', 'Eletrocardiógrafo');
        $roomId = $roomRes->json('data.id');

        // 4. Profissional com conselho, especialidades, serviços e múltiplas unidades
        $profRes = $this->actingAs($adminA)
            ->postJson('/api/professionals', [
                'name' => 'Dra. Camila Mendes',
                'cpf' => '529.982.247-25',
                'council_type' => 'CRM',
                'council_number' => '123456',
                'council_state' => 'sp',
                'appointment_interval_minutes' => 30,
                'specialty_ids' => [$specialtyId],
                'service_ids' => [$serviceId],
                'unit_ids' => [$unitA1->id, $unitA2->id],
            ])
            ->assertCreated()
            ->assertJsonPath('data.council_state', 'SP')
            ->assertJsonCount(2, 'data.units');
        $professionalId = $profRes->json('data.id');

        // 5. Grade de horários do profissional
        $this->actingAs($adminA)
            ->putJson("/api/professionals/{$professionalId}/schedules", [
                'schedules' => [
                    [
                        'unit_id' => $unitA1->id,
                        'day_of_week' => 1,
                        'start_time' => '08:00',
                        'end_time' => '12:00',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // 6. Isolamento multi-tenant: Org B não vê nem altera registros da Org A
        $this->actingAs($adminB)->getJson("/api/professionals/{$professionalId}")->assertNotFound();
        $this->actingAs($adminB)->getJson("/api/services/{$serviceId}")->assertNotFound();
        $this->actingAs($adminB)->getJson("/api/rooms/{$roomId}")->assertNotFound();
    }
}
