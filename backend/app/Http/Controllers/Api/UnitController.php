<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexUnitRequest;
use App\Http\Requests\StoreUnitRequest;
use App\Http\Requests\UpdateUnitRequest;
use App\Models\Unit;
use App\Services\SubscriptionService;
use App\Support\QueryHelper;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class UnitController extends Controller
{
    public function __construct(
        private TenantContext $tenantContext,
        private SubscriptionService $subscriptionService
    ) {}

    public function index(IndexUnitRequest $request): JsonResponse
    {
        $query = Unit::query()->withCount('users');

        $search = $request->validated('q');
        if ($search !== null && $search !== '') {
            $query->where(function ($builder) use ($search) {
                QueryHelper::whereLikeInsensitive($builder, 'name', $search);
                QueryHelper::orWhereLikeInsensitive($builder, 'code', $search);
            });
        }

        $status = $request->validated('status');
        if ($status !== null) {
            $query->where('status', $status);
        }

        $query->orderBy('name');

        if ($request->boolean('all')) {
            return response()->json([
                'data' => $query->get(),
            ]);
        }

        return response()->json(
            $query->paginate($request->validated('per_page') ?? 15)
        );
    }

    public function store(StoreUnitRequest $request): JsonResponse
    {
        $data = $request->validated();
        $userIds = $data['user_ids'] ?? null;
        unset($data['user_ids']);

        $data['status'] = $data['status'] ?? 'active';

        if ($data['status'] === 'active') {
            $this->subscriptionService->assertCanAddUnit($this->tenantContext->organization());
        }

        $unit = DB::transaction(function () use ($data, $userIds) {
            $unit = Unit::create($data);

            if (is_array($userIds)) {
                $unit->syncUsers($userIds);
            }

            return $unit;
        });

        return response()->json([
            'message' => 'Unidade cadastrada com sucesso.',
            'data' => $unit->load('users:id,name,email,role,status'),
        ], 201);
    }

    public function show(int $unit): JsonResponse
    {
        $record = Unit::with('users:id,name,email,role,status')
            ->withCount('users')
            ->findOrFail($unit);

        return response()->json([
            'data' => $record,
        ]);
    }

    public function update(UpdateUnitRequest $request, int $unit): JsonResponse
    {
        $record = Unit::findOrFail($unit);
        $data = $request->validated();

        if (($data['status'] ?? $record->status) === 'active' && $record->status !== 'active') {
            $this->subscriptionService->assertCanAddUnit($this->tenantContext->organization());
        }

        $hasUserIds = array_key_exists('user_ids', $data);
        $userIds = $data['user_ids'] ?? [];
        unset($data['user_ids']);

        DB::transaction(function () use ($record, $data, $hasUserIds, $userIds) {
            $record->update($data);

            if ($hasUserIds && is_array($userIds)) {
                $record->syncUsers($userIds);
            }
        });

        return response()->json([
            'message' => 'Unidade atualizada com sucesso.',
            'data' => $record->fresh()->load('users:id,name,email,role,status'),
        ]);
    }
}
