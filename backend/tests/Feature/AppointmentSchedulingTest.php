<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Room;
use App\Models\Service;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class AppointmentSchedulingTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_scheduling_availability_conflict_prevention_and_lifecycle(): void
    {
        $org = $this->createOrganizationWithRoles();
        $unit = $this->createUnitForOrg($org, ['name' => 'Unidade Central']);
        $receptionist = $this->createUserForOrg($org, 'receptionist', [$unit]);

        app(TenantContext::class)->setOrganization($org);
        app(TenantContext::class)->setUnit($unit);

        $patient1 = Patient::create(['name' => 'Paciente Um', 'cpf' => '52998224725', 'status' => 'active']);
        $patient2 = Patient::create(['name' => 'Paciente Dois', 'cpf' => '11144477735', 'status' => 'active']);

        $service = Service::create([
            'name' => 'Consulta Clínica',
            'duration_minutes' => 30,
            'price' => 200,
            'status' => 'active',
        ]);
        $service->syncWithOrganization($service->units(), [$unit->id]);

        $room = Room::create([
            'unit_id' => $unit->id,
            'name' => 'Sala 01',
            'type' => 'consultorio',
            'capacity' => 1,
            'status' => 'active',
        ]);

        $prof1 = Professional::create([
            'name' => 'Dr. João Silva',
            'council_type' => 'CRM',
            'council_number' => '99887',
            'council_state' => 'SP',
            'status' => 'active',
        ]);
        $prof1->syncWithOrganization($prof1->units(), [$unit->id]);
        $prof1->syncWithOrganization($prof1->services(), [$service->id]);

        $prof2 = Professional::create([
            'name' => 'Dra. Maria Costa',
            'council_type' => 'CRM',
            'council_number' => '77665',
            'council_state' => 'SP',
            'status' => 'active',
        ]);
        $prof2->syncWithOrganization($prof2->units(), [$unit->id]);
        $prof2->syncWithOrganization($prof2->services(), [$service->id]);

        // Grade do prof1 na segunda-feira (2026-12-07 é segunda-feira -> day_of_week = 1)
        $prof1->schedules()->create([
            'unit_id' => $unit->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'status' => 'active',
        ]);

        // Fora da grade (14:00) deve falhar
        $this->actingAs($receptionist)
            ->postJson('/api/appointments', [
                'unit_id' => $unit->id,
                'patient_id' => $patient1->id,
                'professional_id' => $prof1->id,
                'service_id' => $service->id,
                'room_id' => $room->id,
                'starts_at' => '2026-12-07 14:00:00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['starts_at']);

        // Dentro da grade (09:00 - 09:30) deve criar
        $appt1 = $this->actingAs($receptionist)
            ->postJson('/api/appointments', [
                'unit_id' => $unit->id,
                'patient_id' => $patient1->id,
                'professional_id' => $prof1->id,
                'service_id' => $service->id,
                'room_id' => $room->id,
                'starts_at' => '2026-12-07 09:00:00',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'scheduled');
        $appt1Id = $appt1->json('data.id');

        // Conflito de profissional (09:15) deve falhar
        $this->actingAs($receptionist)
            ->postJson('/api/appointments', [
                'unit_id' => $unit->id,
                'patient_id' => $patient2->id,
                'professional_id' => $prof1->id,
                'service_id' => $service->id,
                'starts_at' => '2026-12-07 09:15:00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['starts_at']);

        // Conflito de sala (outro profissional na mesma sala e horário) deve falhar
        $this->actingAs($receptionist)
            ->postJson('/api/appointments', [
                'unit_id' => $unit->id,
                'patient_id' => $patient2->id,
                'professional_id' => $prof2->id,
                'service_id' => $service->id,
                'room_id' => $room->id,
                'starts_at' => '2026-12-07 09:00:00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['room_id']);

        // Consulta de disponibilidade reflete slot ocupado
        $this->actingAs($receptionist)
            ->getJson("/api/appointments/availability?unit_id={$unit->id}&professional_id={$prof1->id}&date=2026-12-07&service_id={$service->id}")
            ->assertOk()
            ->assertJsonFragment(['label' => '09:00', 'available' => false])
            ->assertJsonFragment(['label' => '09:30', 'available' => true]);

        // Confirmação e Check-in
        $this->actingAs($receptionist)
            ->postJson("/api/appointments/{$appt1Id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        $this->actingAs($receptionist)
            ->postJson("/api/appointments/{$appt1Id}/check-in")
            ->assertOk()
            ->assertJsonPath('data.status', 'checked_in');

        // Remarcação preserva histórico
        $rescheduled = $this->actingAs($receptionist)
            ->postJson("/api/appointments/{$appt1Id}/reschedule", [
                'starts_at' => '2026-12-07 10:00:00',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rescheduled_from_id', $appt1Id);

        $this->assertDatabaseHasWithoutRls('appointments', [
            'id' => $appt1Id,
            'status' => Appointment::STATUS_RESCHEDULED,
        ]);

        // Cancelamento do novo agendamento libera o horário
        $newApptId = $rescheduled->json('data.id');
        $this->actingAs($receptionist)
            ->postJson("/api/appointments/{$newApptId}/cancel", [
                'cancellation_reason' => 'Paciente solicitou',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }
}
