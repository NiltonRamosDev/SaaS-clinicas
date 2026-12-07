<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Support\QueryHelper;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoomController extends Controller
{
    public const ROOM_TYPES = [
        'consultorio',
        'exame',
        'procedimento',
        'triagem',
        'cirurgia',
        'telemedicina',
        'outro',
    ];

    public function index(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'unit_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(self::ROOM_TYPES)],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'maintenance'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Room::query()->with('unit:id,name');

        if (!empty($validated['unit_id'])) {
            $query->where('unit_id', $validated['unit_id']);
        } elseif ($tenantContext->hasUnit()) {
            $query->where('unit_id', $tenantContext->unit()->id);
        }

        if (!empty($validated['q'])) {
            $search = $validated['q'];
            $query->where(function ($builder) use ($search) {
                QueryHelper::whereLikeInsensitive($builder, 'name', $search);
                QueryHelper::orWhereLikeInsensitive($builder, 'code', $search);
            });
        }

        if (!empty($validated['type'])) {
            $query->where('type', $validated['type']);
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
            'unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where('organization_id', $organizationId),
            ],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('rooms', 'name')
                    ->where('organization_id', $organizationId)
                    ->where('unit_id', $request->input('unit_id')),
            ],
            'code' => ['nullable', 'string', 'max:30'],
            'type' => ['required', Rule::in(self::ROOM_TYPES)],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'resources' => ['nullable', 'array'],
            'resources.*' => ['string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'maintenance'])],
        ]);

        $validated['status'] = $validated['status'] ?? 'active';

        $room = Room::create($validated);

        return response()->json([
            'message' => 'Sala cadastrada com sucesso.',
            'data' => $room->load('unit:id,name'),
        ], 201);
    }

    public function show(int $room): JsonResponse
    {
        $record = Room::with('unit:id,name')->findOrFail($room);

        return response()->json([
            'data' => $record,
        ]);
    }

    public function update(Request $request, int $room, TenantContext $tenantContext): JsonResponse
    {
        $record = Room::findOrFail($room);
        $organizationId = $tenantContext->organization()->id;
        $targetUnitId = (int) ($request->input('unit_id', $record->unit_id));

        $validated = $request->validate([
            'unit_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('units', 'id')->where('organization_id', $organizationId),
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:120',
                Rule::unique('rooms', 'name')
                    ->where('organization_id', $organizationId)
                    ->where('unit_id', $targetUnitId)
                    ->ignore($record->id),
            ],
            'code' => ['nullable', 'string', 'max:30'],
            'type' => ['sometimes', 'required', Rule::in(self::ROOM_TYPES)],
            'capacity' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
            'resources' => ['nullable', 'array'],
            'resources.*' => ['string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive', 'maintenance'])],
        ]);

        $record->update($validated);

        return response()->json([
            'message' => 'Sala atualizada com sucesso.',
            'data' => $record->fresh()->load('unit:id,name'),
        ]);
    }
}
