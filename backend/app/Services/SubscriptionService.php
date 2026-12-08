<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\Unit;
use App\Models\User;
use App\Support\PostgresRls;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    /**
     * Provisiona a assinatura inicial em período de teste para uma organização.
     */
    public function provisionTrialForOrganization(Organization $organization, ?Plan $plan = null): ?Subscription
    {
        $plan ??= Plan::query()->where('is_default', true)->where('status', 'active')->first()
            ?? Plan::query()->where('status', 'active')->orderBy('price_monthly')->first();

        if (!$plan) {
            return null;
        }

        return app(TenantContext::class)->runForOrganization($organization, function () use ($organization, $plan) {
            $existing = Subscription::query()->where('organization_id', $organization->id)->first();
            if ($existing) {
                return $existing;
            }

            $now = now();
            $trialDays = max(1, (int) $plan->trial_days);

            return Subscription::create([
                'plan_id' => $plan->id,
                'billing_cycle' => 'monthly',
                'status' => Subscription::STATUS_TRIALING,
                'trial_ends_at' => $now->copy()->addDays($trialDays),
                'current_period_start' => $now,
                'current_period_end' => $now->copy()->addDays($trialDays),
            ]);
        });
    }

    public function currentForOrganization(Organization $organization): ?Subscription
    {
        return PostgresRls::withoutRls(function () use ($organization) {
            return Subscription::withoutGlobalScope('organization')
                ->with('plan')
                ->where('organization_id', $organization->id)
                ->first();
        });
    }

    public function activeUsersCount(Organization $organization): int
    {
        return PostgresRls::withoutRls(function () use ($organization) {
            return User::query()
                ->where('organization_id', $organization->id)
                ->where('status', 'active')
                ->count();
        });
    }

    public function activeUnitsCount(Organization $organization): int
    {
        return PostgresRls::withoutRls(function () use ($organization) {
            return Unit::withoutGlobalScope('organization')
                ->where('organization_id', $organization->id)
                ->where('status', 'active')
                ->count();
        });
    }

    public function assertCanAddUser(Organization $organization): void
    {
        $subscription = $this->currentForOrganization($organization);
        $maxUsers = $subscription?->plan?->max_users;

        if ($maxUsers === null) {
            return;
        }

        $current = $this->activeUsersCount($organization);
        if ($current >= $maxUsers) {
            $planName = $subscription->plan->name;
            throw ValidationException::withMessages([
                'plan_limit' => [
                    "Limite de usuários ativos do plano {$planName} atingido ({$current}/{$maxUsers}). Faça upgrade do plano para adicionar mais usuários.",
                ],
            ]);
        }
    }

    public function assertCanAddUnit(Organization $organization): void
    {
        $subscription = $this->currentForOrganization($organization);
        $maxUnits = $subscription?->plan?->max_units;

        if ($maxUnits === null) {
            return;
        }

        $current = $this->activeUnitsCount($organization);
        if ($current >= $maxUnits) {
            $planName = $subscription->plan->name;
            throw ValidationException::withMessages([
                'plan_limit' => [
                    "Limite de unidades ativas do plano {$planName} atingido ({$current}/{$maxUnits}). Faça upgrade do plano para cadastrar mais unidades.",
                ],
            ]);
        }
    }

    public function usageSummary(Organization $organization): array
    {
        $subscription = $this->currentForOrganization($organization);
        $activeUsers = $this->activeUsersCount($organization);
        $activeUnits = $this->activeUnitsCount($organization);

        $invoices = PostgresRls::withoutRls(function () use ($organization) {
            return SubscriptionInvoice::withoutGlobalScope('organization')
                ->with('plan:id,name,slug')
                ->where('organization_id', $organization->id)
                ->orderByDesc('due_date')
                ->limit(24)
                ->get();
        });

        $trialDaysRemaining = null;
        if ($subscription?->status === Subscription::STATUS_TRIALING && $subscription->trial_ends_at) {
            $trialDaysRemaining = max(0, (int) now()->startOfDay()->diffInDays($subscription->trial_ends_at->copy()->startOfDay(), false));
        }

        return [
            'subscription' => $subscription ? [
                'id' => $subscription->id,
                'status' => $subscription->status,
                'billing_cycle' => $subscription->billing_cycle,
                'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                'trial_days_remaining' => $trialDaysRemaining,
                'current_period_start' => $subscription->current_period_start?->toIso8601String(),
                'current_period_end' => $subscription->current_period_end?->toIso8601String(),
                'suspended_at' => $subscription->suspended_at?->toIso8601String(),
                'suspension_reason' => $subscription->suspension_reason,
                'is_blocked' => $subscription->isBlocked(),
                'plan' => $subscription->plan ? [
                    'id' => $subscription->plan->id,
                    'name' => $subscription->plan->name,
                    'slug' => $subscription->plan->slug,
                    'description' => $subscription->plan->description,
                    'price_monthly' => (float) $subscription->plan->price_monthly,
                    'price_yearly' => (float) $subscription->plan->price_yearly,
                    'max_users' => $subscription->plan->max_users,
                    'max_units' => $subscription->plan->max_units,
                    'trial_days' => $subscription->plan->trial_days,
                    'features' => $subscription->plan->features ?? [],
                ] : null,
            ] : null,
            'usage' => [
                'users' => [
                    'active' => $activeUsers,
                    'limit' => $subscription?->plan?->max_users,
                ],
                'units' => [
                    'active' => $activeUnits,
                    'limit' => $subscription?->plan?->max_units,
                ],
            ],
            'invoices' => $invoices,
        ];
    }

    public function changePlan(Subscription $subscription, Plan $plan, string $billingCycle = 'monthly'): Subscription
    {
        return PostgresRls::withoutRls(function () use ($subscription, $plan, $billingCycle) {
            $org = Organization::findOrFail($subscription->organization_id);

            return app(TenantContext::class)->runForOrganization($org, function () use ($subscription, $plan, $billingCycle, $org) {
                $activeUsers = $this->activeUsersCount($org);
                if ($plan->max_users !== null && $activeUsers > $plan->max_users) {
                    throw ValidationException::withMessages([
                        'plan_id' => ["A organização possui {$activeUsers} usuários ativos, acima do limite do plano {$plan->name} ({$plan->max_users})."],
                    ]);
                }

                $activeUnits = $this->activeUnitsCount($org);
                if ($plan->max_units !== null && $activeUnits > $plan->max_units) {
                    throw ValidationException::withMessages([
                        'plan_id' => ["A organização possui {$activeUnits} unidades ativas, acima do limite do plano {$plan->name} ({$plan->max_units})."],
                    ]);
                }

                $subscription->update([
                    'plan_id' => $plan->id,
                    'billing_cycle' => $billingCycle,
                ]);

                return $subscription->fresh(['plan', 'organization']);
            });
        });
    }

    public function createInvoice(Subscription $subscription, array $data): SubscriptionInvoice
    {
        return PostgresRls::withoutRls(function () use ($subscription, $data) {
            $org = Organization::findOrFail($subscription->organization_id);
            $subscription->loadMissing('plan');

            return app(TenantContext::class)->runForOrganization($org, function () use ($subscription, $data) {
                $amount = isset($data['amount'])
                    ? round((float) $data['amount'], 2)
                    : $subscription->plan->priceForCycle($subscription->billing_cycle);

                $dueDate = $data['due_date'] ?? now()->addDays(5)->format('Y-m-d');
                $status = $dueDate < now()->format('Y-m-d')
                    ? SubscriptionInvoice::STATUS_OVERDUE
                    : SubscriptionInvoice::STATUS_PENDING;

                return SubscriptionInvoice::create([
                    'subscription_id' => $subscription->id,
                    'plan_id' => $subscription->plan_id,
                    'amount' => $amount,
                    'due_date' => $dueDate,
                    'status' => $status,
                    'notes' => $data['notes'] ?? null,
                ]);
            });
        });
    }

    public function markInvoicePaid(SubscriptionInvoice $invoice, array $data = []): SubscriptionInvoice
    {
        return PostgresRls::withoutRls(function () use ($invoice, $data) {
            $org = Organization::findOrFail($invoice->organization_id);

            return app(TenantContext::class)->runForOrganization($org, function () use ($invoice, $data) {
                return DB::transaction(function () use ($invoice, $data) {
                    if ($invoice->status === SubscriptionInvoice::STATUS_PAID) {
                        throw ValidationException::withMessages([
                            'status' => ['Esta fatura já foi marcada como paga.'],
                        ]);
                    }

                    $paidAt = !empty($data['paid_at']) ? Carbon::parse($data['paid_at']) : now();

                    $invoice->update([
                        'status' => SubscriptionInvoice::STATUS_PAID,
                        'paid_at' => $paidAt,
                        'payment_method' => $data['payment_method'] ?? $invoice->payment_method,
                        'payment_reference' => $data['payment_reference'] ?? $invoice->payment_reference,
                        'notes' => $data['notes'] ?? $invoice->notes,
                    ]);

                    $subscription = Subscription::findOrFail($invoice->subscription_id);
                    $hasOtherOverdue = SubscriptionInvoice::query()
                        ->where('subscription_id', $subscription->id)
                        ->where('status', SubscriptionInvoice::STATUS_OVERDUE)
                        ->exists();

                    if (!$hasOtherOverdue) {
                        $periodEnd = $subscription->billing_cycle === 'yearly'
                            ? $paidAt->copy()->addYear()
                            : $paidAt->copy()->addMonth();

                        $subscription->update([
                            'status' => Subscription::STATUS_ACTIVE,
                            'current_period_start' => $paidAt,
                            'current_period_end' => $periodEnd,
                            'suspended_at' => null,
                            'suspension_reason' => null,
                        ]);
                    }

                    return $invoice->fresh(['subscription.plan', 'organization']);
                });
            });
        });
    }

    public function suspend(Subscription $subscription, ?string $reason = null): Subscription
    {
        return PostgresRls::withoutRls(function () use ($subscription, $reason) {
            $org = Organization::findOrFail($subscription->organization_id);

            return app(TenantContext::class)->runForOrganization($org, function () use ($subscription, $reason) {
                $subscription->update([
                    'status' => Subscription::STATUS_SUSPENDED,
                    'suspended_at' => now(),
                    'suspension_reason' => $reason ?: 'Assinatura suspensa pelo fornecedor.',
                ]);

                return $subscription->fresh(['plan', 'organization']);
            });
        });
    }

    public function reactivate(Subscription $subscription): Subscription
    {
        return PostgresRls::withoutRls(function () use ($subscription) {
            $org = Organization::findOrFail($subscription->organization_id);

            return app(TenantContext::class)->runForOrganization($org, function () use ($subscription) {
                $now = now();
                $periodEnd = $subscription->billing_cycle === 'yearly'
                    ? $now->copy()->addYear()
                    : $now->copy()->addMonth();

                $subscription->update([
                    'status' => Subscription::STATUS_ACTIVE,
                    'suspended_at' => null,
                    'suspension_reason' => null,
                    'cancelled_at' => null,
                    'current_period_start' => $now,
                    'current_period_end' => $periodEnd,
                ]);

                return $subscription->fresh(['plan', 'organization']);
            });
        });
    }

    /**
     * Marca faturas vencidas como overdue, assinaturas como past_due e suspende após carência.
     */
    public function processOverdueAndTrials(int $graceDays = 7): array
    {
        $today = now()->format('Y-m-d');
        $cutoffDate = now()->subDays(max(0, $graceDays))->format('Y-m-d');

        $invoicesMarkedOverdue = 0;
        $subscriptionsPastDue = 0;
        $subscriptionsSuspended = 0;

        PostgresRls::withoutRls(function () use (
            $today,
            $cutoffDate,
            &$invoicesMarkedOverdue,
            &$subscriptionsPastDue,
            &$subscriptionsSuspended
        ) {
            // 1. Faturas pendentes vencidas -> overdue
            $invoicesMarkedOverdue = SubscriptionInvoice::withoutGlobalScope('organization')
                ->where('status', SubscriptionInvoice::STATUS_PENDING)
                ->where('due_date', '<', $today)
                ->update(['status' => SubscriptionInvoice::STATUS_OVERDUE]);

            // 2. Assinaturas com faturas overdue
            $overdueInvoices = SubscriptionInvoice::withoutGlobalScope('organization')
                ->where('status', SubscriptionInvoice::STATUS_OVERDUE)
                ->get()
                ->groupBy('subscription_id');

            foreach ($overdueInvoices as $subscriptionId => $invoices) {
                $sub = Subscription::withoutGlobalScope('organization')->with('organization')->find($subscriptionId);
                if (!$sub || !$sub->organization || in_array($sub->status, Subscription::BLOCKED_STATUSES, true)) {
                    continue;
                }

                $oldestDue = $invoices->min(fn ($inv) => $inv->due_date->format('Y-m-d'));

                app(TenantContext::class)->runForOrganization($sub->organization, function () use (
                    $sub,
                    $oldestDue,
                    $cutoffDate,
                    &$subscriptionsSuspended,
                    &$subscriptionsPastDue
                ) {
                    if ($oldestDue <= $cutoffDate) {
                        $sub->update([
                            'status' => Subscription::STATUS_SUSPENDED,
                            'suspended_at' => now(),
                            'suspension_reason' => 'Suspensão automática por inadimplência.',
                        ]);
                        $subscriptionsSuspended++;
                    } elseif ($sub->status !== Subscription::STATUS_PAST_DUE) {
                        $sub->update(['status' => Subscription::STATUS_PAST_DUE]);
                        $subscriptionsPastDue++;
                    }
                });
            }

            // 3. Períodos de teste expirados -> past_due (ou suspenso após carência)
            $expiredTrials = Subscription::withoutGlobalScope('organization')
                ->with('organization')
                ->where('status', Subscription::STATUS_TRIALING)
                ->whereNotNull('trial_ends_at')
                ->where('trial_ends_at', '<', now())
                ->get();

            foreach ($expiredTrials as $sub) {
                if (!$sub->organization) {
                    continue;
                }

                app(TenantContext::class)->runForOrganization($sub->organization, function () use (
                    $sub,
                    $graceDays,
                    &$subscriptionsSuspended,
                    &$subscriptionsPastDue
                ) {
                    if ($sub->trial_ends_at->lt(now()->subDays(max(0, $graceDays)))) {
                        $sub->update([
                            'status' => Subscription::STATUS_SUSPENDED,
                            'suspended_at' => now(),
                            'suspension_reason' => 'Período de teste encerrado sem contratação.',
                        ]);
                        $subscriptionsSuspended++;
                    } else {
                        $sub->update(['status' => Subscription::STATUS_PAST_DUE]);
                        $subscriptionsPastDue++;
                    }
                });
            }
        });

        return [
            'invoices_marked_overdue' => $invoicesMarkedOverdue,
            'subscriptions_past_due' => $subscriptionsPastDue,
            'subscriptions_suspended' => $subscriptionsSuspended,
        ];
    }
}
