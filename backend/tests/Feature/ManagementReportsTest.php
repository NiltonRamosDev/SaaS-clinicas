<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Room;
use App\Models\Service;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class ManagementReportsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_overview_calculates_patients_appointments_occupancy_and_revenue_correctly(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit1 = $this->createUnitForOrg($org, ['name' => 'Unidade Centro']);
        $unit2 = $this->createUnitForOrg($org, ['name' => 'Unidade Norte']);
        $admin = $this->createUserForOrg($org, 'admin', [$unit1, $unit2]);
        $docUser = $this->createUserForOrg($org, 'professional', [$unit1]);

        app(TenantContext::class)->runForOrganization($org, function () use ($unit1, $unit2, $docUser, $admin) {
            $patient1 = Patient::create(['name' => 'Paciente Um', 'cpf' => '52998224725', 'status' => 'active']);
            $patient2 = Patient::create(['name' => 'Paciente Dois', 'cpf' => '11144477735', 'status' => 'active']);
            Patient::create(['name' => 'Paciente Inativo', 'cpf' => '98765432100', 'status' => 'inactive']);

            $service = Service::create([
                'name'             => 'Consulta Padrão',
                'duration_minutes' => 60,
                'price'            => 200,
                'status'           => 'active',
            ]);
            $service->syncWithOrganization($service->units(), [$unit1->id, $unit2->id]);

            $room1 = Room::create([
                'unit_id'  => $unit1->id,
                'name'     => 'Consultório 1',
                'type'     => 'consultorio',
                'capacity' => 1,
                'status'   => 'active',
            ]);

            $prof = Professional::create([
                'user_id'        => $docUser->id,
                'name'           => 'Dra. Helena',
                'council_type'   => 'CRM',
                'council_number' => '12345',
                'council_state'  => 'SP',
                'status'         => 'active',
            ]);
            $prof->syncWithOrganization($prof->units(), [$unit1->id]);
            $prof->syncWithOrganization($prof->services(), [$service->id]);

            // Segunda-feira 2026-12-07: grade de 08:00 às 12:00 = 240 minutos disponíveis
            $prof->schedules()->create([
                'unit_id'     => $unit1->id,
                'day_of_week' => 1,
                'start_time'  => '08:00',
                'end_time'    => '12:00',
                'status'      => 'active',
            ]);

            // 4 agendamentos na segunda-feira 2026-12-07:
            // 2 concluídos (120 min), 1 cancelado, 1 falta (no_show)
            $apptCompleted1 = Appointment::create([
                'unit_id'          => $unit1->id,
                'patient_id'       => $patient1->id,
                'professional_id'  => $prof->id,
                'service_id'       => $service->id,
                'room_id'          => $room1->id,
                'starts_at'        => '2026-12-07 08:00:00',
                'ends_at'          => '2026-12-07 09:00:00',
                'duration_minutes' => 60,
                'status'           => Appointment::STATUS_COMPLETED,
            ]);

            Appointment::create([
                'unit_id'          => $unit1->id,
                'patient_id'       => $patient2->id,
                'professional_id'  => $prof->id,
                'service_id'       => $service->id,
                'room_id'          => $room1->id,
                'starts_at'        => '2026-12-07 09:00:00',
                'ends_at'          => '2026-12-07 10:00:00',
                'duration_minutes' => 60,
                'status'           => Appointment::STATUS_COMPLETED,
            ]);

            Appointment::create([
                'unit_id'          => $unit1->id,
                'patient_id'       => $patient1->id,
                'professional_id'  => $prof->id,
                'service_id'       => $service->id,
                'room_id'          => $room1->id,
                'starts_at'        => '2026-12-07 10:00:00',
                'ends_at'          => '2026-12-07 11:00:00',
                'duration_minutes' => 60,
                'status'           => Appointment::STATUS_CANCELLED,
            ]);

            Appointment::create([
                'unit_id'          => $unit1->id,
                'patient_id'       => $patient2->id,
                'professional_id'  => $prof->id,
                'service_id'       => $service->id,
                'room_id'          => $room1->id,
                'starts_at'        => '2026-12-07 11:00:00',
                'ends_at'          => '2026-12-07 12:00:00',
                'duration_minutes' => 60,
                'status'           => Appointment::STATUS_NO_SHOW,
            ]);

            // 1 prontuário finalizado no período
            MedicalRecord::create([
                'unit_id'            => $unit1->id,
                'patient_id'         => $patient1->id,
                'professional_id'    => $prof->id,
                'appointment_id'     => $apptCompleted1->id,
                'recorded_at'        => '2026-12-07 08:30:00',
                'status'             => MedicalRecord::STATUS_FINALIZED,
                'chief_complaint'    => 'Avaliação de rotina',
                'created_by_user_id' => $admin->id,
                'finalized_by_user_id' => $admin->id,
                'finalized_at'       => '2026-12-07 08:55:00',
            ]);
        });

        // Receita no período na Unidade 1: R$ 500,00 (2 atendimentos concluídos -> ticket médio R$ 250,00)
        $accountId = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit1->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit1->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Consultas do dia',
                'amount'      => 500.00,
                'due_date'    => '2026-12-07',
            ])->assertCreated()->json('id');

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit1->id])
            ->postJson("/api/financial-accounts/{$accountId}/settle", [
                'amount'  => 500.00,
                'paid_at' => '2026-12-07 12:00:00',
            ])->assertCreated();

        // Consulta consolidada do dia 2026-12-07
        $report = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit1->id])
            ->getJson('/api/reports/overview?start_date=2026-12-07&end_date=2026-12-07&consolidated=1')
            ->assertOk()
            ->json();

        // Pacientes
        $this->assertSame(3, $report['patients']['total']);
        $this->assertSame(2, $report['patients']['active']);
        $this->assertSame(1, $report['patients']['inactive']);
        $this->assertSame(2, $report['patients']['unique_attended_in_period']);

        // Agendamentos, cancelamentos e faltas
        $this->assertSame(4, $report['appointments']['total']);
        $this->assertSame(2, $report['appointments']['by_status']['completed']);
        $this->assertSame(1, $report['appointments']['by_status']['cancelled']);
        $this->assertSame(1, $report['appointments']['by_status']['no_show']);
        $this->assertEquals(25.0, $report['appointments']['cancellation_rate']);
        $this->assertEquals(25.0, $report['appointments']['no_show_rate']);
        $this->assertEquals(50.0, $report['appointments']['completion_rate']);

        // Atendimentos e prontuários
        $this->assertSame(2, $report['attendances']['completed_appointments']);
        $this->assertSame(1, $report['attendances']['medical_records_total']);
        $this->assertSame(1, $report['attendances']['medical_records_finalized']);

        // Ocupação de profissional: 120 min ocupados / 240 min disponíveis = 50%
        $profOcc = $report['occupancy']['professionals'][0];
        $this->assertSame(120, $profOcc['scheduled_minutes']);
        $this->assertSame(240, $profOcc['available_minutes']);
        $this->assertEquals(50.0, $profOcc['occupancy_rate']);
        $this->assertEquals(50.0, $report['occupancy']['overall_professional_occupancy_rate']);

        // Ocupação de sala: 120 min ocupados / 480 min referência (1 dia útil = 8h) = 25%
        $roomOcc = $report['occupancy']['rooms'][0];
        $this->assertSame(120, $roomOcc['occupied_minutes']);
        $this->assertSame(480, $roomOcc['reference_minutes']);
        $this->assertEquals(25.0, $roomOcc['occupancy_rate']);

        // Faturamento e ticket médio
        $this->assertEquals(500.0, $report['revenue']['total_inflow']);
        $this->assertEquals(250.0, $report['revenue']['average_ticket']);

        // Comparativo por unidade (2 unidades da organização)
        $this->assertCount(2, $report['by_unit']);
    }

    public function test_permissions_restrict_occupancy_units_and_revenue_data(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $staff = $this->createUserForOrg($org, 'staff', [$unit]);

        // Staff tem dashboard.view, mas não tem reports.view nem finance.*
        $overview = $this->actingAs($staff)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson('/api/reports/overview')
            ->assertOk()
            ->json();

        // Faturamento deve ser omitido para quem não tem permissão financeira/gerencial
        $this->assertNull($overview['revenue']);

        // Endpoints gerenciais dedicados devem bloquear staff com 403
        $this->actingAs($staff)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson('/api/reports/occupancy')
            ->assertForbidden();

        $this->actingAs($staff)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson('/api/reports/units')
            ->assertForbidden();
    }

    public function test_management_reports_are_strictly_isolated_between_tenants(): void
    {
        $orgA   = $this->createOrganizationWithRoles();
        $unitA  = $this->createUnitForOrg($orgA, ['name' => 'Unidade Org A']);
        $adminA = $this->createUserForOrg($orgA, 'admin', [$unitA]);

        $orgB   = $this->createOrganizationWithRoles();
        $unitB  = $this->createUnitForOrg($orgB, ['name' => 'Unidade Org B']);
        $adminB = $this->createUserForOrg($orgB, 'admin', [$unitB]);

        app(TenantContext::class)->runForOrganization($orgA, function () {
            Patient::create(['name' => 'Paciente Exclusivo A', 'cpf' => '52998224725', 'status' => 'active']);
        });

        $accA = $this->actingAs($adminA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unitA->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Receita Org A',
                'amount'      => 1500.00,
                'due_date'    => now()->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $this->actingAs($adminA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->postJson("/api/financial-accounts/{$accA}/settle", [
                'amount'  => 1500.00,
                'paid_at' => now()->format('Y-m-d H:i:s'),
            ])->assertCreated();

        $reportB = $this->actingAs($adminB)->withHeaders(['X-Unit-Id' => $unitB->id])
            ->getJson('/api/reports/overview?consolidated=1')
            ->assertOk()
            ->json();

        $this->assertSame(0, $reportB['patients']['total']);
        $this->assertEquals(0.0, $reportB['revenue']['total_inflow']);
        $this->assertCount(1, $reportB['by_unit']);
        $this->assertSame('Unidade Org B', $reportB['by_unit'][0]['unit_name']);
    }
}
