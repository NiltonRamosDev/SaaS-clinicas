<?php

namespace Tests\Feature;

use App\Models\BillingWebhookEvent;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Support\PostgresRls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class AsaasBillingTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'asaas.enabled' => true,
            'asaas.environment' => 'sandbox',
            'asaas.api_key' => 'sandbox_test_key',
            'asaas.webhook_token' => 'whsec_test_123456',
            'asaas.base_url' => 'https://sandbox.asaas.com/api/v3',
        ]);
    }

    public function test_clinic_can_generate_asaas_checkout_even_when_suspended_and_webhook_reactivates(): void
    {
        Http::fake([
            'https://sandbox.asaas.com/api/v3/customers' => Http::response([
                'id' => 'cus_000001',
            ], 200),
            'https://sandbox.asaas.com/api/v3/payments' => Http::response([
                'id' => 'pay_000001',
                'status' => 'PENDING',
                'invoiceUrl' => 'https://sandbox.asaas.com/i/pay_000001',
                'bankSlipUrl' => 'https://sandbox.asaas.com/b/pay_000001',
            ], 200),
            'https://sandbox.asaas.com/api/v3/payments/pay_000001/pixQrCode' => Http::response([
                'payload' => '00020126580014BR.GOV.BCB.PIX-TESTE',
            ], 200),
        ]);

        $org = $this->createOrganizationWithRoles([
            'name' => 'Clínica Asaas',
            'document' => '11222333000181',
            'email' => 'financeiro@clinicaasaas.test',
        ]);
        $unit = $this->createUnitForOrg($org);
        $owner = $this->createUserForOrg($org, 'owner', [$unit]);
        $superAdmin = $this->createUserForOrg($org, 'owner', [$unit], ['is_super_admin' => true]);

        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')
            ->where('organization_id', $org->id)
            ->firstOrFail());

        // Suspende a assinatura para validar que a clínica ainda consegue gerar checkout e se regularizar
        $this->actingAs($superAdmin)
            ->postJson("/api/platform/subscriptions/{$sub->id}/suspend", ['reason' => 'Teste suspensão'])
            ->assertOk();

        // Clínica gera checkout via PIX mesmo suspensa
        $invoice = $this->actingAs($owner)
            ->postJson('/api/subscription/checkout', [
                'billing_cycle' => 'monthly',
                'billing_type' => 'PIX',
            ])
            ->assertCreated()
            ->json();

        $this->assertSame('asaas', $invoice['gateway']);
        $this->assertSame('pay_000001', $invoice['gateway_payment_id']);
        $this->assertSame('https://sandbox.asaas.com/i/pay_000001', $invoice['invoice_url']);
        $this->assertSame('00020126580014BR.GOV.BCB.PIX-TESTE', $invoice['pix_qr_code']);

        // Webhook com token inválido deve retornar 401
        $this->postJson('/api/webhooks/asaas', ['event' => 'PAYMENT_RECEIVED'])
            ->assertUnauthorized();

        // Webhook PAYMENT_RECEIVED válido dá baixa na fatura e reativa a assinatura automaticamente
        $webhookPayload = [
            'id' => 'evt_000001',
            'event' => 'PAYMENT_RECEIVED',
            'payment' => [
                'id' => 'pay_000001',
                'status' => 'RECEIVED',
                'billingType' => 'PIX',
                'paymentDate' => now()->format('Y-m-d'),
            ],
        ];

        $this->withHeaders(['asaas-access-token' => 'whsec_test_123456'])
            ->postJson('/api/webhooks/asaas', $webhookPayload)
            ->assertOk()
            ->assertJsonPath('status', 'processed')
            ->assertJsonPath('action', 'invoice_paid');

        // Reentrega idempotente do mesmo evento deve ser ignorada sem erro
        $this->withHeaders(['asaas-access-token' => 'whsec_test_123456'])
            ->postJson('/api/webhooks/asaas', $webhookPayload)
            ->assertOk()
            ->assertJsonPath('status', 'duplicate_ignored');

        $subAfter = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')->findOrFail($sub->id));
        $this->assertSame('active', $subAfter->status);
        $this->assertNull($subAfter->suspended_at);

        // Clínica volta a acessar rotas operacionais normalmente
        $this->actingAs($owner)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson('/api/patients')
            ->assertOk();

        $this->assertSame(1, BillingWebhookEvent::query()->where('event_id', 'evt_000001')->count());
    }

    public function test_webhook_payment_overdue_marks_invoice_and_subscription_past_due(): void
    {
        Http::fake([
            'https://sandbox.asaas.com/api/v3/customers' => Http::response(['id' => 'cus_000002'], 200),
            'https://sandbox.asaas.com/api/v3/payments' => Http::response([
                'id' => 'pay_000002',
                'status' => 'PENDING',
                'invoiceUrl' => 'https://sandbox.asaas.com/i/pay_000002',
            ], 200),
        ]);

        $org = $this->createOrganizationWithRoles([
            'name' => 'Clínica Overdue',
            'document' => '11222333000181',
        ]);
        $unit = $this->createUnitForOrg($org);
        $superAdmin = $this->createUserForOrg($org, 'owner', [$unit], ['is_super_admin' => true]);

        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')
            ->where('organization_id', $org->id)
            ->firstOrFail());

        // Fornecedor cria fatura e gera cobrança Asaas via painel
        $invoice = $this->actingAs($superAdmin)
            ->postJson("/api/platform/subscriptions/{$sub->id}/invoices", [
                'amount' => 199.00,
                'due_date' => now()->addDays(2)->format('Y-m-d'),
            ])->assertCreated()->json();

        $this->actingAs($superAdmin)
            ->postJson("/api/platform/invoices/{$invoice['id']}/asaas-charge", [
                'billing_type' => 'BOLETO',
            ])
            ->assertOk()
            ->assertJsonPath('gateway_payment_id', 'pay_000002');

        // Webhook PAYMENT_OVERDUE marca fatura vencida e assinatura como past_due
        $this->withHeaders(['asaas-access-token' => 'whsec_test_123456'])
            ->postJson('/api/webhooks/asaas', [
                'id' => 'evt_000002',
                'event' => 'PAYMENT_OVERDUE',
                'payment' => [
                    'id' => 'pay_000002',
                    'status' => 'OVERDUE',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('action', 'marked_overdue');

        $invAfter = PostgresRls::withoutRls(fn () => SubscriptionInvoice::withoutGlobalScope('organization')->findOrFail($invoice['id']));
        $subAfter = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')->findOrFail($sub->id));

        $this->assertSame('overdue', $invAfter->status);
        $this->assertSame('past_due', $subAfter->status);
    }

    public function test_checkout_requires_organization_document_before_calling_asaas(): void
    {
        $org = $this->createOrganizationWithRoles(['document' => null]);
        $unit = $this->createUnitForOrg($org);
        $owner = $this->createUserForOrg($org, 'owner', [$unit]);

        $this->actingAs($owner)
            ->postJson('/api/subscription/checkout', ['billing_type' => 'PIX'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['document']);
    }
}
