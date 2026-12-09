<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Service;
use App\Support\PostgresRls;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    /**
     * Cria organização, unidade, paciente, profissional e um agendamento.
     */
    private function scenario(array $patientData = [], string $startsAt = '+3 hours', string $status = Appointment::STATUS_SCHEDULED): array
    {
        $org  = $this->createOrganizationWithRoles(['name' => 'Clínica Vida']);
        $unit = $this->createUnitForOrg($org, ['name' => 'Unidade Centro']);
        $receptionist = $this->createUserForOrg($org, 'receptionist', [$unit]);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $appointment = app(TenantContext::class)->runForOrganization($org, function () use ($unit, $patientData, $startsAt, $status) {
            $patient = Patient::create(array_merge([
                'name'   => 'Maria Souza',
                'cpf'    => '52998224725',
                'email'  => 'maria@paciente.test',
                'phone'  => '11999998888',
                'status' => 'active',
            ], $patientData));

            $service = Service::create([
                'name' => 'Consulta Clínica', 'duration_minutes' => 30, 'price' => 200, 'status' => 'active',
            ]);

            $prof = Professional::create([
                'name' => 'Dr. Paulo', 'council_type' => 'CRM', 'council_number' => '1234',
                'council_state' => 'SP', 'status' => 'active',
            ]);

            $start = now()->modify($startsAt);

            return Appointment::create([
                'unit_id'          => $unit->id,
                'patient_id'       => $patient->id,
                'professional_id'  => $prof->id,
                'service_id'       => $service->id,
                'starts_at'        => $start,
                'ends_at'          => $start->copy()->addMinutes(30),
                'duration_minutes' => 30,
                'status'           => $status,
            ]);
        });

        return compact('org', 'unit', 'receptionist', 'admin', 'appointment');
    }

    private function logsFor(object $org, string $type): \Illuminate\Support\Collection
    {
        return app(TenantContext::class)->runForOrganization($org, fn () => NotificationLog::query()->where('type', $type)->get());
    }

    public function test_confirming_and_cancelling_send_emails_to_patient(): void
    {
        ['org' => $org, 'unit' => $unit, 'receptionist' => $user, 'appointment' => $appt] = $this->scenario();

        $this->actingAs($user)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/appointments/{$appt->id}/confirm")->assertOk();

        $confirmed = $this->logsFor($org, NotificationLog::TYPE_CONFIRMED);
        $this->assertCount(1, $confirmed);
        $this->assertSame('mail', $confirmed[0]->channel);
        $this->assertSame('sent', $confirmed[0]->status);
        $this->assertSame('maria@paciente.test', $confirmed[0]->recipient);
        $this->assertStringContainsString('confirmada', $confirmed[0]->subject);
        $this->assertStringContainsString('Dr. Paulo', $confirmed[0]->body);
        $this->assertStringContainsString('Clínica Vida', $confirmed[0]->body);

        $this->actingAs($user)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/appointments/{$appt->id}/cancel", ['cancellation_reason' => 'Imprevisto do profissional'])
            ->assertOk();

        $cancelled = $this->logsFor($org, NotificationLog::TYPE_CANCELLED);
        $this->assertCount(1, $cancelled);
        $this->assertSame('sent', $cancelled[0]->status);
        $this->assertStringContainsString('Imprevisto do profissional', $cancelled[0]->body);
    }

    public function test_patient_without_email_or_without_consent_is_skipped_not_sent(): void
    {
        ['org' => $org, 'unit' => $unit, 'receptionist' => $user, 'appointment' => $appt] =
            $this->scenario(['email' => null]);

        $this->actingAs($user)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/appointments/{$appt->id}/confirm")->assertOk();

        $log = $this->logsFor($org, NotificationLog::TYPE_CONFIRMED)->first();
        $this->assertSame('skipped', $log->status);
        $this->assertStringContainsString('sem e-mail', $log->error);

        // Paciente que recusou comunicações (LGPD)
        ['org' => $org2, 'unit' => $unit2, 'receptionist' => $user2, 'appointment' => $appt2] =
            $this->scenario(['accepts_notifications' => false, 'cpf' => '11144477735']);

        $this->actingAs($user2)->withHeaders(['X-Unit-Id' => $unit2->id])
            ->postJson("/api/appointments/{$appt2->id}/confirm")->assertOk();

        $log2 = $this->logsFor($org2, NotificationLog::TYPE_CONFIRMED)->first();
        $this->assertSame('skipped', $log2->status);
        $this->assertStringContainsString('não autorizou', $log2->error);
    }

    public function test_reminder_command_is_idempotent_and_respects_window(): void
    {
        ['org' => $org] = $this->scenario(startsAt: '+3 hours');
        $this->scenario(startsAt: '+3 days'); // fora da janela de 24h (outra organização)

        Artisan::call('notifications:send-reminders');
        Artisan::call('notifications:send-reminders'); // segunda execução não pode duplicar

        $this->assertCount(1, $this->logsFor($org, NotificationLog::TYPE_REMINDER));
        $this->assertSame('sent', $this->logsFor($org, NotificationLog::TYPE_REMINDER)[0]->status);
        $this->assertSame(
            1,
            PostgresRls::withoutRls(fn () => NotificationLog::withoutGlobalScopes()->where('type', NotificationLog::TYPE_REMINDER)->count())
        );
    }

    public function test_cancelled_appointments_do_not_receive_reminders(): void
    {
        ['org' => $org] = $this->scenario(status: Appointment::STATUS_CANCELLED);

        Artisan::call('notifications:send-reminders');

        $this->assertCount(0, $this->logsFor($org, NotificationLog::TYPE_REMINDER));
    }

    public function test_whatsapp_channel_fails_explicitly_without_provider_and_can_be_retried(): void
    {
        config([
            'notifications.channels.whatsapp' => true,
            'notifications.whatsapp.driver'   => 'provedor-inexistente',
        ]);

        ['org' => $org, 'unit' => $unit, 'receptionist' => $recep, 'admin' => $admin, 'appointment' => $appt] = $this->scenario();

        $this->actingAs($recep)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/appointments/{$appt->id}/confirm")->assertOk();

        $logs = $this->logsFor($org, NotificationLog::TYPE_CONFIRMED)->keyBy('channel');
        $this->assertSame('sent', $logs['mail']->status);
        $this->assertSame('failed', $logs['whatsapp']->status);
        $this->assertStringContainsString('não implementado', $logs['whatsapp']->error);
        $this->assertSame('5511999998888', $logs['whatsapp']->recipient);

        // Reenvio com driver de homologação ("log")
        config(['notifications.whatsapp.driver' => 'log']);

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/notifications/{$logs['whatsapp']->id}/retry")
            ->assertOk()
            ->assertJsonPath('status', 'sent')
            ->assertJsonPath('attempts', 2);

        // Notificação já enviada não pode ser reenviada
        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/notifications/{$logs['mail']->id}/retry")
            ->assertUnprocessable();
    }

    public function test_notification_history_requires_permission_and_is_tenant_isolated(): void
    {
        ['unit' => $unitA, 'receptionist' => $recepA, 'admin' => $adminA, 'appointment' => $apptA] = $this->scenario();
        ['unit' => $unitB, 'admin' => $adminB] = $this->scenario(['cpf' => '11144477735']);

        $this->actingAs($recepA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->postJson("/api/appointments/{$apptA->id}/confirm")->assertOk();

        $listA = $this->actingAs($adminA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->getJson('/api/notifications')->assertOk()->json();
        $this->assertCount(1, $listA['data']);
        $this->assertSame(['mail'], $listA['channels_enabled']);

        // Organização B não enxerga os envios da A
        $listB = $this->actingAs($adminB)->withHeaders(['X-Unit-Id' => $unitB->id])
            ->getJson('/api/notifications')->assertOk()->json();
        $this->assertCount(0, $listB['data']);

        // Recepção pode consultar, mas não reenviar
        $this->actingAs($recepA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->getJson('/api/notifications')->assertOk();
        $this->actingAs($recepA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->postJson('/api/notifications/' . $listA['data'][0]['id'] . '/retry')->assertForbidden();

        // Administrador de outra organização recebe 404 ao tentar reenviar registro alheio
        $this->actingAs($adminB)->withHeaders(['X-Unit-Id' => $unitB->id])
            ->postJson('/api/notifications/' . $listA['data'][0]['id'] . '/retry')->assertNotFound();
    }
}
