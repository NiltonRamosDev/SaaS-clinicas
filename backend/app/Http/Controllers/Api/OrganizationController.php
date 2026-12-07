<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrganizationRequest;
use App\Http\Requests\UpdateOrganizationRequest;
use App\Models\Organization;
use App\Services\OrganizationProvisioningService;
use App\Support\QueryHelper;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function __construct(
        private TenantContext $tenantContext,
        private OrganizationProvisioningService $provisioningService,
    ) {}

    public function showCurrent(): JsonResponse
    {
        $organization = $this->tenantContext->organization();

        return response()->json([
            'data' => $this->loadSummary($organization),
        ]);
    }

    public function updateCurrent(UpdateOrganizationRequest $request): JsonResponse
    {
        $organization = $this->tenantContext->organization();
        $data = $request->validated();

        // Impede que o usuário da própria organização a desative e bloqueie todo o tenant.
        unset($data['status']);

        $organization->update($data);

        return response()->json([
            'message' => 'Organização atualizada com sucesso.',
            'data' => $this->loadSummary($organization->fresh()),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Organization::query();

        if (!$user->is_super_admin) {
            $query->where('id', $this->tenantContext->organization()->id);
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                QueryHelper::whereLikeInsensitive($builder, 'name', $search);
                QueryHelper::orWhereLikeInsensitive($builder, 'legal_name', $search);
                QueryHelper::orWhereLikeInsensitive($builder, 'slug', $search);
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        return response()->json($query->orderBy('name')->paginate($perPage));
    }

    public function store(StoreOrganizationRequest $request): JsonResponse
    {
        $organization = $this->provisioningService->create($request->validated());

        return response()->json([
            'message' => 'Organização cadastrada com sucesso.',
            'data' => $organization,
        ], 201);
    }

    public function show(Request $request, int $organization): JsonResponse
    {
        $record = $this->resolveAuthorizedOrganization($request, $organization);

        return response()->json([
            'data' => $this->loadSummary($record),
        ]);
    }

    public function update(UpdateOrganizationRequest $request, int $organization): JsonResponse
    {
        $record = $this->resolveAuthorizedOrganization($request, $organization);
        $data = $request->validated();

        if (!$request->user()->is_super_admin) {
            unset($data['status']);
        }

        $record->update($data);

        return response()->json([
            'message' => 'Organização atualizada com sucesso.',
            'data' => $this->loadSummary($record->fresh()),
        ]);
    }

    private function resolveAuthorizedOrganization(Request $request, int $organizationId): Organization
    {
        $user = $request->user();

        if (!$user->is_super_admin && $organizationId !== (int) $this->tenantContext->organization()->id) {
            abort(403, 'Você não tem acesso a esta organização.');
        }

        return Organization::findOrFail($organizationId);
    }

    private function loadSummary(Organization $organization): Organization
    {
        $organization->loadCount([
            'units',
            'units as active_units_count' => fn ($query) => $query->where('status', 'active'),
            'users' => fn ($query) => $query->where('organization_id', $organization->id),
            'users as active_users_count' => fn ($query) => $query
                ->where('organization_id', $organization->id)
                ->where('status', 'active'),
            'patients',
        ]);

        return $organization;
    }
}
