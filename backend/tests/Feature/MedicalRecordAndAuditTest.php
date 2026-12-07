<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\Professional;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class MedicalRecordAndAuditTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_medical_record_secrecy_immutability_attachments_and_audit_trail(): void
    {
        Storage::fake('local');

        $org = $this->createOrganizationWithRoles();
        $unit = $this->createUnitForOrg($org, ['name' => 'Unidade Principal']);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);
        $professionalUser = $this->createUserForOrg($org, 'professional', [$unit]);
        $receptionist = $this->createUserForOrg($org, 'receptionist', [$unit]);

        app(TenantContext::class)->setOrganization($org);
        app(TenantContext::class)->setUnit($unit);

        $patient = Patient::create([
            'name' => 'Carlos Eduardo',
            'cpf' => '52998224725',
            'status' => 'active',
        ]);

        $professional = Professional::create([
            'user_id' => $professionalUser->id,
            'name' => 'Dr. Marcos Paulo',
            'council_type' => 'CRM',
            'council_number' => '55443',
            'council_state' => 'RJ',
            'status' => 'active',
        ]);

        // Recepção NÃO pode acessar prontuário (LGPD / Sigilo médico)
        $this->actingAs($receptionist)
            ->getJson("/api/patients/{$patient->id}/medical-records")
            ->assertForbidden();

        $this->actingAs($receptionist)
            ->postJson('/api/medical-records', [
                'unit_id' => $unit->id,
                'patient_id' => $patient->id,
                'professional_id' => $professional->id,
                'chief_complaint' => 'Tentativa indevida',
            ])
            ->assertForbidden();

        // Profissional cria prontuário em rascunho
        $createRes = $this->actingAs($professionalUser)
            ->postJson('/api/medical-records', [
                'unit_id' => $unit->id,
                'patient_id' => $patient->id,
                'professional_id' => $professional->id,
                'chief_complaint' => 'Dor torácica leve',
                'anamnesis' => 'Paciente relata desconforto há 2 dias.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft');
        $recordId = $createRes->json('data.id');

        // Edição em rascunho permitida
        $this->actingAs($professionalUser)
            ->putJson("/api/medical-records/{$recordId}", [
                'clinical_evolution' => 'Exame físico normal.',
                'diagnosis' => 'Mialgia intercostal',
                'icd_code' => 'M79.1',
                'prescriptions' => [
                    ['medication' => 'Dipirona 500mg', 'dosage' => '1 cp 6/6h', 'instructions' => 'Se dor'],
                ],
                'exam_requests' => [
                    ['name' => 'Eletrocardiograma', 'notes' => 'Rotina'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.icd_code', 'M79.1');

        // Upload de anexo privado + sha256 + download
        $file = UploadedFile::fake()->create('ecg-resultado.pdf', 120, 'application/pdf');
        $attachRes = $this->actingAs($professionalUser)
            ->post("/api/medical-records/{$recordId}/attachments", [
                'file' => $file,
                'category' => 'exame',
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $attachmentId = $attachRes->json('data.id');
        $this->assertNotEmpty($attachRes->json('data.sha256'));

        $this->actingAs($professionalUser)
            ->get("/api/medical-records/{$recordId}/attachments/{$attachmentId}/download")
            ->assertOk();

        // Finalização torna o prontuário imutável
        $this->actingAs($professionalUser)
            ->postJson("/api/medical-records/{$recordId}/finalize")
            ->assertOk()
            ->assertJsonPath('data.status', 'finalized');

        // Tentativa de alterar após finalizado retorna 422
        $this->actingAs($professionalUser)
            ->putJson("/api/medical-records/{$recordId}", [
                'diagnosis' => 'Tentativa de alteração posterior',
            ])
            ->assertStatus(422);

        // Tentativa de remover anexo após finalizado retorna 422
        $this->actingAs($professionalUser)
            ->deleteJson("/api/medical-records/{$recordId}/attachments/{$attachmentId}")
            ->assertStatus(422);

        // Profissional comum não acessa trilha de auditoria (apenas admin/owner)
        $this->actingAs($professionalUser)
            ->getJson("/api/medical-records/{$recordId}/audits")
            ->assertForbidden();

        // Admin visualiza trilha completa de auditoria
        $auditRes = $this->actingAs($admin)
            ->getJson("/api/medical-records/{$recordId}/audits")
            ->assertOk();

        $actions = collect($auditRes->json('data'))->pluck('action')->all();
        $this->assertContains('created', $actions);
        $this->assertContains('updated', $actions);
        $this->assertContains('attachment_uploaded', $actions);
        $this->assertContains('attachment_downloaded', $actions);
        $this->assertContains('finalized', $actions);
    }
}
