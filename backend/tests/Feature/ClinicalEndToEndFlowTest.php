<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class ClinicalEndToEndFlowTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_complete_clinical_flow_patient_to_medical_record(): void
    {
        $org = $this->createOrganizationWithRoles();
        $unit = $this->createUnitForOrg($org, ['name' => 'Unidade Matriz']);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);
        $receptionist = $this->createUserForOrg($org, 'receptionist', [$unit]);
        $doctorUser = $this->createUserForOrg($org, 'professional', [$unit]);

        // 0. Setup clínico: especialidade, serviço, sala e profissional
        $specId = $this->actingAs($admin)
            ->postJson('/api/specialties', ['name' => 'Clínica Médica'])
            ->assertCreated()
            ->json('data.id');

        $serviceId = $this->actingAs($admin)
            ->postJson('/api/services', [
                'specialty_id' => $specId,
                'name' => 'Consulta Médica',
                'duration_minutes' => 30,
                'price' => 250,
                'unit_ids' => [$unit->id],
            ])
            ->assertCreated()
            ->json('data.id');

        $roomId = $this->actingAs($admin)
            ->postJson('/api/rooms', [
                'unit_id' => $unit->id,
                'name' => 'Consultório 01',
                'type' => 'consultorio',
                'capacity' => 1,
            ])
            ->assertCreated()
            ->json('data.id');

        $professionalId = $this->actingAs($admin)
            ->postJson('/api/professionals', [
                'user_id' => $doctorUser->id,
                'name' => 'Dr. Roberto Alves',
                'council_type' => 'CRM',
                'council_number' => '102030',
                'council_state' => 'SP',
                'specialty_ids' => [$specId],
                'service_ids' => [$serviceId],
                'unit_ids' => [$unit->id],
            ])
            ->assertCreated()
            ->json('data.id');

        // 1. Cadastro do paciente (Recepção)
        $patientId = $this->actingAs($receptionist)
            ->postJson('/api/patients', [
                'name' => 'Fernanda Oliveira',
                'cpf' => '529.982.247-25',
                'birth_date' => '1990-03-15',
                'phone' => '11999998888',
            ])
            ->assertCreated()
            ->json('data.id');

        // 2. Seleção do profissional e Agendamento (Recepção)
        $appointmentId = $this->actingAs($receptionist)
            ->postJson('/api/appointments', [
                'unit_id' => $unit->id,
                'patient_id' => $patientId,
                'professional_id' => $professionalId,
                'service_id' => $serviceId,
                'room_id' => $roomId,
                'starts_at' => '2026-12-10 10:00:00',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($receptionist)
            ->postJson("/api/appointments/{$appointmentId}/confirm")
            ->assertOk();

        // 3. Atendimento e Registro no Prontuário (Médico)
        $recordId = $this->actingAs($doctorUser)
            ->postJson('/api/medical-records', [
                'appointment_id' => $appointmentId,
                'chief_complaint' => 'Cefaleia tensional',
                'anamnesis' => 'Quadro há 3 dias, sem febre.',
                'vital_signs' => ['blood_pressure' => '120/80', 'heart_rate' => '72'],
                'clinical_evolution' => 'Paciente lúcido, orientado, sem déficits focais.',
                'diagnosis' => 'Cefaleia tensional episódica',
                'icd_code' => 'G44.2',
                'prescriptions' => [
                    ['medication' => 'Paracetamol 750mg', 'dosage' => '8/8h', 'instructions' => 'Por 3 dias'],
                ],
            ])
            ->assertCreated()
            ->json('data.id');

        // Agendamento deve estar em atendimento (in_attendance)
        $this->assertDatabaseHasWithoutRls('appointments', [
            'id' => $appointmentId,
            'status' => 'in_attendance',
        ]);

        // 4. Finalização do Prontuário -> conclui o agendamento automaticamente
        $this->actingAs($doctorUser)
            ->postJson("/api/medical-records/{$recordId}/finalize")
            ->assertOk()
            ->assertJsonPath('data.status', 'finalized');

        $this->assertDatabaseHasWithoutRls('appointments', [
            'id' => $appointmentId,
            'status' => 'completed',
        ]);

        // 5. Histórico do paciente e Auditoria
        $this->actingAs($doctorUser)
            ->getJson("/api/patients/{$patientId}/medical-records")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $recordId);

        $this->actingAs($admin)
            ->getJson("/api/patients/{$patientId}/medical-record-audits")
            ->assertOk()
            ->assertJsonFragment(['action' => 'finalized'])
            ->assertJsonFragment(['action' => 'history_viewed']);
    }
}
