<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\FinancialTransaction;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\Unit;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class ManagementReportService
{
    public function __construct(
        private FinancialService $financialService
    ) {}

    /**
     * Relatório gerencial completo (por unidade ou consolidado).
     */
    public function overview(array $filters, bool $includeRevenue = true): array
    {
        $startDate = $filters['start_date'] ?? now()->startOfMonth()->format('Y-m-d');
        $endDate = $filters['end_date'] ?? now()->endOfMonth()->format('Y-m-d');
        $unitId = !empty($filters['unit_id']) ? (int) $filters['unit_id'] : null;

        $startAt = $startDate . ' 00:00:00';
        $endAt = $endDate . ' 23:59:59';

        // 1. Pacientes
        $totalPatients = Patient::query()->count();
        $activePatients = Patient::query()->where('status', 'active')->count();
        $newPatients = Patient::query()->whereBetween('created_at', [$startAt, $endAt])->count();

        // 2. Agendamentos no período
        $appointmentsQuery = Appointment::query()
            ->whereBetween('starts_at', [$startAt, $endAt]);
        if ($unitId !== null) {
            $appointmentsQuery->where('unit_id', $unitId);
        }
        $appointments = $appointmentsQuery
            ->with([
                'unit:id,name',
                'patient:id,name,social_name',
                'professional:id,name',
                'service:id,name',
                'room:id,name',
            ])
            ->orderBy('starts_at')
            ->get();

        $totalAppointments = $appointments->count();
        $byStatus = [
            'scheduled' => $appointments->where('status', Appointment::STATUS_SCHEDULED)->count(),
            'confirmed' => $appointments->where('status', Appointment::STATUS_CONFIRMED)->count(),
            'checked_in' => $appointments->where('status', Appointment::STATUS_CHECKED_IN)->count(),
            'in_attendance' => $appointments->where('status', Appointment::STATUS_IN_ATTENDANCE)->count(),
            'completed' => $appointments->where('status', Appointment::STATUS_COMPLETED)->count(),
            'cancelled' => $appointments->where('status', Appointment::STATUS_CANCELLED)->count(),
            'no_show' => $appointments->where('status', Appointment::STATUS_NO_SHOW)->count(),
            'rescheduled' => $appointments->where('status', Appointment::STATUS_RESCHEDULED)->count(),
        ];

        $uniqueAttendedPatients = $appointments
            ->where('status', Appointment::STATUS_COMPLETED)
            ->pluck('patient_id')
            ->unique()
            ->count();

        $cancellationRate = $totalAppointments > 0
            ? round(($byStatus['cancelled'] / $totalAppointments) * 100, 2)
            : 0.0;
        $noShowRate = $totalAppointments > 0
            ? round(($byStatus['no_show'] / $totalAppointments) * 100, 2)
            : 0.0;
        $completionRate = $totalAppointments > 0
            ? round(($byStatus['completed'] / $totalAppointments) * 100, 2)
            : 0.0;

        // 3. Atendimentos e prontuários no período
        $recordsQuery = MedicalRecord::query()
            ->whereBetween('recorded_at', [$startAt, $endAt]);
        if ($unitId !== null) {
            $recordsQuery->where('unit_id', $unitId);
        }
        $recordsTotal = (clone $recordsQuery)->count();
        $recordsFinalized = (clone $recordsQuery)->where('status', MedicalRecord::STATUS_FINALIZED)->count();
        $recordsDraft = max(0, $recordsTotal - $recordsFinalized);

        // 4. Ocupação de profissionais e salas
        $occupancy = $this->occupancyReport([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'unit_id' => $unitId,
        ], $appointments);

        // 5. Faturamento (opcional conforme permissão)
        $revenue = null;
        if ($includeRevenue) {
            $finSummary = $this->financialService->summaryReport([
                'start_date' => $startDate,
                'end_date' => $endDate,
                'unit_id' => $unitId,
            ]);
            $inflow = (float) $finSummary['totals']['total_inflow'];
            $averageTicket = $byStatus['completed'] > 0
                ? round($inflow / $byStatus['completed'], 2)
                : 0.0;

            $revenue = [
                'total_inflow' => $inflow,
                'total_inflow_net' => (float) $finSummary['totals']['total_inflow_net'],
                'total_fees' => (float) $finSummary['totals']['total_fees'],
                'total_outflow' => (float) $finSummary['totals']['total_outflow'],
                'net_cash_flow' => (float) $finSummary['totals']['net_cash_flow'],
                'pending_receivable' => (float) $finSummary['totals']['pending_receivable'],
                'overdue_receivable' => (float) $finSummary['totals']['overdue_receivable'],
                'average_ticket' => $averageTicket,
            ];
        }

        // 6. Indicadores comparativos por unidade
        $byUnit = $this->unitsComparison([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'unit_id' => $unitId,
        ], $includeRevenue);

        // 7. Profissionais ativos e próximos agendamentos (útil para o Dashboard)
        $activeProfessionalsQuery = Professional::query()->where('status', 'active');
        if ($unitId !== null) {
            $activeProfessionalsQuery->whereHas('units', fn ($q) => $q->where('units.id', $unitId));
        }
        $activeProfessionalsCount = $activeProfessionalsQuery->count();

        $upcomingAppointments = $appointments
            ->whereIn('status', [
                Appointment::STATUS_SCHEDULED,
                Appointment::STATUS_CONFIRMED,
                Appointment::STATUS_CHECKED_IN,
                Appointment::STATUS_IN_ATTENDANCE,
            ])
            ->take(10)
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'starts_at' => $a->starts_at?->toIso8601String(),
                'time' => $a->starts_at?->format('H:i'),
                'date' => $a->starts_at?->format('Y-m-d'),
                'status' => $a->status,
                'unit_name' => $a->unit?->name,
                'patient_name' => $a->patient?->social_name ?: $a->patient?->name,
                'professional_name' => $a->professional?->name,
                'service_name' => $a->service?->name,
                'room_name' => $a->room?->name,
            ])
            ->values();

        return [
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'unit_id' => $unitId,
                'consolidated' => $unitId === null,
            ],
            'patients' => [
                'total' => $totalPatients,
                'active' => $activePatients,
                'inactive' => max(0, $totalPatients - $activePatients),
                'new_in_period' => $newPatients,
                'unique_attended_in_period' => $uniqueAttendedPatients,
            ],
            'appointments' => [
                'total' => $totalAppointments,
                'by_status' => $byStatus,
                'awaiting_confirmation' => $byStatus['scheduled'],
                'cancellation_rate' => $cancellationRate,
                'no_show_rate' => $noShowRate,
                'completion_rate' => $completionRate,
            ],
            'attendances' => [
                'completed_appointments' => $byStatus['completed'],
                'medical_records_total' => $recordsTotal,
                'medical_records_finalized' => $recordsFinalized,
                'medical_records_draft' => $recordsDraft,
                'active_professionals' => $activeProfessionalsCount,
            ],
            'occupancy' => $occupancy,
            'revenue' => $revenue,
            'by_unit' => $byUnit,
            'upcoming_appointments' => $upcomingAppointments,
        ];
    }

    /**
     * Ocupação de profissionais (com base nas grades semanais) e salas.
     */
    public function occupancyReport(array $filters, $preloadedAppointments = null): array
    {
        $startDate = $filters['start_date'] ?? now()->startOfMonth()->format('Y-m-d');
        $endDate = $filters['end_date'] ?? now()->endOfMonth()->format('Y-m-d');
        $unitId = !empty($filters['unit_id']) ? (int) $filters['unit_id'] : null;

        $appointments = $preloadedAppointments;
        if ($appointments === null) {
            $query = Appointment::query()
                ->whereBetween('starts_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
            if ($unitId !== null) {
                $query->where('unit_id', $unitId);
            }
            $appointments = $query->get();
        }

        // Contagem de ocorrências de cada dia da semana (0=Dom..6=Sáb) no período
        $dayOfWeekCounts = array_fill(0, 7, 0);
        $businessDays = 0;
        foreach (CarbonPeriod::create($startDate, $endDate) as $day) {
            $dow = (int) $day->dayOfWeek;
            $dayOfWeekCounts[$dow]++;
            if ($dow >= 1 && $dow <= 5) {
                $businessDays++;
            }
        }
        $roomReferenceMinutes = max(1, $businessDays) * 8 * 60; // 8h/dia útil como referência operacional

        // Profissionais
        $professionalsQuery = Professional::query()->where('status', 'active')->orderBy('name');
        if ($unitId !== null) {
            $professionalsQuery->whereHas('units', fn ($q) => $q->where('units.id', $unitId));
        }
        $professionals = $professionalsQuery->get(['id', 'name', 'council_type', 'council_number', 'council_state']);

        $schedulesQuery = ProfessionalSchedule::query()->where('status', 'active');
        if ($unitId !== null) {
            $schedulesQuery->where('unit_id', $unitId);
        }
        $schedulesByProf = $schedulesQuery->get()->groupBy('professional_id');

        $occupiedStatuses = [
            Appointment::STATUS_SCHEDULED,
            Appointment::STATUS_CONFIRMED,
            Appointment::STATUS_CHECKED_IN,
            Appointment::STATUS_IN_ATTENDANCE,
            Appointment::STATUS_COMPLETED,
        ];

        $professionalMetrics = $professionals->map(function (Professional $prof) use (
            $appointments,
            $schedulesByProf,
            $dayOfWeekCounts,
            $occupiedStatuses
        ) {
            $profAppts = $appointments->where('professional_id', $prof->id);
            $activeAppts = $profAppts->whereIn('status', $occupiedStatuses);
            $scheduledMinutes = (int) $activeAppts->sum('duration_minutes');

            $availableMinutes = 0;
            foreach ($schedulesByProf->get($prof->id, collect()) as $sched) {
                $occurrences = $dayOfWeekCounts[(int) $sched->day_of_week] ?? 0;
                if ($occurrences === 0) {
                    continue;
                }
                $start = Carbon::parse('2000-01-01 ' . $sched->start_time);
                $end = Carbon::parse('2000-01-01 ' . $sched->end_time);
                $slotMinutes = max(0, (int) $start->diffInMinutes($end, false));
                $availableMinutes += $slotMinutes * $occurrences;
            }

            $occupancyRate = $availableMinutes > 0
                ? round(min(100, ($scheduledMinutes / $availableMinutes) * 100), 2)
                : null;

            return [
                'professional_id' => $prof->id,
                'professional_name' => $prof->name,
                'council' => trim("{$prof->council_type} {$prof->council_number}/{$prof->council_state}"),
                'appointments_count' => $profAppts->count(),
                'completed_count' => $profAppts->where('status', Appointment::STATUS_COMPLETED)->count(),
                'cancelled_count' => $profAppts->where('status', Appointment::STATUS_CANCELLED)->count(),
                'no_show_count' => $profAppts->where('status', Appointment::STATUS_NO_SHOW)->count(),
                'scheduled_minutes' => $scheduledMinutes,
                'available_minutes' => $availableMinutes,
                'occupancy_rate' => $occupancyRate,
            ];
        })->values();

        // Salas
        $roomsQuery = Room::query()->with('unit:id,name')->where('status', 'active')->orderBy('name');
        if ($unitId !== null) {
            $roomsQuery->where('unit_id', $unitId);
        }
        $rooms = $roomsQuery->get();

        $roomMetrics = $rooms->map(function (Room $room) use ($appointments, $occupiedStatuses, $roomReferenceMinutes) {
            $roomAppts = $appointments->where('room_id', $room->id);
            $activeAppts = $roomAppts->whereIn('status', $occupiedStatuses);
            $occupiedMinutes = (int) $activeAppts->sum('duration_minutes');

            return [
                'room_id' => $room->id,
                'room_name' => $room->name,
                'room_type' => $room->type,
                'unit_id' => $room->unit_id,
                'unit_name' => $room->unit?->name,
                'appointments_count' => $roomAppts->count(),
                'completed_count' => $roomAppts->where('status', Appointment::STATUS_COMPLETED)->count(),
                'occupied_minutes' => $occupiedMinutes,
                'reference_minutes' => $roomReferenceMinutes,
                'occupancy_rate' => round(min(100, ($occupiedMinutes / $roomReferenceMinutes) * 100), 2),
            ];
        })->values();

        $totalProfScheduled = (int) $professionalMetrics->sum('scheduled_minutes');
        $totalProfAvailable = (int) $professionalMetrics->sum('available_minutes');
        $overallProfOccupancy = $totalProfAvailable > 0
            ? round(min(100, ($totalProfScheduled / $totalProfAvailable) * 100), 2)
            : 0.0;

        $totalRoomOccupied = (int) $roomMetrics->sum('occupied_minutes');
        $totalRoomReference = (int) $roomMetrics->sum('reference_minutes');
        $overallRoomOccupancy = $totalRoomReference > 0
            ? round(min(100, ($totalRoomOccupied / $totalRoomReference) * 100), 2)
            : 0.0;

        return [
            'overall_professional_occupancy_rate' => $overallProfOccupancy,
            'overall_room_occupancy_rate' => $overallRoomOccupancy,
            'professionals' => $professionalMetrics,
            'rooms' => $roomMetrics,
        ];
    }

    /**
     * Indicadores comparativos por unidade da organização.
     */
    public function unitsComparison(array $filters, bool $includeRevenue = true): array
    {
        $startDate = $filters['start_date'] ?? now()->startOfMonth()->format('Y-m-d');
        $endDate = $filters['end_date'] ?? now()->endOfMonth()->format('Y-m-d');
        $unitId = !empty($filters['unit_id']) ? (int) $filters['unit_id'] : null;

        $startAt = $startDate . ' 00:00:00';
        $endAt = $endDate . ' 23:59:59';

        $unitsQuery = Unit::query()->orderBy('name');
        if ($unitId !== null) {
            $unitsQuery->where('id', $unitId);
        }
        $units = $unitsQuery->get(['id', 'name', 'code', 'status']);

        $appointmentsByUnit = Appointment::query()
            ->whereBetween('starts_at', [$startAt, $endAt])
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->get(['id', 'unit_id', 'status'])
            ->groupBy('unit_id');

        $txByUnit = collect();
        if ($includeRevenue) {
            $txByUnit = FinancialTransaction::query()
                ->whereBetween('paid_at', [$startAt, $endAt])
                ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
                ->get(['id', 'unit_id', 'type', 'amount'])
                ->groupBy('unit_id');
        }

        return $units->map(function (Unit $unit) use ($appointmentsByUnit, $txByUnit, $includeRevenue) {
            $appts = $appointmentsByUnit->get($unit->id, collect());
            $total = $appts->count();
            $completed = $appts->where('status', Appointment::STATUS_COMPLETED)->count();
            $cancelled = $appts->where('status', Appointment::STATUS_CANCELLED)->count();
            $noShow = $appts->where('status', Appointment::STATUS_NO_SHOW)->count();

            $row = [
                'unit_id' => $unit->id,
                'unit_name' => $unit->name,
                'unit_code' => $unit->code,
                'status' => $unit->status,
                'appointments_total' => $total,
                'completed' => $completed,
                'cancelled' => $cancelled,
                'no_show' => $noShow,
                'cancellation_rate' => $total > 0 ? round(($cancelled / $total) * 100, 2) : 0.0,
                'no_show_rate' => $total > 0 ? round(($noShow / $total) * 100, 2) : 0.0,
            ];

            if ($includeRevenue) {
                $txs = $txByUnit->get($unit->id, collect());
                $inflow = round((float) $txs->where('type', FinancialTransaction::TYPE_INFLOW)->sum('amount'), 2);
                $outflow = round((float) $txs->where('type', FinancialTransaction::TYPE_OUTFLOW)->sum('amount'), 2);
                $row['inflow'] = $inflow;
                $row['outflow'] = $outflow;
                $row['net_cash_flow'] = round($inflow - $outflow, 2);
            }

            return $row;
        })->values()->all();
    }
}
