<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_plans_endpoint_lists_active_plans_without_auth(): void
    {
        $res = $this->getJson('/api/public/plans')
            ->assertOk()
            ->json('data');

        $this->assertGreaterThanOrEqual(3, count($res));
        $slugs = array_column($res, 'slug');
        $this->assertContains('starter', $slugs);
        $this->assertContains('professional', $slugs);
        $this->assertContains('enterprise', $slugs);
    }

    public function test_self_service_registration_provisions_org_unit_owner_trial_and_isolates_tenants(): void
    {
        $res = $this->postJson('/register', [
            'clinic_name'           => 'Clínica Aurora Saúde',
            'unit_name'             => 'Matriz Jardins',
            'document'              => '11222333000181',
            'phone'                 => '11988887777',
            'owner_name'            => 'Dra. Camila Nogueira',
            'email'                 => 'camila@aurorasaude.test',
            'password'              => 'SenhaForte123!',
            'password_confirmation' => 'SenhaForte123!',
            'plan_slug'             => 'professional',
        ])->assertCreated()->json();

        $this->assertSame('owner', $res['user']['role']);
        $this->assertSame('Clínica Aurora Saúde', $res['user']['organization']['name']);
        $this->assertSame('trialing', $res['user']['subscription']['status']);
        $this->assertSame('Profissional', $res['user']['subscription']['plan_name']);
        $this->assertCount(1, $res['user']['units']);
        $this->assertSame('Matriz Jardins', $res['user']['units'][0]['name']);

        // Já está autenticado e consegue consultar sua assinatura e formas de pagamento padrão
        $this->getJson('/api/subscription')
            ->assertOk()
            ->assertJsonPath('subscription.status', 'trialing')
            ->assertJsonPath('usage.users.active', 1)
            ->assertJsonPath('usage.units.active', 1);

        $methods = $this->getJson('/api/payment-methods')->assertOk()->json('data');
        $this->assertNotEmpty($methods);

        // E-mail duplicado deve falhar com 422
        $this->postJson('/register', [
            'clinic_name'           => 'Outra Clínica',
            'owner_name'            => 'Outro Dono',
            'email'                 => 'camila@aurorasaude.test',
            'password'              => 'SenhaForte123!',
            'password_confirmation' => 'SenhaForte123!',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }
}
