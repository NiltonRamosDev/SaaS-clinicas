<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Billing\AsaasBillingService;
use App\Services\SubscriptionService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    public function __construct(
        private SubscriptionService $subscriptionService,
        private AsaasBillingService $asaasBillingService
    ) {}

    public function showCurrent(TenantContext $tenantContext): JsonResponse
    {
        $summary = $this->subscriptionService->usageSummary($tenantContext->organization());
        $summary['gateway'] = [
            'provider' => 'asaas',
            'enabled' => $this->asaasBillingService->isEnabled(),
            'environment' => config('asaas.environment', 'sandbox'),
        ];
        $summary['available_plans'] = Plan::query()
            ->where('status', 'active')
            ->orderBy('price_monthly')
            ->get([
                'id',
                'name',
                'slug',
                'description',
                'price_monthly',
                'price_yearly',
                'max_users',
                'max_units',
                'trial_days',
                'features',
            ]);

        return response()->json($summary);
    }

    public function checkout(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'billing_cycle' => ['nullable', Rule::in(['monthly', 'yearly'])],
            'billing_type' => ['nullable', Rule::in(AsaasBillingService::ALLOWED_BILLING_TYPES)],
        ]);

        $invoice = $this->asaasBillingService->createCheckoutForOrganization(
            $tenantContext->organization(),
            isset($validated['plan_id']) ? (int) $validated['plan_id'] : null,
            $validated['billing_cycle'] ?? null,
            $validated['billing_type'] ?? 'UNDEFINED'
        );

        return response()->json($invoice, 201);
    }
}
