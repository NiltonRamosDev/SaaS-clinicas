<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordAudit;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Unit;
use App\Services\MedicalRecordAuditService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MedicalRecordController extends Controller
{
    public function __construct(
        private MedicalRecordAuditService $auditService
    ) {}

    public function patientHistory(Request $request, int $patient, TenantContext $tenantContext): JsonResponse
    {
        $patientRecord = Patient::findOrFail($patient);

        $records = MedicalRecord::query()
            ->where('patient_id', $patientRecord->id)
            ->with([
                'unit:id,name',
                'professional:id,name,council_type,council_number,council_state',
                'appointment:id,starts_at,ends_at,status,service_id',
                'appointment.service:id,name',
                'attachments',
                'createdBy:id,name',
                'finalizedBy:id,name',
            ])
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->get();

        $this->auditService->log(
            $request,
            'history_viewed',
            $tenantContext->hasUnit() ? $tenantContext->unit()->id : null,
            $patientRecord->id,
            null,
            ['records_count' => $records->count()]
        );

        return response()->json([
            'patient' => $patientRecord,
            'data' => $records,
        ]);
    }

    public function store(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $validated = $request->validate([
            'appointment_id' => ['nullable', 'integer'],
            'unit_id' => ['nullable', 'integer'],
            'patient_id' => ['nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'chief_complaint' => ['nullable', 'string', 'max:500'],
            'anamnesis' => ['nullable', 'string', 'max:10000'],
            'vital_signs' => ['nullable', 'array'],
            'clinical_evolution' => ['nullable', 'string', 'max:20000'],
            'diagnosis' => ['nullable', 'string', 'max:5000'],
            'icd_code' => ['nullable', 'string', 'max:20'],
            'prescriptions' => ['nullable', 'array'],
            'exam_requests' => ['nullable', 'array'],
            'conduct_notes' => ['nullable', 'string', 'max:10000'],
        ]);

        $appointment = null;
        if (!empty($validated['appointment_id'])) {
            $appointment = Appointment::findOrFail((int) $validated['appointment_id']);

            if (
                (!empty($validated['patient_id']) && (int) $validated['patient_id'] !== (int) $appointment->patient_id) ||
                (!empty($validated['unit_id']) && (int) $validated['unit_id'] !== (int) $appointment->unit_id) ||
                (!empty($validated['professional_id']) && (int) $validated['professional_id'] !== (int) $appointment->professional_id)
            ) {
                return response()->json([
                    'message' => 'Os dados informados não correspondem ao agendamento vinculado.',
                ], 422);
            }

            $unitId = (int) $appointment->unit_id;
            $patientId = (int) $appointment->patient_id;
            $professionalId = (int) $appointment->professional_id;
        } else {
            $unitId = (int) ($validated['unit_id'] ?? ($tenantContext->hasUnit() ? $tenantContext->unit()->id : 0));
            $patientId = (int) ($validated['patient_id'] ?? 0);
            $professionalId = (int) ($validated['professional_id'] ?? 0);

            if ($unitId <= 0 || $patientId <= 0 || $professionalId <= 0) {
                return response()->json([
                    'message' => 'Informe unidade, paciente e profissional (ou vincule a um agendamento).',
                ], 422);
            }

            Unit::where('status', 'active')->findOrFail($unitId);
            Patient::findOrFail($patientId);
            Professional::where('status', 'active')->findOrFail($professionalId);
        }

        $record = DB::transaction(function () use ($request, $validated, $appointment, $unitId, $patientId, $professionalId) {
            if ($appointment && in_array($appointment->status, [
                Appointment::STATUS_SCHEDULED,
                Appointment::STATUS_CONFIRMED,
                Appointment::STATUS_CHECKED_IN,
            ], true)) {
                $appointment->update([
                    'status' => Appointment::STATUS_IN_ATTENDANCE,
                    'started_at' => $appointment->started_at ?? now(),
                    'updated_by_user_id' => $request->user()->id,
                ]);
            }

            $record = MedicalRecord::create([
                'unit_id' => $unitId,
                'patient_id' => $patientId,
                'professional_id' => $professionalId,
                'appointment_id' => $appointment?->id,
                'recorded_at' => now(),
                'status' => MedicalRecord::STATUS_DRAFT,
                'chief_complaint' => $validated['chief_complaint'] ?? null,
                'anamnesis' => $validated['anamnesis'] ?? null,
                'vital_signs' => $validated['vital_signs'] ?? null,
                'clinical_evolution' => $validated['clinical_evolution'] ?? null,
                'diagnosis' => $validated['diagnosis'] ?? null,
                'icd_code' => $validated['icd_code'] ?? null,
                'prescriptions' => $validated['prescriptions'] ?? null,
                'exam_requests' => $validated['exam_requests'] ?? null,
                'conduct_notes' => $validated['conduct_notes'] ?? null,
                'created_by_user_id' => $request->user()->id,
                'updated_by_user_id' => $request->user()->id,
            ]);

            $this->auditService->log(
                $request,
                'created',
                $record->unit_id,
                $record->patient_id,
                $record->id,
                ['appointment_id' => $record->appointment_id]
            );

            return $record;
        });

        return response()->json([
            'message' => 'Registro de prontuário iniciado em rascunho.',
            'data' => $this->loadRecord($record),
        ], 201);
    }

    public function show(Request $request, int $medicalRecord): JsonResponse
    {
        $record = $this->loadRecord(MedicalRecord::findOrFail($medicalRecord));

        $this->auditService->log(
            $request,
            'viewed',
            $record->unit_id,
            $record->patient_id,
            $record->id
        );

        return response()->json([
            'data' => $record,
        ]);
    }

    public function update(Request $request, int $medicalRecord): JsonResponse
    {
        $record = MedicalRecord::findOrFail($medicalRecord);

        if ($record->isFinalized()) {
            return response()->json([
                'message' => 'Prontuário já finalizado não pode ser alterado.',
            ], 422);
        }

        $validated = $request->validate([
            'chief_complaint' => ['nullable', 'string', 'max:500'],
            'anamnesis' => ['nullable', 'string', 'max:10000'],
            'vital_signs' => ['nullable', 'array'],
            'clinical_evolution' => ['nullable', 'string', 'max:20000'],
            'diagnosis' => ['nullable', 'string', 'max:5000'],
            'icd_code' => ['nullable', 'string', 'max:20'],
            'prescriptions' => ['nullable', 'array'],
            'exam_requests' => ['nullable', 'array'],
            'conduct_notes' => ['nullable', 'string', 'max:10000'],
        ]);

        $changedFields = array_keys($validated);

        DB::transaction(function () use ($request, $record, $validated, $changedFields) {
            $record->update([
                ...$validated,
                'updated_by_user_id' => $request->user()->id,
            ]);

            $this->auditService->log(
                $request,
                'updated',
                $record->unit_id,
                $record->patient_id,
                $record->id,
                ['changed_fields' => $changedFields]
            );
        });

        return response()->json([
            'message' => 'Prontuário atualizado com sucesso.',
            'data' => $this->loadRecord($record->fresh()),
        ]);
    }

    public function finalize(Request $request, int $medicalRecord): JsonResponse
    {
        $record = MedicalRecord::with('appointment')->findOrFail($medicalRecord);

        if ($record->isFinalized()) {
            return response()->json([
                'message' => 'Prontuário já está finalizado.',
            ], 422);
        }

        DB::transaction(function () use ($request, $record) {
            $now = now();

            $record->update([
                'status' => MedicalRecord::STATUS_FINALIZED,
                'finalized_by_user_id' => $request->user()->id,
                'finalized_at' => $now,
                'updated_by_user_id' => $request->user()->id,
            ]);

            if ($record->appointment && in_array($record->appointment->status, [
                Appointment::STATUS_SCHEDULED,
                Appointment::STATUS_CONFIRMED,
                Appointment::STATUS_CHECKED_IN,
                Appointment::STATUS_IN_ATTENDANCE,
            ], true)) {
                $record->appointment->update([
                    'status' => Appointment::STATUS_COMPLETED,
                    'started_at' => $record->appointment->started_at ?? $now,
                    'completed_at' => $now,
                    'updated_by_user_id' => $request->user()->id,
                ]);
            }

            $this->auditService->log(
                $request,
                'finalized',
                $record->unit_id,
                $record->patient_id,
                $record->id,
                ['appointment_id' => $record->appointment_id]
            );
        });

        return response()->json([
            'message' => 'Prontuário finalizado e assinado com sucesso.',
            'data' => $this->loadRecord($record->fresh()),
        ]);
    }

    public function audits(int $medicalRecord): JsonResponse
    {
        $record = MedicalRecord::findOrFail($medicalRecord);

        $logs = MedicalRecordAudit::query()
            ->where('medical_record_id', $record->id)
            ->with(['user:id,name,email', 'unit:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $logs,
        ]);
    }

    public function patientAudits(int $patient): JsonResponse
    {
        $patientRecord = Patient::findOrFail($patient);

        $logs = MedicalRecordAudit::query()
            ->where('patient_id', $patientRecord->id)
            ->with(['user:id,name,email', 'unit:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50);

        return response()->json($logs);
    }

    private function loadRecord(MedicalRecord $record): MedicalRecord
    {
        return $record->load([
            'unit:id,name',
            'patient:id,name,social_name,cpf,birth_date,phone',
            'professional:id,name,council_type,council_number,council_state',
            'appointment:id,starts_at,ends_at,status,service_id',
            'appointment.service:id,name',
            'attachments',
            'createdBy:id,name',
            'updatedBy:id,name',
            'finalizedBy:id,name',
        ]);
    }
}
