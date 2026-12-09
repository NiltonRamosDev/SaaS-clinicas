<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Services\Billing\AsaasBillingService;
use App\Services\SubscriptionService;
use App\Support\PostgresRls;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PlatformSaasController extends Controller
{
    public function __construct(
        private SubscriptionService $subscriptionService,
        private AsaasBillingService $asaasBillingService
    ) {}

    public function overview(): JsonResponse
    {
        return response()->json(PostgresRls::withoutRls(function () {
            $subscriptions = Subscription::withoutGlobalScope('organization')
                ->with('plan')
                ->get();

            $activeSubs = $subscriptions->where('status', Subscription::STATUS_ACTIVE);
            $mrr = round($activeSubs->sum(function (Subscription $sub) {
                if (!$sub->plan) {
                    return 0;
                }
                return $sub->billing_cycle === 'yearly'
                    ? ((float) $sub->plan->price_yearly / 12)
                    : (float) $sub->plan->price_monthly;
            }), 2);

            $invoices = SubscriptionInvoice::withoutGlobalScope('organization')->get();

            return [
                'organizations_total' => Organization::query()->count(),
                'plans_active' => Plan::query()->where('status', 'active')->count(),
                'subscriptions' => [
                    'total' => $subscriptions->count(),
                    'trialing' => $subscriptions->where('status', Subscription::STATUS_TRIALING)->count(),
                    'active' => $activeSubs->count(),
                    'past_due' => $subscriptions->where('status', Subscription::STATUS_PAST_DUE)->count(),
                    'suspended' => $subscriptions->where('status', Subscription::STATUS_SUSPENDED)->count(),
                    'cancelled' => $subscriptions->where('status', Subscription::STATUS_CANCELLED)->count(),
                ],
                'mrr_estimated' => $mrr,
                'invoices' => [
                    'pending_amount' => round((float) $invoices->where('status', SubscriptionInvoice::STATUS_PENDING)->sum('amount'), 2),
                    'overdue_amount' => round((float) $invoices->where('status', SubscriptionInvoice::STATUS_OVERDUE)->sum('amount'), 2),
                    'paid_total' => round((float) $invoices->where('status', SubscriptionInvoice::STATUS_PAID)->sum('amount'), 2),
                ],
            ];
        }));
    }

    public function listPlans(): JsonResponse
    {
        $plans = Plan::query()
            ->withCount('subscriptions')
            ->orderBy('price_monthly')
            ->get();

        return response()->json(['data' => $plans]);
    }

    public function storePlan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:80', 'unique:plans,slug'],
            'description' => ['nullable', 'string', 'max:500'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['nullable', 'numeric', 'min:0'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'max_units' => ['nullable', 'integer', 'min:1'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'features' => ['nullable', 'array'],
            'is_default' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $slug = $validated['slug'] ?? Str::slug($validated['name']);
        if (Plan::query()->where('slug', $slug)->exists()) {
            return response()->json([
                'message' => 'Já existe um plano com este identificador.',
                'errors' => ['slug' => ['Já existe um plano com este identificador.']],
            ], 422);
        }

        if (!empty($validated['is_default'])) {
            Plan::query()->update(['is_default' => false]);
        }

        $plan = Plan::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'price_monthly' => $validated['price_monthly'],
            'price_yearly' => $validated['price_yearly'] ?? round(((float) $validated['price_monthly']) * 10, 2),
            'max_users' => $validated['max_users'] ?? null,
            'max_units' => $validated['max_units'] ?? null,
            'trial_days' => $validated['trial_days'] ?? 14,
            'features' => $validated['features'] ?? [],
            'is_default' => (bool) ($validated['is_default'] ?? false),
            'status' => $validated['status'] ?? 'active',
        ]);

        return response()->json($plan, 201);
    }

    public function updatePlan(Request $request, int $plan): JsonResponse
    {
        $record = Plan::findOrFail($plan);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'price_monthly' => ['sometimes', 'numeric', 'min:0'],
            'price_yearly' => ['sometimes', 'numeric', 'min:0'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'max_units' => ['nullable', 'integer', 'min:1'],
            'trial_days' => ['sometimes', 'integer', 'min:0', 'max:90'],
            'features' => ['nullable', 'array'],
            'is_default' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);

        if (!empty($validated['is_default'])) {
            Plan::query()->where('id', '!=', $record->id)->update(['is_default' => false]);
        }

        $record->update($validated);

        return response()->json($record->fresh());
    }

    public function listSubscriptions(Request $request): JsonResponse
    {
        $statusFilter = $request->query('status');

        $data = PostgresRls::withoutRls(function () use ($statusFilter) {
            $query = Subscription::withoutGlobalScope('organization')
                ->with([
                    'organization:id,name,slug,email,status',
                    'plan:id,name,slug,price_monthly,price_yearly,max_users,max_units',
                    'invoices' => fn ($q) => $q->withoutGlobalScope('organization')->orderByDesc('due_date')->limit(5),
                ])
                ->orderByDesc('id');

            if ($statusFilter) {
                $query->where('status', $statusFilter);
            }

            return $query->get()->map(function (Subscription $sub) {
                $org = $sub->organization;
                return [
                    'id' => $sub->id,
                    'organization_id' => $sub->organization_id,
                    'organization' => $org,
                    'plan' => $sub->plan,
                    'billing_cycle' => $sub->billing_cycle,
                    'status' => $sub->status,
                    'trial_ends_at' => $sub->trial_ends_at?->toIso8601String(),
                    'current_period_start' => $sub->current_period_start?->toIso8601String(),
                    'current_period_end' => $sub->current_period_end?->toIso8601String(),
                    'suspended_at' => $sub->suspended_at?->toIso8601String(),
                    'suspension_reason' => $sub->suspension_reason,
                    'usage' => $org ? [
                        'users_active' => $this->subscriptionService->activeUsersCount($org),
                        'users_limit' => $sub->plan?->max_users,
                        'units_active' => $this->subscriptionService->activeUnitsCount($org),
                        'units_limit' => $sub->plan?->max_units,
                    ] : null,
                    'invoices' => $sub->invoices,
                ];
            })->values();
        });

        return response()->json(['data' => $data]);
    }

    public function changePlan(Request $request, int $subscription): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'billing_cycle' => ['nullable', Rule::in(['monthly', 'yearly'])],
        ]);

        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')->findOrFail($subscription));
        $plan = Plan::where('status', 'active')->findOrFail((int) $validated['plan_id']);

        $updated = $this->subscriptionService->changePlan(
            $sub,
            $plan,
            $validated['billing_cycle'] ?? $sub->billing_cycle
        );

        return response()->json($updated);
    }

    public function suspendSubscription(Request $request, int $subscription): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')->findOrFail($subscription));

        return response()->json(
            $this->subscriptionService->suspend($sub, $validated['reason'] ?? null)
        );
    }

    public function reactivateSubscription(int $subscription): JsonResponse
    {
        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')->findOrFail($subscription));

        return response()->json($this->subscriptionService->reactivate($sub));
    }

    public function storeInvoice(Request $request, int $subscription): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0.01'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')->findOrFail($subscription));
        $invoice = $this->subscriptionService->createInvoice($sub, $validated);

        return response()->json($invoice, 201);
    }

    public function payInvoice(Request $request, int $invoice): JsonResponse
    {
        $validated = $request->validate([
            'paid_at' => ['nullable', 'date'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $record = PostgresRls::withoutRls(fn () => SubscriptionInvoice::withoutGlobalScope('organization')->findOrFail($invoice));
        $paid = $this->subscriptionService->markInvoicePaid($record, $validated);

        return response()->json($paid);
    }

    public function generateAsaasCharge(Request $request, int $invoice): JsonResponse
    {
        $validated = $request->validate([
            'billing_type' => ['nullable', Rule::in(AsaasBillingService::ALLOWED_BILLING_TYPES)],
        ]);

        $record = PostgresRls::withoutRls(fn () => SubscriptionInvoice::withoutGlobalScope('organization')->findOrFail($invoice));
        $updated = $this->asaasBillingService->attachChargeToInvoice(
            $record,
            $validated['billing_type'] ?? 'UNDEFINED'
        );

        return response()->json($updated);
    }

    public function processOverdue(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'grace_days' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);

        return response()->json(
            $this->subscriptionService->processOverdueAndTrials((int) ($validated['grace_days'] ?? 7))
        );
    }
}
