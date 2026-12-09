<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Support\PostgresRls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class SaasCommercialTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    public function test_new_organization_starts_with_trial_subscription_and_can_view_usage(): void
    {
        $org   = $this->createOrganizationWithRoles(['name' => 'Clínica Nova']);
        $unit  = $this->createUnitForOrg($org);
        $owner = $this->createUserForOrg($org, 'owner', [$unit]);

        $res = $this->actingAs($owner)
            ->getJson('/api/subscription')
            ->assertOk()
            ->json();

        $this->assertSame('trialing', $res['subscription']['status']);
        $this->assertSame('starter', $res['subscription']['plan']['slug']);
        $this->assertSame(1, $res['usage']['users']['active']);
        $this->assertSame(1, $res['usage']['units']['active']);
        $this->assertNotEmpty($res['available_plans']);
    }

    public function test_plan_limits_block_exceeding_units_and_users(): void
    {
        $org        = $this->createOrganizationWithRoles(['name' => 'Clínica Limite']);
        $unit       = $this->createUnitForOrg($org, ['name' => 'Unidade 1']);
        $owner      = $this->createUserForOrg($org, 'owner', [$unit]);
        $superAdmin = $this->createUserForOrg($org, 'owner', [$unit], ['is_super_admin' => true]);

        // Cria um plano restrito (max_users = 2, max_units = 1)
        $plan = $this->actingAs($superAdmin)
            ->postJson('/api/platform/plans', [
                'name'          => 'Micro',
                'slug'          => 'micro-test',
                'price_monthly' => 99.00,
                'max_users'     => 2,
                'max_units'     => 1,
                'trial_days'    => 7,
            ])
            ->assertCreated()
            ->json();

        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')
            ->where('organization_id', $org->id)
            ->firstOrFail());

        // Aplica o plano restrito à organização (atualmente tem 2 usuários ativos e 1 unidade ativa)
        $this->actingAs($superAdmin)
            ->putJson("/api/platform/subscriptions/{$sub->id}/plan", [
                'plan_id'       => $plan['id'],
                'billing_cycle' => 'monthly',
            ])
            ->assertOk();

        // Tentar criar uma 2ª unidade ativa deve falhar com 422 (limite = 1)
        $this->actingAs($owner)
            ->postJson('/api/units', [
                'name'   => 'Unidade Extra',
                'code'   => 'EXT01',
                'status' => 'active',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['plan_limit']);

        // Tentar criar um 3º usuário ativo deve falhar com 422 (limite = 2)
        $staffRole = $this->findRoleForOrg($org, 'staff');

        $this->actingAs($owner)
            ->postJson('/api/users', [
                'name'                  => 'Usuário Extra',
                'email'                 => 'extra@clinica.test',
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
                'role_id'               => $staffRole->id,
                'status'                => 'active',
                'unit_ids'              => [$unit->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['plan_limit']);
    }

    public function test_suspension_blocks_operational_routes_and_reactivation_restores_access(): void
    {
        $org        = $this->createOrganizationWithRoles(['name' => 'Clínica Suspensão']);
        $unit       = $this->createUnitForOrg($org);
        $admin      = $this->createUserForOrg($org, 'admin', [$unit]);
        $superAdmin = $this->createUserForOrg($org, 'owner', [$unit], ['is_super_admin' => true]);

        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')
            ->where('organization_id', $org->id)
            ->firstOrFail());

        // Suspender assinatura pelo painel do fornecedor
        $this->actingAs($superAdmin)
            ->postJson("/api/platform/subscriptions/{$sub->id}/suspend", [
                'reason' => 'Inadimplência acima de 7 dias.',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'suspended');

        // Rotas operacionais da clínica devem retornar 402
        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson('/api/patients')
            ->assertStatus(402)
            ->assertJsonPath('code', 'subscription_suspended');

        // Mas /api/user e /api/subscription continuam acessíveis para exibir o aviso
        $this->actingAs($admin)->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('subscription.is_blocked', true);

        $this->actingAs($admin)->getJson('/api/subscription')
            ->assertOk()
            ->assertJsonPath('subscription.status', 'suspended');

        // Reativação pelo fornecedor restaura o acesso
        $this->actingAs($superAdmin)
            ->postJson("/api/platform/subscriptions/{$sub->id}/reactivate")
            ->assertOk()
            ->assertJsonPath('status', 'active');

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson('/api/patients')
            ->assertOk();
    }

    public function test_invoicing_overdue_auto_suspension_and_payment_reactivation(): void
    {
        $org        = $this->createOrganizationWithRoles(['name' => 'Clínica Cobrança']);
        $unit       = $this->createUnitForOrg($org);
        $superAdmin = $this->createUserForOrg($org, 'owner', [$unit], ['is_super_admin' => true]);

        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')
            ->where('organization_id', $org->id)
            ->firstOrFail());

        // Gera fatura vencida há 10 dias
        $invoice = $this->actingAs($superAdmin)
            ->postJson("/api/platform/subscriptions/{$sub->id}/invoices", [
                'amount'   => 199.00,
                'due_date' => now()->subDays(10)->format('Y-m-d'),
                'notes'    => 'Mensalidade atrasada',
            ])
            ->assertCreated()
            ->json();

        $this->assertSame('overdue', $invoice['status']);

        // Processamento de inadimplência (carência 7 dias) suspende automaticamente
        Artisan::call('subscriptions:process-billing', ['--grace-days' => 7]);

        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')->findOrFail($sub->id));
        $this->assertSame('suspended', $sub->status);

        // Registrar pagamento da fatura reativa automaticamente a assinatura
        $this->actingAs($superAdmin)
            ->postJson("/api/platform/invoices/{$invoice['id']}/pay", [
                'payment_method'    => 'pix',
                'payment_reference' => 'PIX-998877',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'paid');

        $sub = PostgresRls::withoutRls(fn () => Subscription::withoutGlobalScope('organization')->findOrFail($sub->id));
        $this->assertSame('active', $sub->status);
        $this->assertNull($sub->suspended_at);
    }

    public function test_platform_panel_is_restricted_to_super_admin(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $owner = $this->createUserForOrg($org, 'owner', [$unit]);
        $super = $this->createUserForOrg($org, 'owner', [$unit], ['is_super_admin' => true]);

        // Owner comum não acessa o painel do fornecedor
        $this->actingAs($owner)->getJson('/api/platform/overview')->assertForbidden();
        $this->actingAs($owner)->getJson('/api/platform/plans')->assertForbidden();
        $this->actingAs($owner)->getJson('/api/platform/subscriptions')->assertForbidden();

        // Super admin acessa normalmente
        $this->actingAs($super)->getJson('/api/platform/overview')
            ->assertOk()
            ->assertJsonStructure([
                'organizations_total',
                'plans_active',
                'subscriptions',
                'mrr_estimated',
                'invoices',
            ]);
    }
}
