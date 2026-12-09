<?php

namespace App\Services\Billing;

use App\Models\BillingWebhookEvent;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Services\SubscriptionService;
use App\Support\PostgresRls;
use App\Support\TenantContext;
use Illuminate\Validation\ValidationException;
use Throwable;

class AsaasBillingService
{
    public const ALLOWED_BILLING_TYPES = ['UNDEFINED', 'PIX', 'BOLETO', 'CREDIT_CARD'];

    public function __construct(
        private AsaasClient $client,
        private SubscriptionService $subscriptionService
    ) {}

    public function isEnabled(): bool
    {
        return $this->client->isEnabled();
    }

    public function ensureCustomer(Organization $organization): string
    {
        if (!empty($organization->asaas_customer_id)) {
            return $organization->asaas_customer_id;
        }

        $cpfCnpj = preg_replace('/\D/', '', (string) $organization->document);
        if (strlen($cpfCnpj) !== 11 && strlen($cpfCnpj) !== 14) {
            throw ValidationException::withMessages([
                'document' => ['Cadastre um CPF ou CNPJ válido nos dados da organização antes de gerar a cobrança no Asaas.'],
            ]);
        }

        $customer = $this->client->createCustomer([
            'name' => $organization->legal_name ?: $organization->name,
            'cpfCnpj' => $cpfCnpj,
            'email' => $organization->email,
            'mobilePhone' => preg_replace('/\D/', '', (string) $organization->phone) ?: null,
            'externalReference' => 'org_' . $organization->id,
        ]);

        if (empty($customer['id'])) {
            throw ValidationException::withMessages([
                'gateway' => ['O Asaas não retornou o identificador do cliente.'],
            ]);
        }

        $organization->update(['asaas_customer_id' => $customer['id']]);

        return $customer['id'];
    }

    /**
     * Gera cobrança no Asaas para uma fatura já existente.
     */
    public function attachChargeToInvoice(SubscriptionInvoice $invoice, string $billingType = 'UNDEFINED'): SubscriptionInvoice
    {
        if (!$this->isEnabled()) {
            throw ValidationException::withMessages([
                'gateway' => ['O gateway Asaas não está habilitado neste ambiente.'],
            ]);
        }

        if ($invoice->status === SubscriptionInvoice::STATUS_PAID) {
            throw ValidationException::withMessages([
                'status' => ['Esta fatura já está paga.'],
            ]);
        }

        return PostgresRls::withoutRls(function () use ($invoice, $billingType) {
            $organization = Organization::findOrFail($invoice->organization_id);
            $customerId = $this->ensureCustomer($organization);
            $invoice->loadMissing('plan');

            $payment = $this->client->createPayment([
                'customer' => $customerId,
                'billingType' => $billingType,
                'value' => round((float) $invoice->amount, 2),
                'dueDate' => $invoice->due_date->format('Y-m-d'),
                'description' => sprintf(
                    'Assinatura %s - %s (Fatura #%d)',
                    $invoice->plan?->name ?? 'SaaS Clínicas',
                    $organization->name,
                    $invoice->id
                ),
                'externalReference' => 'invoice_' . $invoice->id,
            ]);

            $pixPayload = null;
            if (!empty($payment['id']) && in_array($billingType, ['PIX', 'UNDEFINED'], true)) {
                $pix = $this->client->getPixQrCode($payment['id']);
                $pixPayload = $pix['payload'] ?? null;
            }

            return app(TenantContext::class)->runForOrganization($organization, function () use ($invoice, $payment, $pixPayload) {
                $invoice->update([
                    'gateway' => 'asaas',
                    'gateway_payment_id' => $payment['id'] ?? null,
                    'gateway_status' => $payment['status'] ?? 'PENDING',
                    'invoice_url' => $payment['invoiceUrl'] ?? null,
                    'bank_slip_url' => $payment['bankSlipUrl'] ?? null,
                    'pix_qr_code' => $pixPayload,
                ]);

                return $invoice->fresh(['plan:id,name,slug']);
            });
        });
    }

    /**
     * Fluxo self-service da clínica: cria fatura (e atualiza plano/ciclo se solicitado) + gera cobrança Asaas.
     */
    public function createCheckoutForOrganization(
        Organization $organization,
        ?int $planId = null,
        ?string $billingCycle = null,
        string $billingType = 'UNDEFINED'
    ): SubscriptionInvoice {
        $subscription = $this->subscriptionService->currentForOrganization($organization);

        if (!$subscription) {
            throw ValidationException::withMessages([
                'subscription' => ['Organização sem assinatura provisionada.'],
            ]);
        }

        if ($planId !== null) {
            $plan = Plan::query()->where('status', 'active')->findOrFail($planId);
            $subscription = $this->subscriptionService->changePlan(
                $subscription,
                $plan,
                $billingCycle ?? $subscription->billing_cycle
            );
        } elseif ($billingCycle !== null && $billingCycle !== $subscription->billing_cycle) {
            $subscription = $this->subscriptionService->changePlan(
                $subscription,
                $subscription->plan,
                $billingCycle
            );
        }

        $invoice = $this->subscriptionService->createInvoice($subscription, [
            'due_date' => now()->addDays(3)->format('Y-m-d'),
            'notes' => 'Cobrança gerada via checkout Asaas.',
        ]);

        return $this->attachChargeToInvoice($invoice, $billingType);
    }

    /**
     * Processa eventos de webhook do Asaas com auditoria e idempotência.
     */
    public function handleWebhook(array $payload): array
    {
        $eventType = (string) ($payload['event'] ?? '');
        $payment = is_array($payload['payment'] ?? null) ? $payload['payment'] : [];
        $paymentId = isset($payment['id']) ? (string) $payment['id'] : null;
        $eventId = isset($payload['id'])
            ? (string) $payload['id']
            : ($eventType !== '' && $paymentId !== null ? "{$eventType}:{$paymentId}" : null);

        if ($eventId !== null) {
            $already = BillingWebhookEvent::query()
                ->where('gateway', 'asaas')
                ->where('event_id', $eventId)
                ->first();

            if ($already && $already->status === 'processed') {
                return ['status' => 'duplicate_ignored', 'event_id' => $eventId];
            }
        }

        $record = BillingWebhookEvent::create([
            'gateway' => 'asaas',
            'event_id' => $eventId,
            'event_type' => $eventType ?: 'UNKNOWN',
            'gateway_payment_id' => $paymentId,
            'payload' => $payload,
            'status' => 'ignored',
        ]);

        if (!$paymentId) {
            $record->update(['processed_at' => now()]);
            return ['status' => 'ignored', 'reason' => 'payment_id_missing'];
        }

        try {
            $invoice = PostgresRls::withoutRls(fn () => SubscriptionInvoice::withoutGlobalScope('organization')
                ->where('gateway_payment_id', $paymentId)
                ->first());

            if (!$invoice) {
                $record->update(['status' => 'ignored', 'processed_at' => now()]);
                return ['status' => 'ignored', 'reason' => 'invoice_not_found'];
            }

            $org = Organization::findOrFail($invoice->organization_id);

            if (in_array($eventType, ['PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED'], true)) {
                if ($invoice->status !== SubscriptionInvoice::STATUS_PAID) {
                    $this->subscriptionService->markInvoicePaid($invoice, [
                        'paid_at' => $payment['paymentDate'] ?? $payment['confirmedDate'] ?? now(),
                        'payment_method' => strtolower((string) ($payment['billingType'] ?? 'asaas')),
                        'payment_reference' => $paymentId,
                    ]);
                }

                app(TenantContext::class)->runForOrganization($org, function () use ($invoice, $payment) {
                    $invoice->update(['gateway_status' => $payment['status'] ?? 'RECEIVED']);
                });

                $record->update(['status' => 'processed', 'processed_at' => now()]);
                return ['status' => 'processed', 'action' => 'invoice_paid'];
            }

            if ($eventType === 'PAYMENT_OVERDUE') {
                app(TenantContext::class)->runForOrganization($org, function () use ($invoice, $payment) {
                    if ($invoice->status !== SubscriptionInvoice::STATUS_PAID) {
                        $invoice->update([
                            'status' => SubscriptionInvoice::STATUS_OVERDUE,
                            'gateway_status' => $payment['status'] ?? 'OVERDUE',
                        ]);
                    }

                    $sub = Subscription::query()->find($invoice->subscription_id);
                    if ($sub && !in_array($sub->status, Subscription::BLOCKED_STATUSES, true)) {
                        $sub->update(['status' => Subscription::STATUS_PAST_DUE]);
                    }
                });

                $record->update(['status' => 'processed', 'processed_at' => now()]);
                return ['status' => 'processed', 'action' => 'marked_overdue'];
            }

            if (in_array($eventType, ['PAYMENT_DELETED', 'PAYMENT_REFUNDED'], true)) {
                app(TenantContext::class)->runForOrganization($org, function () use ($invoice, $payment) {
                    if ($invoice->status !== SubscriptionInvoice::STATUS_PAID) {
                        $invoice->update([
                            'status' => SubscriptionInvoice::STATUS_CANCELLED,
                            'gateway_status' => $payment['status'] ?? 'DELETED',
                        ]);
                    } else {
                        $invoice->update(['gateway_status' => $payment['status'] ?? 'REFUNDED']);
                    }
                });

                $record->update(['status' => 'processed', 'processed_at' => now()]);
                return ['status' => 'processed', 'action' => 'updated_cancelled_or_refunded'];
            }

            $record->update(['status' => 'ignored', 'processed_at' => now()]);
            return ['status' => 'ignored', 'reason' => 'unhandled_event'];
        } catch (Throwable $e) {
            $record->update([
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 500),
                'processed_at' => now(),
            ]);

            throw $e;
        }
    }
}
