<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\Patient;
use App\Models\Subscription;
use App\Support\PostgresRls;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class SecurityAndFullRegressionTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_unauthenticated_requests_are_rejected_across_all_modules(): void
    {
        $endpoints = [
            ['GET', '/api/user'],
            ['GET', '/api/organization'],
            ['GET', '/api/units'],
            ['GET', '/api/users'],
            ['GET', '/api/roles'],
            ['GET', '/api/patients'],
            ['GET', '/api/professionals'],
            ['GET', '/api/appointments'],
            ['GET', '/api/financial-accounts'],
            ['GET', '/api/financial-reports/summary'],
            ['GET', '/api/reports/overview'],
            ['GET', '/api/notifications'],
            ['GET', '/api/subscription'],
            ['GET', '/api/platform/overview'],
        ];

        foreach ($endpoints as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
    }

    public function test_privilege_escalation_and_cross_tenant_unit_spoofing_are_blocked(): void
    {
        $orgA  = $this->createOrganizationWithRoles(['name' => 'Clínica Alpha']);
        $unitA = $this->createUnitForOrg($orgA, ['name' => 'Unidade Alpha']);
        $staffA = $this->createUserForOrg($orgA, 'staff', [$unitA]);
        $recepA = $this->createUserForOrg($orgA, 'receptionist', [$unitA]);

        $orgB  = $this->createOrganizationWithRoles(['name' => 'Clínica Beta']);
        $unitB = $this->createUnitForOrg($orgB, ['name' => 'Unidade Beta']);

        // Forjar X-Unit-Id de outra organização deve retornar 403
        $this->actingAs($recepA)
            ->withHeaders(['X-Unit-Id' => $unitB->id])
            ->getJson('/api/patients')
            ->assertForbidden();

        // Recepção não pode acessar prontuários nem painel do fornecedor nem gestão de usuários
        $patientId = $this->actingAs($recepA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->postJson('/api/patients', [
                'name' => 'Paciente Sigiloso',
                'cpf'  => '52998224725',
            ])->assertCreated()->json('data.id');

        $this->actingAs($recepA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->getJson("/api/patients/{$patientId}/medical-records")
            ->assertForbidden();

        $this->actingAs($recepA)->getJson('/api/users')->assertForbidden();
        $this->actingAs($recepA)->getJson('/api/platform/overview')->assertForbidden();

        // Staff não pode criar contas financeiras, ver ocupação gerencial nem reenviar notificações
        $this->actingAs($staffA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->getJson('/api/reports/occupancy')
            ->assertForbidden();

        $this->actingAs($staffA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->getJson('/api/notifications')
            ->assertForbidden();

        // Payload de /api/user nunca deve vazar password
        $userPayload = $this->actingAs($staffA)->getJson('/api/user')->assertOk()->getContent();
        $this->assertStringNotContainsString('password', $userPayload);
    }

    public function test_end_to_end_journey_spanning_parts_1_2_and_3(): void
    {
        // Parte 1: Organização, Unidade, Perfis e Usuários
        $org        = $this->createOrganizationWithRoles(['name' => 'Clínica E2E Integrada']);
        $unit       = $this->createUnitForOrg($org, ['name' => 'Unidade Paulista']);
        $admin      = $this->createUserForOrg($org, 'admin', [$unit]);
        $recep      = $this->createUserForOrg($org, 'receptionist', [$unit]);
        $doctorUser = $this->createUserForOrg($org, 'professional', [$unit]);
        $superAdmin = $this->createUserForOrg($org, 'owner', [$unit], ['is_super_admin' => true]);

        // Parte 2: Especialidade, Serviço, Sala, Profissional e Grade
        $specId = $this->actingAs($admin)
            ->postJson('/api/specialties', ['name' => 'Cardiologia'])
            ->assertCreated()->json('data.id');

        $serviceId = $this->actingAs($admin)
            ->postJson('/api/services', [
                'specialty_id'     => $specId,
                'name'             => 'Consulta Cardiológica',
                'duration_minutes' => 60,
                'price'            => 350.00,
                'unit_ids'         => [$unit->id],
            ])->assertCreated()->json('data.id');

        $roomId = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/rooms', [
                'unit_id'  => $unit->id,
                'name'     => 'Consultório Cardio 01',
                'type'     => 'consultorio',
                'capacity' => 1,
            ])->assertCreated()->json('data.id');

        $profId = $this->actingAs($admin)
            ->postJson('/api/professionals', [
                'user_id'        => $doctorUser->id,
                'name'           => 'Dra. Beatriz Martins',
                'council_type'   => 'CRM',
                'council_number' => '887766',
                'council_state'  => 'SP',
                'specialty_ids'  => [$specId],
                'service_ids'    => [$serviceId],
                'unit_ids'       => [$unit->id],
            ])->assertCreated()->json('data.id');

        // Grade no dia da semana atual (UTC do ambiente de teste)
        $today = now()->format('Y-m-d');
        $this->actingAs($admin)
            ->putJson("/api/professionals/{$profId}/schedules", [
                'schedules' => [[
                    'unit_id'     => $unit->id,
                    'day_of_week' => now()->dayOfWeek,
                    'start_time'  => '08:00',
                    'end_time'    => '12:00',
                    'status'      => 'active',
                ]],
            ])->assertOk();

        // Paciente + Agendamento + Confirmação (dispara notificação por e-mail)
        $patientId = $this->actingAs($recep)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/patients', [
                'name'                  => 'Carlos Eduardo',
                'cpf'                   => '529.982.247-25',
                'email'                 => 'carlos@paciente.test',
                'phone'                 => '11988887777',
                'accepts_notifications' => true,
            ])->assertCreated()->json('data.id');

        $appointmentId = $this->actingAs($recep)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/appointments', [
                'unit_id'         => $unit->id,
                'patient_id'      => $patientId,
                'professional_id' => $profId,
                'service_id'      => $serviceId,
                'room_id'         => $roomId,
                'starts_at'       => "{$today} 09:00:00",
            ])->assertCreated()->json('data.id');

        $this->actingAs($recep)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/appointments/{$appointmentId}/confirm")
            ->assertOk();

        // Prontuário + Finalização (conclui o agendamento) + Auditoria LGPD
        $recordId = $this->actingAs($doctorUser)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/medical-records', [
                'appointment_id'     => $appointmentId,
                'chief_complaint'    => 'Check-up cardiológico',
                'clinical_evolution' => 'Exame físico normal.',
                'diagnosis'          => 'Sem alterações agudas',
            ])->assertCreated()->json('data.id');

        $this->actingAs($doctorUser)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/medical-records/{$recordId}/finalize")
            ->assertOk();

        // Parte 3 (Financeiro): Conta a receber vinculada ao agendamento + Baixa via PIX
        $pixMethod = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/payment-methods', [
                'name' => 'PIX E2E',
                'type' => 'pix',
            ])->assertCreated()->json();

        $accountId = $this->actingAs($recep)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'        => $unit->id,
                'type'           => 'receivable',
                'category'       => 'Consulta',
                'description'    => 'Consulta Cardiológica - Carlos Eduardo',
                'patient_id'     => $patientId,
                'appointment_id' => $appointmentId,
                'amount'         => 350.00,
                'due_date'       => $today,
            ])->assertCreated()->json('id');

        $this->actingAs($recep)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/financial-accounts/{$accountId}/settle", [
                'amount'            => 350.00,
                'payment_method_id' => $pixMethod['id'],
                'paid_at'           => "{$today} 10:05:00",
            ])->assertCreated();

        // Parte 3 (Notificações): histórico deve registrar criação e confirmação enviadas
        $notifications = $this->actingAs($admin)
            ->getJson("/api/notifications?appointment_id={$appointmentId}")
            ->assertOk()
            ->json('data');
        $this->assertCount(2, $notifications);
        $this->assertSame('sent', $notifications[0]['status']);

        // Parte 3 (Relatórios Gerenciais): reflete atendimento, ocupação (60/240 = 25%) e faturamento (350)
        $report = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson("/api/reports/overview?start_date={$today}&end_date={$today}&consolidated=1")
            ->assertOk()
            ->json();

        $this->assertSame(1, $report['patients']['unique_attended_in_period']);
        $this->assertSame(1, $report['attendances']['completed_appointments']);
        $this->assertSame(1, $report['attendances']['medical_records_finalized']);
        $this->assertEquals(25.0, $report['occupancy']['overall_professional_occupancy_rate']);
        $this->assertEquals(350.0, $report['revenue']['total_inflow']);
        $this->assertEquals(350.0, $report['revenue']['average_ticket']);

        // Parte 3 (Comercial SaaS): suspensão bloqueia operação e reativação restaura
        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')
            ->where('organization_id', $org->id)
            ->firstOrFail());

        $this->actingAs($superAdmin)
            ->postJson("/api/platform/subscriptions/{$sub->id}/suspend", ['reason' => 'Teste E2E'])
            ->assertOk();

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson('/api/financial-accounts')
            ->assertStatus(402);

        $this->actingAs($superAdmin)
            ->postJson("/api/platform/subscriptions/{$sub->id}/reactivate")
            ->assertOk();

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson('/api/financial-accounts')
            ->assertOk();
    }
}
