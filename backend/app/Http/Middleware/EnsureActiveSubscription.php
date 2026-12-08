<?php

namespace App\Http\Middleware;

use App\Services\SubscriptionService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSubscription
{
    public function __construct(
        private TenantContext $tenantContext,
        private SubscriptionService $subscriptionService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->tenantContext->hasOrganization()) {
            return $next($request);
        }

        $subscription = $this->subscriptionService->currentForOrganization(
            $this->tenantContext->organization()
        );

        if ($subscription && $subscription->isBlocked()) {
            return response()->json([
                'code' => 'subscription_suspended',
                'status' => $subscription->status,
                'message' => $subscription->suspension_reason
                    ?: 'A assinatura desta organização está suspensa. Entre em contato com o suporte para regularização.',
            ], 402);
        }

        return $next($request);
    }
}
