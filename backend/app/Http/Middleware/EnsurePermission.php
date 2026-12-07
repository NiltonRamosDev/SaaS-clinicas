<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (!$user) {
            abort(401, 'Não autenticado.');
        }

        $allowed = [];

        foreach ($permissions as $permissionGroup) {
            foreach (explode('|', $permissionGroup) as $permission) {
                $trimmed = trim($permission);
                if ($trimmed !== '') {
                    $allowed[] = $trimmed;
                }
            }
        }

        if ($allowed === [] || !$user->hasAnyPermission($allowed)) {
            abort(403, 'Você não tem permissão para executar esta ação.');
        }

        return $next($request);
    }
}
