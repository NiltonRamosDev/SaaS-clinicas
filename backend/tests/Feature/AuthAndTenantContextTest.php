<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Concerns\BuildsTenantFixtures;
use Tests\TestCase;

class AuthAndTenantContextTest extends TestCase
{
    use RefreshDatabase;
    use BuildsTenantFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('127.0.0.1');
    }

    public function test_user_can_login_receive_context_payload_and_logout(): void
    {
        $org = $this->createOrganizationWithRoles(['name' => 'Clínica Alpha']);
        $unit = $this->createUnitForOrg($org, ['name' => 'Unidade Matriz']);
        $user = $this->createUserForOrg($org, 'owner', [$unit], [
            'email' => 'owner@alpha.test',
            'password' => 'secret1234',
        ]);

        $loginResponse = $this->postJson('/login', [
            'email' => 'owner@alpha.test',
            'password' => 'secret1234',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.organization.name', 'Clínica Alpha')
            ->assertJsonPath('user.role', 'owner')
            ->assertJsonPath('user.units.0.id', $unit->id);

        $this->assertContains('patients.view', $loginResponse->json('user.permissions'));

        $this->actingAs($user)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('units.0.name', 'Unidade Matriz');

        $this->postJson('/logout')
            ->assertOk();
    }

    public function test_inactive_user_and_inactive_organization_are_blocked_on_login_and_api(): void
    {
        $org = $this->createOrganizationWithRoles();
        $unit = $this->createUnitForOrg($org);

        $inactiveUser = $this->createUserForOrg($org, 'staff', [$unit], [
            'email' => 'inativo@clinica.test',
            'password' => 'secret1234',
            'status' => 'inactive',
        ]);

        $this->postJson('/login', [
            'email' => 'inativo@clinica.test',
            'password' => 'secret1234',
        ])->assertStatus(403);

        $this->actingAs($inactiveUser)
            ->getJson('/api/user')
            ->assertStatus(403);

        $inactiveOrg = $this->createOrganizationWithRoles(['status' => 'inactive']);
        $userInInactiveOrg = $this->createUserForOrg($inactiveOrg, 'owner', [], [
            'email' => 'orginativa@clinica.test',
            'password' => 'secret1234',
        ]);

        $this->postJson('/login', [
            'email' => 'orginativa@clinica.test',
            'password' => 'secret1234',
        ])->assertStatus(403);

        $this->actingAs($userInInactiveOrg)
            ->getJson('/api/user')
            ->assertStatus(403);

        $orphanUser = User::create([
            'name' => 'Sem Org',
            'email' => 'semorg@clinica.test',
            'password' => 'secret1234',
            'role' => 'staff',
            'status' => 'active',
        ]);

        $this->actingAs($orphanUser)
            ->getJson('/api/user')
            ->assertStatus(403);
    }

    public function test_unit_header_validation_and_unit_access_enforcement(): void
    {
        $orgA = $this->createOrganizationWithRoles();
        $unitA1 = $this->createUnitForOrg($orgA, ['name' => 'Unidade A1']);
        $unitA2 = $this->createUnitForOrg($orgA, ['name' => 'Unidade A2']);
        $inactiveUnit = $this->createUnitForOrg($orgA, ['name' => 'Inativa', 'status' => 'inactive']);

        $orgB = $this->createOrganizationWithRoles();
        $unitB = $this->createUnitForOrg($orgB, ['name' => 'Unidade B']);

        // Usuário vinculado apenas à unitA1
        $user = $this->createUserForOrg($orgA, 'receptionist', [$unitA1]);

        // Unidade autorizada funciona
        $this->actingAs($user)
            ->withHeader('X-Unit-Id', (string) $unitA1->id)
            ->getJson('/api/patients')
            ->assertOk();

        // Unidade da mesma organização sem vínculo no pivô deve retornar 403
        $this->actingAs($user)
            ->withHeader('X-Unit-Id', (string) $unitA2->id)
            ->getJson('/api/patients')
            ->assertStatus(403);

        // Unidade inativa deve retornar 403
        $this->actingAs($user)
            ->withHeader('X-Unit-Id', (string) $inactiveUnit->id)
            ->getJson('/api/patients')
            ->assertStatus(403);

        // Unidade de outra organização deve retornar 403
        $this->actingAs($user)
            ->withHeader('X-Unit-Id', (string) $unitB->id)
            ->getJson('/api/patients')
            ->assertStatus(403);

        // Cabeçalho inválido deve retornar 403
        $this->actingAs($user)
            ->withHeader('X-Unit-Id', 'abc')
            ->getJson('/api/patients')
            ->assertStatus(403);

        // Usuário sem nenhuma unidade ativa vinculada é bloqueado nas rotas operacionais mesmo sem X-Unit-Id
        $userWithoutUnits = $this->createUserForOrg($orgA, 'receptionist', []);
        $this->actingAs($userWithoutUnits)
            ->getJson('/api/patients')
            ->assertStatus(403);
    }
}
