<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Specialty;
use App\Models\Unit;
use App\Support\QueryHelper;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ServiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'specialty_id' => ['nullable', 'integer'],
            'unit_id' => ['nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Service::query()->with(['specialty:id,name', 'units:id,name', 'professionals:id,name']);

        if (!empty($validated['q'])) {
            $search = $validated['q'];
            $query->where(function ($builder) use ($search) {
                QueryHelper::whereLikeInsensitive($builder, 'name', $search);
                QueryHelper::orWhereLikeInsensitive($builder, 'code', $search);
            });
        }

        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (!empty($validated['specialty_id'])) {
            $query->where('specialty_id', $validated['specialty_id']);
        }

        if (!empty($validated['unit_id'])) {
            $unitId = (int) $validated['unit_id'];
            $query->whereHas('units', fn ($q) => $q->where('units.id', $unitId));
        }

        if (!empty($validated['professional_id'])) {
            $professionalId = (int) $validated['professional_id'];
            $query->whereHas('professionals', fn ($q) => $q->where('professionals.id', $professionalId));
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

        $service = DB::transaction(function () use ($validated) {
            $service = Service::create(collect($validated)->except(['unit_ids', 'professional_ids'])->all());

            if (array_key_exists('unit_ids', $validated)) {
                $service->syncWithOrganization($service->units(), $validated['unit_ids'] ?? []);
            }

            if (array_key_exists('professional_ids', $validated)) {
                $service->syncWithOrganization($service->professionals(), $validated['professional_ids'] ?? []);
            }

            return $service;
        });

        return response()->json([
            'message' => 'Serviço cadastrado com sucesso.',
            'data' => $service->load(['specialty:id,name', 'units:id,name', 'professionals:id,name']),
        ], 201);
    }

    public function show(int $service): JsonResponse
    {
        $record = Service::with(['specialty:id,name', 'units:id,name', 'professionals:id,name'])
            ->findOrFail($service);

        return response()->json([
            'data' => $record,
        ]);
    }

    public function update(Request $request, int $service, TenantContext $tenantContext): JsonResponse
    {
        $record = Service::findOrFail($service);
        $organizationId = $tenantContext->organization()->id;

        $validated = $this->validatePayload($request, $organizationId, $record->id, true);

        DB::transaction(function () use ($record, $validated) {
            $record->update(collect($validated)->except(['unit_ids', 'professional_ids'])->all());

            if (array_key_exists('unit_ids', $validated)) {
                $record->syncWithOrganization($record->units(), $validated['unit_ids'] ?? []);
            }

            if (array_key_exists('professional_ids', $validated)) {
                $record->syncWithOrganization($record->professionals(), $validated['professional_ids'] ?? []);
            }
        });

        return response()->json([
            'message' => 'Serviço atualizado com sucesso.',
            'data' => $record->fresh()->load(['specialty:id,name', 'units:id,name', 'professionals:id,name']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, int $organizationId, ?int $ignoreId = null, bool $isUpdate = false): array
    {
        $requiredRule = $isUpdate ? ['sometimes', 'required'] : ['required'];

        $codeUnique = Rule::unique('services', 'code')->where('organization_id', $organizationId);
        if ($ignoreId !== null) {
            $codeUnique->ignore($ignoreId);
        }

        $validated = $request->validate([
            'specialty_id' => [
                'nullable',
                'integer',
                Rule::exists('specialties', 'id')->where('organization_id', $organizationId),
            ],
            'name' => [...$requiredRule, 'string', 'max:180'],
            'code' => ['nullable', 'string', 'max:30', $codeUnique],
            'description' => ['nullable', 'string', 'max:255'],
            'duration_minutes' => [...$requiredRule, 'integer', 'min:5', 'max:480'],
            'price' => [...$requiredRule, 'numeric', 'min:0', 'max:999999.99'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => ['integer', Rule::exists('units', 'id')->where('organization_id', $organizationId)],
            'professional_ids' => ['nullable', 'array'],
            'professional_ids.*' => ['integer', Rule::exists('professionals', 'id')->where('organization_id', $organizationId)],
        ]);

        if (!empty($validated['specialty_id'])) {
            Specialty::findOrFail((int) $validated['specialty_id']);
        }

        if (!empty($validated['unit_ids'])) {
            Unit::whereIn('id', $validated['unit_ids'])->count();
        }

        if (!empty($validated['professional_ids'])) {
            Professional::whereIn('id', $validated['professional_ids'])->count();
        }

        return $validated;
    }
}
