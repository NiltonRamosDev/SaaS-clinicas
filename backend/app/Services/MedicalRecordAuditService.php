<?php

namespace App\Services;

use App\Models\MedicalRecordAudit;
use Illuminate\Http\Request;

class MedicalRecordAuditService
{
    /**
     * Registra um evento imutável na trilha de auditoria do prontuário.
     *
     * @param array<string, mixed> $metadata
     */
    public function log(
        Request $request,
        string $action,
        ?int $unitId,
        ?int $patientId,
        ?int $medicalRecordId = null,
        array $metadata = []
    ): MedicalRecordAudit {
        return MedicalRecordAudit::create([
            'unit_id' => $unitId,
            'medical_record_id' => $medicalRecordId,
            'patient_id' => $patientId,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'metadata' => $metadata !== [] ? $metadata : null,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500) ?: null,
            'created_at' => now(),
        ]);
    }
}
