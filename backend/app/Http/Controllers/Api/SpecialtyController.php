<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Specialty;
use App\Support\QueryHelper;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SpecialtyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Specialty::query()->withCount(['services', 'professionals']);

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

        return response()->json(
            $query->orderBy('name')->paginate($validated['per_page'] ?? 15)
        );
    }

    public function store(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $organizationId = $tenantContext->organization()->id;

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('specialties', 'name')->where('organization_id', $organizationId),
            ],
            'code' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $validated['status'] = $validated['status'] ?? 'active';

        $specialty = Specialty::create($validated);

        return response()->json([
            'message' => 'Especialidade cadastrada com sucesso.',
            'data' => $specialty,
        ], 201);
    }

    public function show(int $specialty): JsonResponse
    {
        $record = Specialty::withCount(['services', 'professionals'])->findOrFail($specialty);

        return response()->json([
            'data' => $record,
        ]);
    }

    public function update(Request $request, int $specialty, TenantContext $tenantContext): JsonResponse
    {
        $record = Specialty::findOrFail($specialty);
        $organizationId = $tenantContext->organization()->id;

        $validated = $request->validate([
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:150',
                Rule::unique('specialties', 'name')
                    ->where('organization_id', $organizationId)
                    ->ignore($record->id),
            ],
            'code' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
        ]);

        $record->update($validated);

        return response()->json([
            'message' => 'Especialidade atualizada com sucesso.',
            'data' => $record->fresh(),
        ]);
    }
}
