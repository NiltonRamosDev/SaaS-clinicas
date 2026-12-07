<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class FinancialModuleTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    // ─── Formas de pagamento ────────────────────────────────────────────────

    public function test_admin_can_list_create_and_update_payment_methods(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $this->actingAs($admin)
            ->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson('/api/payment-methods')
            ->assertOk()
            ->assertJsonStructure(['data']);

        $created = $this->actingAs($admin)
            ->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/payment-methods', [
                'name'            => 'Cheque',
                'type'            => 'other',
                'fee_percent'     => 0,
                'settlement_days' => 3,
            ])
            ->assertCreated()
            ->assertJsonFragment(['name' => 'Cheque'])
            ->json();

        $this->actingAs($admin)
            ->withHeaders(['X-Unit-Id' => $unit->id])
            ->putJson("/api/payment-methods/{$created['id']}", [
                'name'            => 'Cheque Pré-datado',
                'fee_percent'     => 1.5,
                'settlement_days' => 15,
                'status'          => 'inactive',
            ])
            ->assertOk()
            ->assertJsonFragment([
                'name'   => 'Cheque Pré-datado',
                'status' => 'inactive',
            ]);
    }

    public function test_payment_method_name_must_be_unique_per_organization(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/payment-methods', ['name' => 'PIX Único', 'type' => 'pix'])
            ->assertCreated();

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/payment-methods', ['name' => 'PIX Único', 'type' => 'pix'])
            ->assertUnprocessable();
    }

    public function test_payment_methods_are_isolated_between_tenants(): void
    {
        $orgA   = $this->createOrganizationWithRoles();
        $unitA  = $this->createUnitForOrg($orgA);
        $adminA = $this->createUserForOrg($orgA, 'admin', [$unitA]);

        $orgB   = $this->createOrganizationWithRoles();
        $unitB  = $this->createUnitForOrg($orgB);
        $adminB = $this->createUserForOrg($orgB, 'admin', [$unitB]);

        $methodA = $this->actingAs($adminA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->postJson('/api/payment-methods', ['name' => 'Dinheiro Privado A', 'type' => 'cash'])
            ->assertCreated()
            ->json();

        $listB = $this->actingAs($adminB)->withHeaders(['X-Unit-Id' => $unitB->id])
            ->getJson('/api/payment-methods')->assertOk();
        $namesB = collect($listB->json('data'))->pluck('name')->toArray();
        $this->assertNotContains('Dinheiro Privado A', $namesB);

        $this->actingAs($adminB)->withHeaders(['X-Unit-Id' => $unitB->id])
            ->putJson("/api/payment-methods/{$methodA['id']}", ['name' => 'Hack'])
            ->assertNotFound();
    }

    // ─── Contas a receber e a pagar ─────────────────────────────────────────

    public function test_admin_can_create_and_update_receivable_account(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $res = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Consulta particular – Dra. Ana',
                'amount'      => 350.00,
                'due_date'    => now()->addDays(5)->format('Y-m-d'),
            ])->assertCreated();

        $this->assertSame('pending', $res->json('status'));
        $this->assertSame('350.00', $res->json('amount'));

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->putJson("/api/financial-accounts/{$res->json('id')}", [
                'description'     => 'Consulta particular ajustada',
                'discount_amount' => 50.00,
            ])
            ->assertOk()
            ->assertJsonFragment([
                'description'     => 'Consulta particular ajustada',
                'discount_amount' => '50.00',
            ]);
    }

    public function test_overdue_status_is_set_when_due_date_is_in_the_past(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $res = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Conta vencida',
                'amount'      => 200.00,
                'due_date'    => now()->subDays(10)->format('Y-m-d'),
            ])->assertCreated();

        $this->assertSame('overdue', $res->json('status'));
    }

    public function test_receptionist_can_create_account_with_finance_permission(): void
    {
        $org          = $this->createOrganizationWithRoles();
        $unit         = $this->createUnitForOrg($org);
        $receptionist = $this->createUserForOrg($org, 'receptionist', [$unit]);

        $this->actingAs($receptionist)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Consulta',
                'amount'      => 100.00,
                'due_date'    => now()->addDays(3)->format('Y-m-d'),
            ])->assertCreated();
    }

    public function test_staff_cannot_create_financial_account(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $staff = $this->createUserForOrg($org, 'staff', [$unit]);

        $this->actingAs($staff)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Consulta',
                'amount'      => 100.00,
                'due_date'    => now()->addDays(3)->format('Y-m-d'),
            ])->assertForbidden();
    }

    public function test_financial_accounts_are_isolated_between_tenants(): void
    {
        $orgA   = $this->createOrganizationWithRoles();
        $unitA  = $this->createUnitForOrg($orgA);
        $adminA = $this->createUserForOrg($orgA, 'admin', [$unitA]);

        $orgB   = $this->createOrganizationWithRoles();
        $unitB  = $this->createUnitForOrg($orgB);
        $adminB = $this->createUserForOrg($orgB, 'admin', [$unitB]);

        $accountAId = $this->actingAs($adminA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unitA->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Conta de A',
                'amount'      => 500.00,
                'due_date'    => now()->addDays(5)->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $listB = $this->actingAs($adminB)->withHeaders(['X-Unit-Id' => $unitB->id])
            ->getJson('/api/financial-accounts')->assertOk();
        $this->assertCount(0, $listB->json('data'));

        // Acesso direto, baixa e cancelamento cross-tenant devem retornar 404
        $this->actingAs($adminB)->withHeaders(['X-Unit-Id' => $unitB->id])
            ->getJson("/api/financial-accounts/{$accountAId}")
            ->assertNotFound();

        $this->actingAs($adminB)->withHeaders(['X-Unit-Id' => $unitB->id])
            ->postJson("/api/financial-accounts/{$accountAId}/settle", ['amount' => 100.00])
            ->assertNotFound();

        $this->actingAs($adminB)->withHeaders(['X-Unit-Id' => $unitB->id])
            ->postJson("/api/financial-accounts/{$accountAId}/cancel")
            ->assertNotFound();
    }

    // ─── Baixa (settlement) ─────────────────────────────────────────────────

    public function test_admin_can_settle_receivable_account_fully(): void
    {
        $org    = $this->createOrganizationWithRoles();
        $unit   = $this->createUnitForOrg($org);
        $admin  = $this->createUserForOrg($org, 'admin', [$unit]);
        $method = $this->createPaymentMethod($admin, $unit, 'PIX Test', 'pix');

        $accountId = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Consulta para baixar',
                'amount'      => 300.00,
                'due_date'    => now()->addDays(2)->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $txRes = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/financial-accounts/{$accountId}/settle", [
                'amount'            => 300.00,
                'payment_method_id' => $method['id'],
                'paid_at'           => now()->format('Y-m-d H:i:s'),
            ])->assertCreated();

        $this->assertSame('300.00', $txRes->json('amount'));

        $account = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson("/api/financial-accounts/{$accountId}")->assertOk()->json();
        $this->assertSame('paid', $account['status']);
        $this->assertSame('300.00', $account['paid_amount']);
    }

    public function test_admin_can_create_and_settle_payable_account_as_outflow(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $accountId = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'           => $unit->id,
                'type'              => 'payable',
                'category'          => 'Aluguel',
                'description'       => 'Aluguel da clínica',
                'counterparty_name' => 'Imobiliária Central',
                'amount'            => 1200.00,
                'due_date'          => now()->addDays(5)->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $tx = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/financial-accounts/{$accountId}/settle", [
                'amount'  => 1200.00,
                'paid_at' => now()->format('Y-m-d H:i:s'),
            ])->assertCreated()->json();

        $this->assertSame('outflow', $tx['type']);
        $this->assertSame('1200.00', $tx['amount']);
    }

    public function test_partial_settlement_sets_status_to_partial(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $accountId = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Parcial',
                'amount'      => 400.00,
                'due_date'    => now()->addDays(2)->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/financial-accounts/{$accountId}/settle", ['amount' => 100.00])
            ->assertCreated();

        $account = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->getJson("/api/financial-accounts/{$accountId}")->assertOk()->json();
        $this->assertSame('partial', $account['status']);
        $this->assertSame('100.00', $account['paid_amount']);
    }

    public function test_cannot_settle_more_than_remaining(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $accountId = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Excesso',
                'amount'      => 200.00,
                'due_date'    => now()->addDays(2)->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/financial-accounts/{$accountId}/settle", ['amount' => 500.00])
            ->assertUnprocessable();
    }

    public function test_cancelled_account_cannot_be_settled(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $accountId = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Para cancelar',
                'amount'      => 200.00,
                'due_date'    => now()->addDays(2)->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/financial-accounts/{$accountId}/cancel", ['reason' => 'Teste'])
            ->assertOk();

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/financial-accounts/{$accountId}/settle", ['amount' => 200.00])
            ->assertUnprocessable();
    }

    public function test_payment_method_fee_is_applied_to_transaction(): void
    {
        $org    = $this->createOrganizationWithRoles();
        $unit   = $this->createUnitForOrg($org);
        $admin  = $this->createUserForOrg($org, 'admin', [$unit]);
        $method = $this->createPaymentMethod($admin, $unit, 'Crédito Test', 'credit_card', 3.20);

        $accountId = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Com taxa',
                'amount'      => 1000.00,
                'due_date'    => now()->addDays(5)->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $tx = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/financial-accounts/{$accountId}/settle", [
                'amount'            => 1000.00,
                'payment_method_id' => $method['id'],
            ])->assertCreated()->json();

        $this->assertSame('32.00', $tx['fee_amount']);
        $this->assertSame('968.00', $tx['net_amount']);
    }

    // ─── Cancelamento ───────────────────────────────────────────────────────

    public function test_account_with_payments_cannot_be_cancelled(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit  = $this->createUnitForOrg($org);
        $admin = $this->createUserForOrg($org, 'admin', [$unit]);

        $accountId = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Com pagamento parcial',
                'amount'      => 300.00,
                'due_date'    => now()->addDays(2)->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/financial-accounts/{$accountId}/settle", ['amount' => 50.00])
            ->assertCreated();

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson("/api/financial-accounts/{$accountId}/cancel")
            ->assertUnprocessable();
    }

    // ─── Relatórios (por unidade e consolidado) ──────────────────────────────

    public function test_financial_summary_report_supports_unit_and_consolidated_views(): void
    {
        $org   = $this->createOrganizationWithRoles();
        $unit1 = $this->createUnitForOrg($org, ['name' => 'Unidade Centro']);
        $unit2 = $this->createUnitForOrg($org, ['name' => 'Unidade Sul']);
        $admin = $this->createUserForOrg($org, 'admin', [$unit1, $unit2]);

        $pix = $this->createPaymentMethod($admin, $unit1, 'PIX Relatório', 'pix');

        // Receita na Unidade 1
        $rec1 = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit1->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit1->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Receita U1',
                'amount'      => 600.00,
                'due_date'    => now()->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit1->id])
            ->postJson("/api/financial-accounts/{$rec1}/settle", [
                'amount'            => 600.00,
                'payment_method_id' => $pix['id'],
                'paid_at'           => now()->format('Y-m-d H:i:s'),
            ])->assertCreated();

        // Receita + Despesa na Unidade 2
        $rec2 = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit2->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit2->id,
                'type'        => 'receivable',
                'category'    => 'Exame',
                'description' => 'Receita U2',
                'amount'      => 400.00,
                'due_date'    => now()->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit2->id])
            ->postJson("/api/financial-accounts/{$rec2}/settle", [
                'amount'            => 400.00,
                'payment_method_id' => $pix['id'],
                'paid_at'           => now()->format('Y-m-d H:i:s'),
            ])->assertCreated();

        $pay2 = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit2->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unit2->id,
                'type'        => 'payable',
                'category'    => 'Materiais',
                'description' => 'Despesa U2',
                'amount'      => 150.00,
                'due_date'    => now()->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit2->id])
            ->postJson("/api/financial-accounts/{$pay2}/settle", [
                'amount'  => 150.00,
                'paid_at' => now()->format('Y-m-d H:i:s'),
            ])->assertCreated();

        // Visão por unidade (Unidade 1)
        $unitReport = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit1->id])
            ->getJson('/api/financial-reports/summary?' . http_build_query([
                'start_date' => now()->startOfMonth()->format('Y-m-d'),
                'end_date'   => now()->endOfMonth()->format('Y-m-d'),
            ]))->assertOk()->json();

        $this->assertEquals(600.0, $unitReport['totals']['total_inflow']);
        $this->assertEquals(0.0, $unitReport['totals']['total_outflow']);
        $this->assertEquals(600.0, $unitReport['totals']['net_cash_flow']);

        // Visão consolidada da organização (soma U1 + U2)
        $consolidated = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit1->id])
            ->getJson('/api/financial-reports/summary?' . http_build_query([
                'start_date'   => now()->startOfMonth()->format('Y-m-d'),
                'end_date'     => now()->endOfMonth()->format('Y-m-d'),
                'consolidated' => 1,
            ]))->assertOk()->json();

        $this->assertEquals(1000.0, $consolidated['totals']['total_inflow']);
        $this->assertEquals(150.0, $consolidated['totals']['total_outflow']);
        $this->assertEquals(850.0, $consolidated['totals']['net_cash_flow']);
        $this->assertCount(2, $consolidated['by_unit']);
        $this->assertCount(1, $consolidated['by_payment_method']);

        // Listagem consolidada de transações
        $txList = $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit1->id])
            ->getJson('/api/financial-reports/transactions?consolidated=1')
            ->assertOk()
            ->json();

        $this->assertCount(3, $txList['data']);
    }

    public function test_summary_report_is_isolated_between_tenants(): void
    {
        $orgA   = $this->createOrganizationWithRoles();
        $unitA  = $this->createUnitForOrg($orgA);
        $adminA = $this->createUserForOrg($orgA, 'admin', [$unitA]);

        $orgB   = $this->createOrganizationWithRoles();
        $unitB  = $this->createUnitForOrg($orgB);
        $adminB = $this->createUserForOrg($orgB, 'admin', [$unitB]);

        $accId = $this->actingAs($adminA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->postJson('/api/financial-accounts', [
                'unit_id'     => $unitA->id,
                'type'        => 'receivable',
                'category'    => 'Consulta',
                'description' => 'Receita de A',
                'amount'      => 999.00,
                'due_date'    => now()->addDays(1)->format('Y-m-d'),
            ])->assertCreated()->json('id');

        $this->actingAs($adminA)->withHeaders(['X-Unit-Id' => $unitA->id])
            ->postJson("/api/financial-accounts/{$accId}/settle", [
                'amount'  => 999.00,
                'paid_at' => now()->format('Y-m-d H:i:s'),
            ])->assertCreated();

        $reportB = $this->actingAs($adminB)->withHeaders(['X-Unit-Id' => $unitB->id])
            ->getJson('/api/financial-reports/summary')->assertOk()->json();
        $this->assertEquals(0.0, $reportB['totals']['total_inflow']);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function createPaymentMethod($admin, $unit, string $name, string $type, float $feePercent = 0): array
    {
        return $this->actingAs($admin)->withHeaders(['X-Unit-Id' => $unit->id])
            ->postJson('/api/payment-methods', [
                'name'        => $name,
                'type'        => $type,
                'fee_percent' => $feePercent,
            ])->assertCreated()->json();
    }
}
