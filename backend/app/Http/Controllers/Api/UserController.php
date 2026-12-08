<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexUserRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Requests\UpdateUserUnitsRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Support\QueryHelper;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function __construct(
        private TenantContext $tenantContext,
        private SubscriptionService $subscriptionService
    ) {}

    public function index(IndexUserRequest $request): JsonResponse
    {
        $organizationId = $this->tenantContext->organization()->id;

        $query = User::forOrganization($organizationId)
            ->with([
                'roleRelation:id,name,slug,status',
                'units' => fn ($q) => $q->where('units.organization_id', $organizationId)
                    ->select('units.id', 'units.name', 'units.code', 'units.status')
                    ->orderBy('units.name'),
            ]);

        $search = $request->validated('q');
        if ($search !== null && $search !== '') {
            $query->where(function ($builder) use ($search) {
                QueryHelper::whereLikeInsensitive($builder, 'name', $search);
                QueryHelper::orWhereLikeInsensitive($builder, 'email', $search);
            });
        }

        $status = $request->validated('status');
        if ($status !== null) {
            $query->where('status', $status);
        }

        $roleId = $request->validated('role_id');
        if ($roleId !== null) {
            $query->where('role_id', $roleId);
        }

        $query->orderBy('name');

        if ($request->boolean('all')) {
            return response()->json([
                'data' => $query->get(['id', 'organization_id', 'name', 'email', 'role', 'role_id', 'status']),
            ]);
        }

        return response()->json(
            $query->paginate($request->validated('per_page') ?? 15)
        );
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $organizationId = $this->tenantContext->organization()->id;
        $authUser = $request->user();
        $data = $request->validated();

        $role = Role::findOrFail((int) $data['role_id']);

        if ($role->slug === 'owner' && $authUser->role !== 'owner' && !$authUser->is_super_admin) {
            abort(403, 'Apenas proprietários podem criar usuários com perfil Proprietário.');
        }

        $unitIds = $data['unit_ids'] ?? [];
        unset($data['unit_ids']);

        $newStatus = $data['status'] ?? 'active';
        if ($newStatus === 'active') {
            $this->subscriptionService->assertCanAddUser($this->tenantContext->organization());
        }

        $user = DB::transaction(function () use ($data, $organizationId, $role, $unitIds) {
            $user = User::create([
                'organization_id' => $organizationId,
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $role->slug,
                'role_id' => $role->id,
                'status' => $data['status'] ?? 'active',
            ]);

            if ($unitIds !== []) {
                $user->syncUnits($unitIds);
            }

            return $user;
        });

        return response()->json([
            'message' => 'Usuário cadastrado com sucesso.',
            'data' => $this->loadUserDetails($user->id, $organizationId),
        ], 201);
    }

    public function show(int $user): JsonResponse
    {
        $organizationId = $this->tenantContext->organization()->id;
        $record = $this->loadUserDetails($user, $organizationId);

        return response()->json([
            'data' => $record,
        ]);
    }

    public function update(UpdateUserRequest $request, int $user): JsonResponse
    {
        $organizationId = $this->tenantContext->organization()->id;
        $authUser = $request->user();
        $record = User::forOrganization($organizationId)->findOrFail($user);
        $data = $request->validated();

        if (($data['status'] ?? $record->status) === 'active' && $record->status !== 'active') {
            $this->subscriptionService->assertCanAddUser($this->tenantContext->organization());
        }

        $newRole = Role::findOrFail((int) $data['role_id']);
        $newStatus = $data['status'] ?? $record->status;

        if (($record->role === 'owner' || $newRole->slug === 'owner')
            && $authUser->role !== 'owner'
            && !$authUser->is_super_admin) {
            abort(403, 'Apenas proprietários podem gerenciar usuários com perfil Proprietário.');
        }

        if ($record->id === $authUser->id && $newStatus !== 'active') {
            return response()->json([
                'message' => 'Você não pode inativar o próprio usuário.',
                'errors' => [
                    'status' => ['Você não pode inativar o próprio usuário.'],
                ],
            ], 422);
        }

        if ($record->role === 'owner' && ($newRole->slug !== 'owner' || $newStatus !== 'active')) {
            $hasAnotherActiveOwner = User::forOrganization($organizationId)
                ->where('role', 'owner')
                ->where('status', 'active')
                ->where('id', '!=', $record->id)
                ->exists();

            if (!$hasAnotherActiveOwner) {
                return response()->json([
                    'message' => 'A organização deve possuir ao menos um proprietário ativo.',
                    'errors' => [
                        'role_id' => ['Mantenha ao menos um proprietário ativo na organização.'],
                    ],
                ], 422);
            }
        }

        $hasUnitIds = array_key_exists('unit_ids', $data);
        $unitIds = $data['unit_ids'] ?? [];
        unset($data['unit_ids']);

        $updateData = [
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $newRole->slug,
            'role_id' => $newRole->id,
            'status' => $newStatus,
        ];

        if (!empty($data['password'])) {
            $updateData['password'] = $data['password'];
        }

        DB::transaction(function () use ($record, $updateData, $hasUnitIds, $unitIds, $authUser) {
            $record->update($updateData);

            if ($hasUnitIds && $authUser->hasAnyPermission(['users.manage_units', 'users.update'])) {
                $record->syncUnits($unitIds);
            }
        });

        return response()->json([
            'message' => 'Usuário atualizado com sucesso.',
            'data' => $this->loadUserDetails($record->id, $organizationId),
        ]);
    }

    public function syncUnits(UpdateUserUnitsRequest $request, int $user): JsonResponse
    {
        $organizationId = $this->tenantContext->organization()->id;
        $record = User::forOrganization($organizationId)->findOrFail($user);

        $record->syncUnits($request->validated('unit_ids'));

        return response()->json([
            'message' => 'Unidades do usuário atualizadas com sucesso.',
            'data' => $this->loadUserDetails($record->id, $organizationId),
        ]);
    }

    private function loadUserDetails(int $userId, int $organizationId): User
    {
        return User::forOrganization($organizationId)
            ->with([
                'roleRelation:id,name,slug,status',
                'roleRelation.permissions:id,name,label,module',
                'units' => fn ($q) => $q->where('units.organization_id', $organizationId)
                    ->select('units.id', 'units.name', 'units.code', 'units.status')
                    ->orderBy('units.name'),
            ])
            ->findOrFail($userId);
    }
}
