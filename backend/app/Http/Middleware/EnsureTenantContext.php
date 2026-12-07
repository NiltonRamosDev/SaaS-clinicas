<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantContext
{
    public function __construct(
        private TenantContext $tenantContext
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->organization_id) {
            abort(403, 'Usuário sem organização vinculada.');
        }

        if (!$user->isActive()) {
            abort(403, 'Usuário inativo.');
        }

        $organization = $user->organization;

        if (!$organization || $organization->status !== 'active') {
            abort(403, 'Organização inexistente ou inativa.');
        }

        $this->tenantContext->setOrganization($organization);

        // A unidade é opcional no cabeçalho. Quando informada, precisa ser autorizada para o usuário.
        $unitId = $request->header('X-Unit-Id');

        if ($unitId !== null && trim((string) $unitId) !== '') {
            $normalizedUnitId = trim((string) $unitId);

            if (!ctype_digit($normalizedUnitId) || (int) $normalizedUnitId < 1) {
                abort(403, 'Unidade inválida.');
            }

            $unit = $user->units()
                ->where('units.id', (int) $normalizedUnitId)
                ->where('units.organization_id', $organization->id)
                ->where('units.status', 'active')
                ->first();

            if (!$unit) {
                abort(403, 'Você não tem acesso a esta unidade.');
            }

            $this->tenantContext->setUnit($unit);
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->tenantContext->clear();
    }
}
