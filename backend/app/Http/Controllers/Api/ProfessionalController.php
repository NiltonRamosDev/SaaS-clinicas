<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Rules\ValidCpf;
use App\Support\QueryHelper;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProfessionalController extends Controller
{
    public const COUNCIL_TYPES = ['CRM', 'CRO', 'CRP', 'CREFITO', 'COREN', 'CRN', 'CRF', 'CRFa', 'OUTRO'];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'unit_id' => ['nullable', 'integer'],
            'specialty_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Professional::query()->with([
            'specialties:id,name',
            'services:id,name,duration_minutes,price',
            'units:id,name',
            'user:id,name,email',
        ]);

        if (!empty($validated['q'])) {
            $search = $validated['q'];
            $digits = preg_replace('/\D/', '', $search);

            $query->where(function ($builder) use ($search, $digits) {
                QueryHelper::whereLikeInsensitive($builder, 'name', $search);
                QueryHelper::orWhereLikeInsensitive($builder, 'council_number', $search);

                if ($digits !== '') {
                    $escapedDigits = QueryHelper::escapeLike($digits);
                    $builder->orWhere('cpf', 'LIKE', "%{$escapedDigits}%");
                }
            });
        }

        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (!empty($validated['unit_id'])) {
            $unitId = (int) $validated['unit_id'];
            $query->whereHas('units', fn ($q) => $q->where('units.id', $unitId));
        }

        if (!empty($validated['specialty_id'])) {
            $specialtyId = (int) $validated['specialty_id'];
            $query->whereHas('specialties', fn ($q) => $q->where('specialties.id', $specialtyId));
        }

        if (!empty($validated['service_id'])) {
            $serviceId = (int) $validated['service_id'];
            $query->whereHas('services', fn ($q) => $q->where('services.id', $serviceId));
        }

        return response()->json(
            $query->orderBy('name')->paginate($validated['per_page'] ?? 15)
        );
    }

    public function store(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $organizationId = $tenantContext->organization()->id;
        $validated = $this->validatePayload($request, $organizationId);
        $validated['status'] = $validated['status'] ?? 'active';
        $validated['appointment_interval_minutes'] = $validated['appointment_interval_minutes'] ?? 30;

        $professional = DB::transaction(function () use ($validated) {
            $professional = Professional::create(
                collect($validated)->except(['specialty_ids', 'service_ids', 'unit_ids'])->all()
            );

            $professional->syncWithOrganization($professional->specialties(), $validated['specialty_ids'] ?? []);
            $professional->syncWithOrganization($professional->services(), $validated['service_ids'] ?? []);
            $professional->syncWithOrganization($professional->units(), $validated['unit_ids'] ?? []);

            return $professional;
        });

        return response()->json([
            'message' => 'Profissional cadastrado com sucesso.',
            'data' => $professional->load(['specialties:id,name', 'services:id,name,duration_minutes,price', 'units:id,name', 'user:id,name,email']),
        ], 201);
    }

    public function show(int $professional): JsonResponse
    {
        $record = Professional::with([
            'specialties:id,name',
            'services:id,name,duration_minutes,price',
            'units:id,name',
            'user:id,name,email',
            'schedules.unit:id,name',
        ])->findOrFail($professional);

        return response()->json([
            'data' => $record,
        ]);
    }

    public function update(Request $request, int $professional, TenantContext $tenantContext): JsonResponse
    {
        $record = Professional::findOrFail($professional);
        $organizationId = $tenantContext->organization()->id;

        $validated = $this->validatePayload($request, $organizationId, $record, true);

        DB::transaction(function () use ($record, $validated) {
            $record->update(
                collect($validated)->except(['specialty_ids', 'service_ids', 'unit_ids'])->all()
            );

            if (array_key_exists('specialty_ids', $validated)) {
                $record->syncWithOrganization($record->specialties(), $validated['specialty_ids'] ?? []);
            }

            if (array_key_exists('service_ids', $validated)) {
                $record->syncWithOrganization($record->services(), $validated['service_ids'] ?? []);
            }

            if (array_key_exists('unit_ids', $validated)) {
                $record->syncWithOrganization($record->units(), $validated['unit_ids'] ?? []);
            }
        });

        return response()->json([
            'message' => 'Profissional atualizado com sucesso.',
            'data' => $record->fresh()->load(['specialties:id,name', 'services:id,name,duration_minutes,price', 'units:id,name', 'user:id,name,email']),
        ]);
    }

    public function schedules(int $professional): JsonResponse
    {
        $record = Professional::findOrFail($professional);

        $schedules = $record->schedules()
            ->with('unit:id,name')
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();

        return response()->json([
            'data' => $schedules,
        ]);
    }

    public function syncSchedules(Request $request, int $professional, TenantContext $tenantContext): JsonResponse
    {
        $record = Professional::findOrFail($professional);
        $organizationId = $tenantContext->organization()->id;

        $validated = $request->validate([
            'schedules' => ['required', 'array'],
            'schedules.*.unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where('organization_id', $organizationId),
            ],
            'schedules.*.day_of_week' => ['required', 'integer', 'min:0', 'max:6'],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time' => ['required', 'date_format:H:i'],
            'schedules.*.status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        foreach ($validated['schedules'] as $index => $slot) {
            if ($slot['end_time'] <= $slot['start_time']) {
                return response()->json([
                    'message' => 'O horário final deve ser maior que o horário inicial.',
                    'errors' => [
                        "schedules.{$index}.end_time" => ['O horário final deve ser maior que o horário inicial.'],
                    ],
                ], 422);
            }
        }

        DB::transaction(function () use ($record, $validated) {
            $record->schedules()->delete();

            foreach ($validated['schedules'] as $slot) {
                $record->schedules()->create([
                    'unit_id' => $slot['unit_id'],
                    'day_of_week' => $slot['day_of_week'],
                    'start_time' => $slot['start_time'],
                    'end_time' => $slot['end_time'],
                    'status' => $slot['status'] ?? 'active',
                ]);
            }
        });

        return response()->json([
            'message' => 'Grade de horários atualizada com sucesso.',
            'data' => $record->schedules()->with('unit:id,name')->orderBy('day_of_week')->orderBy('start_time')->get(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(
        Request $request,
        int $organizationId,
        ?Professional $record = null,
        bool $isUpdate = false
    ): array {
        if ($request->filled('cpf')) {
            $request->merge([
                'cpf' => preg_replace('/\D/', '', (string) $request->input('cpf')),
            ]);
        }

        if ($request->filled('council_state')) {
            $request->merge([
                'council_state' => strtoupper(trim((string) $request->input('council_state'))),
            ]);
        }

        $requiredRule = $isUpdate ? ['sometimes', 'required'] : ['required'];

        $cpfUnique = Rule::unique('professionals', 'cpf')->where('organization_id', $organizationId);
        $userUnique = Rule::unique('professionals', 'user_id')->where('organization_id', $organizationId);
        $councilUnique = Rule::unique('professionals', 'council_number')
            ->where('organization_id', $organizationId)
            ->where('council_type', $request->input('council_type', $record?->council_type))
            ->where('council_state', $request->input('council_state', $record?->council_state));

        if ($record !== null) {
            $cpfUnique->ignore($record->id);
            $userUnique->ignore($record->id);
            $councilUnique->ignore($record->id);
        }

        return $request->validate([
            'user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('organization_id', $organizationId),
                $userUnique,
            ],
            'name' => [...$requiredRule, 'string', 'max:255'],
            'cpf' => ['nullable', 'string', 'size:11', new ValidCpf(), $cpfUnique],
            'council_type' => [...$requiredRule, Rule::in(self::COUNCIL_TYPES)],
            'council_number' => [...$requiredRule, 'string', 'max:30', $councilUnique],
            'council_state' => [...$requiredRule, 'string', 'size:2'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'appointment_interval_minutes' => ['nullable', 'integer', 'min:5', 'max:240'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'specialty_ids' => ['nullable', 'array'],
            'specialty_ids.*' => ['integer', Rule::exists('specialties', 'id')->where('organization_id', $organizationId)],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer', Rule::exists('services', 'id')->where('organization_id', $organizationId)],
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => ['integer', Rule::exists('units', 'id')->where('organization_id', $organizationId)],
        ]);
    }
}
