<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\QueryHelper;
use App\Support\RoleCatalog;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    public function __construct(
        private TenantContext $tenantContext
    ) {}

    public function permissions(): JsonResponse
    {
        $permissions = Permission::query()
            ->orderBy('module')
            ->orderBy('id')
            ->get(['id', 'name', 'label', 'module', 'description']);

        return response()->json([
            'data' => $permissions,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $organizationId = $this->tenantContext->organization()->id;

        $query = Role::query()
            ->with('permissions:id,name,label,module')
            ->withCount([
                'users' => fn ($q) => $q->where('organization_id', $organizationId),
            ]);

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                QueryHelper::whereLikeInsensitive($builder, 'name', $search);
                QueryHelper::orWhereLikeInsensitive($builder, 'slug', $search);
            });
        }

        $status = $request->query('status');
        if (in_array($status, ['active', 'inactive'], true)) {
            $query->where('status', $status);
        }

        $query->orderByDesc('is_system')->orderBy('name');

        if ($request->boolean('all')) {
            return response()->json([
                'data' => $query->get(),
            ]);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        return response()->json($query->paginate($perPage));
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $data = $request->validated();
        $permissionIds = $data['permission_ids'];
        unset($data['permission_ids']);

        $data['is_system'] = false;
        $data['status'] = $data['status'] ?? 'active';

        $role = DB::transaction(function () use ($data, $permissionIds) {
            $role = Role::create($data);
            $role->syncPermissions($permissionIds);

            return $role;
        });

        return response()->json([
            'message' => 'Perfil cadastrado com sucesso.',
            'data' => $role->load('permissions:id,name,label,module'),
        ], 201);
    }

    public function show(int $role): JsonResponse
    {
        $organizationId = $this->tenantContext->organization()->id;

        $record = Role::with('permissions:id,name,label,module')
            ->withCount([
                'users' => fn ($q) => $q->where('organization_id', $organizationId),
            ])
            ->findOrFail($role);

        return response()->json([
            'data' => $record,
        ]);
    }

    public function update(UpdateRoleRequest $request, int $role): JsonResponse
    {
        $organizationId = $this->tenantContext->organization()->id;
        $record = Role::findOrFail($role);
        $data = $request->validated();
        $permissionIds = array_map('intval', $data['permission_ids']);
        unset($data['permission_ids']);

        if ($record->slug === 'owner') {
            if (($data['status'] ?? $record->status) !== 'active') {
                return response()->json([
                    'message' => 'O perfil Proprietário não pode ser inativado.',
                    'errors' => [
                        'status' => ['O perfil Proprietário deve permanecer ativo.'],
                    ],
                ], 422);
            }

            $protectedIds = Permission::query()
                ->whereIn('name', RoleCatalog::protectedOwnerPermissions())
                ->pluck('id')
                ->all();

            $missingProtected = array_diff($protectedIds, $permissionIds);
            if ($missingProtected !== []) {
                return response()->json([
                    'message' => 'O perfil Proprietário deve manter todas as permissões administrativas essenciais.',
                    'errors' => [
                        'permission_ids' => ['Não é permitido remover permissões administrativas essenciais do perfil Proprietário.'],
                    ],
                ], 422);
            }
        }

        if ($record->is_system) {
            unset($data['slug']);
        }

        DB::transaction(function () use ($record, $data, $permissionIds, $organizationId) {
            $oldSlug = $record->slug;
            $record->update($data);
            $record->syncPermissions($permissionIds);

            if ($record->slug !== $oldSlug) {
                User::forOrganization($organizationId)
                    ->where('role_id', $record->id)
                    ->update(['role' => $record->slug]);
            }
        });

        return response()->json([
            'message' => 'Perfil atualizado com sucesso.',
            'data' => $record->fresh()->load('permissions:id,name,label,module'),
        ]);
    }
}
