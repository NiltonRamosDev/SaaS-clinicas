<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUnitAccess
{
    public function __construct(
        private TenantContext $tenantContext
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$this->tenantContext->hasOrganization()) {
            abort(403, 'Contexto organizacional não definido.');
        }

        if ($this->tenantContext->hasUnit()) {
            return $next($request);
        }

        $hasActiveUnit = $user->units()
            ->where('units.organization_id', $this->tenantContext->organization()->id)
            ->where('units.status', 'active')
            ->exists();

        if (!$hasActiveUnit) {
            abort(403, 'Usuário sem unidade ativa vinculada nesta organização.');
        }

        return $next($request);
    }
}
