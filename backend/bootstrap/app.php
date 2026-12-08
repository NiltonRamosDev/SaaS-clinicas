<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        $middleware->alias([
            'tenant' => \App\Http\Middleware\EnsureTenantContext::class,
            'unit.access' => \App\Http\Middleware\EnsureUnitAccess::class,
            'permission' => \App\Http\Middleware\EnsurePermission::class,
            'super.admin' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'subscription.active' => \App\Http\Middleware\EnsureActiveSubscription::class,
        ]);

        // Garante que o contexto multi-tenant e RLS sejam inicializados antes do route model binding.
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            \App\Http\Middleware\EnsureTenantContext::class,
        );
        $middleware->prependToPriorityList(
            \App\Http\Middleware\EnsureActiveSubscription::class,
            \App\Http\Middleware\EnsureTenantContext::class,
        );
        $middleware->prependToPriorityList(
            \App\Http\Middleware\EnsureUnitAccess::class,
            \App\Http\Middleware\EnsureTenantContext::class,
        );
        $middleware->prependToPriorityList(
            \App\Http\Middleware\EnsurePermission::class,
            \App\Http\Middleware\EnsureTenantContext::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
