<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\SubscriptionService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;

class SubscriptionController extends Controller
{
    public function __construct(
        private SubscriptionService $subscriptionService
    ) {}

    public function showCurrent(TenantContext $tenantContext): JsonResponse
    {
        $summary = $this->subscriptionService->usageSummary($tenantContext->organization());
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
}
