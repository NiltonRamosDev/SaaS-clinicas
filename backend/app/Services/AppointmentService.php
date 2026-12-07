<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\Service;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentService
{
    /**
     * Cria um novo agendamento validando unidade, vínculos, disponibilidade e conflitos.
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data, int $userId): Appointment
    {
        return DB::transaction(function () use ($data, $userId) {
            [$unit, $patient, $professional, $service, $room, $startsAt, $endsAt, $duration] =
                $this->validateAndResolveContext($data);

            $this->ensureProfessionalAvailability($professional, $unit, $startsAt, $endsAt);
            $this->ensureNoConflicts($professional->id, $room?->id, $startsAt, $endsAt);

            return Appointment::create([
                'unit_id' => $unit->id,
                'patient_id' => $patient->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'room_id' => $room?->id,
                'rescheduled_from_id' => $data['rescheduled_from_id'] ?? null,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'duration_minutes' => $duration,
                'status' => Appointment::STATUS_SCHEDULED,
                'notes' => $data['notes'] ?? null,
                'created_by_user_id' => $userId,
                'updated_by_user_id' => $userId,
            ]);
        });
    }

    /**
     * Atualiza dados ou horário de um agendamento ativo mantendo prevenção de conflitos.
     *
     * @param array<string, mixed> $data
     */
    public function update(Appointment $appointment, array $data, int $userId): Appointment
    {
        if (!in_array($appointment->status, Appointment::ACTIVE_CONFLICT_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => ['Apenas agendamentos ativos podem ser alterados.'],
            ]);
        }

        return DB::transaction(function () use ($appointment, $data, $userId) {
            $merged = [
                'unit_id' => $data['unit_id'] ?? $appointment->unit_id,
                'patient_id' => $data['patient_id'] ?? $appointment->patient_id,
                'professional_id' => $data['professional_id'] ?? $appointment->professional_id,
                'service_id' => $data['service_id'] ?? $appointment->service_id,
                'room_id' => array_key_exists('room_id', $data) ? $data['room_id'] : $appointment->room_id,
                'starts_at' => $data['starts_at'] ?? $appointment->starts_at->toIso8601String(),
                'duration_minutes' => $data['duration_minutes'] ?? $appointment->duration_minutes,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $appointment->notes,
            ];

            [$unit, $patient, $professional, $service, $room, $startsAt, $endsAt, $duration] =
                $this->validateAndResolveContext($merged);

            $this->ensureProfessionalAvailability($professional, $unit, $startsAt, $endsAt);
            $this->ensureNoConflicts($professional->id, $room?->id, $startsAt, $endsAt, $appointment->id);

            $appointment->update([
                'unit_id' => $unit->id,
                'patient_id' => $patient->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'room_id' => $room?->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'duration_minutes' => $duration,
                'notes' => $merged['notes'],
                'updated_by_user_id' => $userId,
            ]);

            return $appointment->fresh();
        });
    }

    /**
     * Remarca um agendamento preservando o histórico do agendamento original.
     *
     * @param array<string, mixed> $data
     */
    public function reschedule(Appointment $original, array $data, int $userId): Appointment
    {
        if (!in_array($original->status, [
            Appointment::STATUS_SCHEDULED,
            Appointment::STATUS_CONFIRMED,
            Appointment::STATUS_CHECKED_IN,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => ['Este agendamento não pode mais ser remarcado.'],
            ]);
        }

        return DB::transaction(function () use ($original, $data, $userId) {
            $payload = [
                'unit_id' => $data['unit_id'] ?? $original->unit_id,
                'patient_id' => $original->patient_id,
                'professional_id' => $data['professional_id'] ?? $original->professional_id,
                'service_id' => $data['service_id'] ?? $original->service_id,
                'room_id' => array_key_exists('room_id', $data) ? $data['room_id'] : $original->room_id,
                'starts_at' => $data['starts_at'],
                'duration_minutes' => $data['duration_minutes'] ?? $original->duration_minutes,
                'notes' => $data['notes'] ?? $original->notes,
                'rescheduled_from_id' => $original->id,
            ];

            [$unit, $patient, $professional, $service, $room, $startsAt, $endsAt, $duration] =
                $this->validateAndResolveContext($payload);

            $this->ensureProfessionalAvailability($professional, $unit, $startsAt, $endsAt);
            $this->ensureNoConflicts($professional->id, $room?->id, $startsAt, $endsAt, $original->id);

            $original->update([
                'status' => Appointment::STATUS_RESCHEDULED,
                'updated_by_user_id' => $userId,
            ]);

            return Appointment::create([
                'unit_id' => $unit->id,
                'patient_id' => $patient->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'room_id' => $room?->id,
                'rescheduled_from_id' => $original->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'duration_minutes' => $duration,
                'status' => Appointment::STATUS_SCHEDULED,
                'notes' => $payload['notes'],
                'created_by_user_id' => $userId,
                'updated_by_user_id' => $userId,
            ]);
        });
    }

    /**
     * Calcula os horários disponíveis e ocupados de um profissional em uma data/unidade.
     *
     * @return array<string, mixed>
     */
    public function availability(
        int $unitId,
        int $professionalId,
        string $date,
        ?int $serviceId = null,
        ?int $roomId = null
    ): array {
        $unit = Unit::where('status', 'active')->findOrFail($unitId);
        $professional = Professional::where('status', 'active')->findOrFail($professionalId);

        $duration = $professional->appointment_interval_minutes ?: 30;
        if ($serviceId !== null) {
            $service = Service::where('status', 'active')->findOrFail($serviceId);
            $duration = $service->duration_minutes;
        }

        $targetDate = CarbonImmutable::parse($date)->startOfDay();
        $dayOfWeek = $targetDate->dayOfWeek;

        $schedules = ProfessionalSchedule::query()
            ->where('professional_id', $professional->id)
            ->where('unit_id', $unit->id)
            ->where('day_of_week', $dayOfWeek)
            ->where('status', 'active')
            ->orderBy('start_time')
            ->get();

        $hasConfiguredUnitSchedules = ProfessionalSchedule::query()
            ->where('professional_id', $professional->id)
            ->where('unit_id', $unit->id)
            ->where('status', 'active')
            ->exists();

        if ($hasConfiguredUnitSchedules && $schedules->isEmpty()) {
            return [
                'date' => $targetDate->toDateString(),
                'duration_minutes' => $duration,
                'slots' => [],
            ];
        }

        $windows = $schedules->isNotEmpty()
            ? $schedules->map(fn ($s) => ['start_time' => $s->start_time, 'end_time' => $s->end_time])->all()
            : [['start_time' => '08:00', 'end_time' => '18:00']];

        $dayStart = $targetDate->startOfDay();
        $dayEnd = $targetDate->endOfDay();

        $busyAppointments = Appointment::query()
            ->whereIn('status', Appointment::ACTIVE_CONFLICT_STATUSES)
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $dayStart)
            ->where(function ($query) use ($professionalId, $roomId) {
                $query->where('professional_id', $professionalId);
                if ($roomId !== null) {
                    $query->orWhere('room_id', $roomId);
                }
            })
            ->get(['id', 'professional_id', 'room_id', 'starts_at', 'ends_at']);

        $stepMinutes = max(5, min($duration, $professional->appointment_interval_minutes ?: $duration));
        $slots = [];

        foreach ($windows as $window) {
            $cursor = CarbonImmutable::parse($targetDate->toDateString() . ' ' . $window['start_time']);
            $windowEnd = CarbonImmutable::parse($targetDate->toDateString() . ' ' . $window['end_time']);

            while ($cursor->addMinutes($duration)->lte($windowEnd)) {
                $slotEnd = $cursor->addMinutes($duration);

                $conflict = $busyAppointments->first(function ($appt) use ($cursor, $slotEnd) {
                    return $appt->starts_at->lt($slotEnd) && $appt->ends_at->gt($cursor);
                });

                $slots[] = [
                    'starts_at' => $cursor->toIso8601String(),
                    'ends_at' => $slotEnd->toIso8601String(),
                    'label' => $cursor->format('H:i'),
                    'available' => $conflict === null,
                    'conflict_reason' => $conflict
                        ? ((int) $conflict->professional_id === $professionalId
                            ? 'Profissional ocupado neste horário'
                            : 'Sala ocupada neste horário')
                        : null,
                ];

                $cursor = $cursor->addMinutes($stepMinutes);
            }
        }

        return [
            'date' => $targetDate->toDateString(),
            'duration_minutes' => $duration,
            'slots' => $slots,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{0: Unit, 1: Patient, 2: Professional, 3: Service, 4: ?Room, 5: CarbonImmutable, 6: CarbonImmutable, 7: int}
     */
    private function validateAndResolveContext(array $data): array
    {
        $unit = Unit::where('status', 'active')->find($data['unit_id']);
        if (!$unit) {
            throw ValidationException::withMessages([
                'unit_id' => ['Unidade inválida ou inativa nesta organização.'],
            ]);
        }

        $patient = Patient::where('status', 'active')->find($data['patient_id']);
        if (!$patient) {
            throw ValidationException::withMessages([
                'patient_id' => ['Paciente inválido ou inativo nesta organização.'],
            ]);
        }

        $professional = Professional::with(['units:id', 'services:id'])
            ->where('status', 'active')
            ->find($data['professional_id']);
        if (!$professional) {
            throw ValidationException::withMessages([
                'professional_id' => ['Profissional inválido ou inativo nesta organização.'],
            ]);
        }

        if ($professional->units->isNotEmpty() && !$professional->units->contains('id', $unit->id)) {
            throw ValidationException::withMessages([
                'professional_id' => ['O profissional selecionado não atende na unidade informada.'],
            ]);
        }

        $service = Service::with('units:id')->where('status', 'active')->find($data['service_id']);
        if (!$service) {
            throw ValidationException::withMessages([
                'service_id' => ['Serviço inválido ou inativo nesta organização.'],
            ]);
        }

        if ($service->units->isNotEmpty() && !$service->units->contains('id', $unit->id)) {
            throw ValidationException::withMessages([
                'service_id' => ['O serviço selecionado não está disponível na unidade informada.'],
            ]);
        }

        if ($professional->services->isNotEmpty() && !$professional->services->contains('id', $service->id)) {
            throw ValidationException::withMessages([
                'service_id' => ['O profissional selecionado não está habilitado para este serviço.'],
            ]);
        }

        $room = null;
        if (!empty($data['room_id'])) {
            $room = Room::where('status', 'active')->find($data['room_id']);
            if (!$room) {
                throw ValidationException::withMessages([
                    'room_id' => ['Sala inválida ou indisponível nesta organização.'],
                ]);
            }

            if ((int) $room->unit_id !== (int) $unit->id) {
                throw ValidationException::withMessages([
                    'room_id' => ['A sala selecionada não pertence à unidade do agendamento.'],
                ]);
            }
        }

        $duration = (int) ($data['duration_minutes'] ?? $service->duration_minutes);
        $startsAt = CarbonImmutable::parse($data['starts_at']);
        $endsAt = $startsAt->addMinutes($duration);

        return [$unit, $patient, $professional, $service, $room, $startsAt, $endsAt, $duration];
    }

    private function ensureProfessionalAvailability(
        Professional $professional,
        Unit $unit,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt
    ): void {
        $hasConfiguredSchedules = ProfessionalSchedule::query()
            ->where('professional_id', $professional->id)
            ->where('unit_id', $unit->id)
            ->where('status', 'active')
            ->exists();

        if (!$hasConfiguredSchedules) {
            return;
        }

        if ($startsAt->toDateString() !== $endsAt->toDateString()) {
            throw ValidationException::withMessages([
                'starts_at' => ['O agendamento não pode ultrapassar a virada do dia.'],
            ]);
        }

        $startHm = $startsAt->format('H:i');
        $endHm = $endsAt->format('H:i');

        $fitsWindow = ProfessionalSchedule::query()
            ->where('professional_id', $professional->id)
            ->where('unit_id', $unit->id)
            ->where('day_of_week', $startsAt->dayOfWeek)
            ->where('status', 'active')
            ->where('start_time', '<=', $startHm)
            ->where('end_time', '>=', $endHm)
            ->exists();

        if (!$fitsWindow) {
            throw ValidationException::withMessages([
                'starts_at' => ['Horário fora da grade de disponibilidade do profissional nesta unidade.'],
            ]);
        }
    }

    private function ensureNoConflicts(
        int $professionalId,
        ?int $roomId,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
        ?int $ignoreAppointmentId = null
    ): void {
        $professionalConflict = Appointment::query()
            ->where('professional_id', $professionalId)
            ->whereIn('status', Appointment::ACTIVE_CONFLICT_STATUSES)
            ->when($ignoreAppointmentId !== null, fn ($q) => $q->where('id', '!=', $ignoreAppointmentId))
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->lockForUpdate()
            ->exists();

        if ($professionalConflict) {
            throw ValidationException::withMessages([
                'starts_at' => ['Conflito de agenda: o profissional já possui agendamento neste horário.'],
            ]);
        }

        if ($roomId !== null) {
            $roomConflict = Appointment::query()
                ->where('room_id', $roomId)
                ->whereIn('status', Appointment::ACTIVE_CONFLICT_STATUSES)
                ->when($ignoreAppointmentId !== null, fn ($q) => $q->where('id', '!=', $ignoreAppointmentId))
                ->where('starts_at', '<', $endsAt)
                ->where('ends_at', '>', $startsAt)
                ->lockForUpdate()
                ->exists();

            if ($roomConflict) {
                throw ValidationException::withMessages([
                    'room_id' => ['Conflito de sala: a sala selecionada já está ocupada neste horário.'],
                ]);
            }
        }
    }
}
