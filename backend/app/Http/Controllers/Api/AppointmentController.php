<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Services\AppointmentService;
use App\Services\Notifications\AppointmentNotificationService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    public function __construct(
        private AppointmentService $appointmentService,
        private AppointmentNotificationService $notifications
    ) {}

    public function index(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'unit_id' => ['nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'patient_id' => ['nullable', 'integer'],
            'room_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:30'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $query = Appointment::query()->with([
            'unit:id,name',
            'patient:id,name,social_name,cpf,phone',
            'professional:id,name,council_type,council_number,council_state',
            'service:id,name,duration_minutes,price',
            'room:id,name,type',
        ]);

        $unitId = $validated['unit_id'] ?? ($tenantContext->hasUnit() ? $tenantContext->unit()->id : null);
        if ($unitId !== null) {
            $query->where('unit_id', (int) $unitId);
        }

        if (!empty($validated['professional_id'])) {
            $query->where('professional_id', (int) $validated['professional_id']);
        }

        if (!empty($validated['patient_id'])) {
            $query->where('patient_id', (int) $validated['patient_id']);
        }

        if (!empty($validated['room_id'])) {
            $query->where('room_id', (int) $validated['room_id']);
        }

        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (!empty($validated['start_date'])) {
            $query->where('starts_at', '>=', $validated['start_date'] . ' 00:00:00');
        }

        if (!empty($validated['end_date'])) {
            $query->where('starts_at', '<=', $validated['end_date'] . ' 23:59:59');
        }

        return response()->json(
            $query->orderBy('starts_at')->paginate($validated['per_page'] ?? 50)
        );
    }

    public function availability(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $validated = $request->validate([
            'unit_id' => ['nullable', 'integer'],
            'professional_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'service_id' => ['nullable', 'integer'],
            'room_id' => ['nullable', 'integer'],
        ]);

        $unitId = (int) ($validated['unit_id'] ?? ($tenantContext->hasUnit() ? $tenantContext->unit()->id : 0));
        if ($unitId <= 0) {
            return response()->json(['message' => 'Informe a unidade para consultar disponibilidade.'], 422);
        }

        $result = $this->appointmentService->availability(
            $unitId,
            (int) $validated['professional_id'],
            $validated['date'],
            isset($validated['service_id']) ? (int) $validated['service_id'] : null,
            isset($validated['room_id']) ? (int) $validated['room_id'] : null
        );

        return response()->json(['data' => $result]);
    }

    public function store(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $validated = $request->validate([
            'unit_id' => ['nullable', 'integer'],
            'patient_id' => ['required', 'integer'],
            'professional_id' => ['required', 'integer'],
            'service_id' => ['required', 'integer'],
            'room_id' => ['nullable', 'integer'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (empty($validated['unit_id']) && $tenantContext->hasUnit()) {
            $validated['unit_id'] = $tenantContext->unit()->id;
        }

        if (empty($validated['unit_id'])) {
            return response()->json(['message' => 'A unidade do agendamento é obrigatória.'], 422);
        }

        $appointment = $this->appointmentService->create($validated, $request->user()->id);
        $this->notifications->notify($appointment, NotificationLog::TYPE_CREATED);

        return response()->json([
            'message' => 'Agendamento realizado com sucesso.',
            'data' => $this->loadRelations($appointment),
        ], 201);
    }

    public function show(int $appointment): JsonResponse
    {
        $record = $this->loadRelations(Appointment::findOrFail($appointment));

        return response()->json(['data' => $record]);
    }

    public function update(Request $request, int $appointment): JsonResponse
    {
        $record = Appointment::findOrFail($appointment);

        $validated = $request->validate([
            'unit_id' => ['sometimes', 'required', 'integer'],
            'patient_id' => ['sometimes', 'required', 'integer'],
            'professional_id' => ['sometimes', 'required', 'integer'],
            'service_id' => ['sometimes', 'required', 'integer'],
            'room_id' => ['nullable', 'integer'],
            'starts_at' => ['sometimes', 'required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->appointmentService->update($record, $validated, $request->user()->id);

        return response()->json([
            'message' => 'Agendamento atualizado com sucesso.',
            'data' => $this->loadRelations($updated),
        ]);
    }

    public function reschedule(Request $request, int $appointment): JsonResponse
    {
        $record = Appointment::findOrFail($appointment);

        $validated = $request->validate([
            'unit_id' => ['nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'],
            'room_id' => ['nullable', 'integer'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $newAppointment = $this->appointmentService->reschedule($record, $validated, $request->user()->id);
        $this->notifications->notify($newAppointment, NotificationLog::TYPE_RESCHEDULED);

        return response()->json([
            'message' => 'Agendamento remarcado com sucesso.',
            'data' => $this->loadRelations($newAppointment),
        ], 201);
    }

    public function confirm(Request $request, int $appointment): JsonResponse
    {
        $record = Appointment::findOrFail($appointment);

        if ($record->status !== Appointment::STATUS_SCHEDULED) {
            return response()->json(['message' => 'Apenas agendamentos marcados podem ser confirmados.'], 422);
        }

        $record->update([
            'status' => Appointment::STATUS_CONFIRMED,
            'confirmed_at' => now(),
            'updated_by_user_id' => $request->user()->id,
        ]);
        $this->notifications->notify($record->fresh(), NotificationLog::TYPE_CONFIRMED);

        return response()->json([
            'message' => 'Presença confirmada com sucesso.',
            'data' => $this->loadRelations($record->fresh()),
        ]);
    }

    public function checkIn(Request $request, int $appointment): JsonResponse
    {
        $record = Appointment::findOrFail($appointment);

        if (!in_array($record->status, [Appointment::STATUS_SCHEDULED, Appointment::STATUS_CONFIRMED], true)) {
            return response()->json(['message' => 'Não é possível registrar chegada para este status.'], 422);
        }

        $record->update([
            'status' => Appointment::STATUS_CHECKED_IN,
            'checked_in_at' => now(),
            'confirmed_at' => $record->confirmed_at ?? now(),
            'updated_by_user_id' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'Check-in registrado com sucesso.',
            'data' => $this->loadRelations($record->fresh()),
        ]);
    }

    public function cancel(Request $request, int $appointment): JsonResponse
    {
        $record = Appointment::findOrFail($appointment);

        $validated = $request->validate([
            'cancellation_reason' => ['nullable', 'string', 'max:255'],
        ]);

        if (!in_array($record->status, [
            Appointment::STATUS_SCHEDULED,
            Appointment::STATUS_CONFIRMED,
            Appointment::STATUS_CHECKED_IN,
        ], true)) {
            return response()->json(['message' => 'Este agendamento não pode ser cancelado.'], 422);
        }

        $record->update([
            'status' => Appointment::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancellation_reason' => $validated['cancellation_reason'] ?? null,
            'updated_by_user_id' => $request->user()->id,
        ]);
        $this->notifications->notify($record->fresh(), NotificationLog::TYPE_CANCELLED);

        return response()->json([
            'message' => 'Agendamento cancelado com sucesso.',
            'data' => $this->loadRelations($record->fresh()),
        ]);
    }

    public function noShow(Request $request, int $appointment): JsonResponse
    {
        $record = Appointment::findOrFail($appointment);

        if (!in_array($record->status, [Appointment::STATUS_SCHEDULED, Appointment::STATUS_CONFIRMED], true)) {
            return response()->json(['message' => 'Não é possível registrar falta para este status.'], 422);
        }

        $record->update([
            'status' => Appointment::STATUS_NO_SHOW,
            'updated_by_user_id' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'Falta registrada com sucesso.',
            'data' => $this->loadRelations($record->fresh()),
        ]);
    }

    public function startAttendance(Request $request, int $appointment): JsonResponse
    {
        $record = Appointment::findOrFail($appointment);

        if (!in_array($record->status, [
            Appointment::STATUS_SCHEDULED,
            Appointment::STATUS_CONFIRMED,
            Appointment::STATUS_CHECKED_IN,
        ], true)) {
            return response()->json(['message' => 'Este agendamento não pode iniciar atendimento.'], 422);
        }

        $record->update([
            'status' => Appointment::STATUS_IN_ATTENDANCE,
            'started_at' => $record->started_at ?? now(),
            'updated_by_user_id' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'Atendimento iniciado.',
            'data' => $this->loadRelations($record->fresh()),
        ]);
    }

    public function complete(Request $request, int $appointment): JsonResponse
    {
        $record = Appointment::findOrFail($appointment);

        if ($record->status !== Appointment::STATUS_IN_ATTENDANCE) {
            return response()->json(['message' => 'Apenas atendimentos em andamento podem ser concluídos.'], 422);
        }

        $record->update([
            'status' => Appointment::STATUS_COMPLETED,
            'completed_at' => now(),
            'updated_by_user_id' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'Atendimento concluído.',
            'data' => $this->loadRelations($record->fresh()),
        ]);
    }

    private function loadRelations(Appointment $appointment): Appointment
    {
        return $appointment->load([
            'unit:id,name',
            'patient:id,name,social_name,cpf,phone',
            'professional:id,name,council_type,council_number,council_state',
            'service:id,name,duration_minutes,price',
            'room:id,name,type',
            'medicalRecords:id,appointment_id,status,recorded_at,finalized_at',
        ]);
    }
}
