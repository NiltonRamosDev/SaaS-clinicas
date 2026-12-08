<?php

use App\Support\PostgresRls;
use App\Support\RoleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TENANT_TABLES = [
        'subscriptions',
        'subscription_invoices',
    ];

    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->text('description')->nullable();
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->decimal('price_yearly', 10, 2)->default(0);
            $table->unsignedInteger('max_users')->nullable(); // null = ilimitado
            $table->unsignedInteger('max_units')->nullable(); // null = ilimitado
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->json('features')->nullable();
            $table->boolean('is_default')->default(false);
            $table->string('status', 20)->default('active'); // active, inactive
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('billing_cycle', 20)->default('monthly'); // monthly, yearly
            $table->string('status', 20)->default('trialing'); // trialing, active, past_due, suspended, cancelled
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 255)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'current_period_end']);
        });

        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->date('due_date');
            $table->timestamp('paid_at')->nullable();
            $table->string('status', 20)->default('pending'); // pending, paid, overdue, cancelled
            $table->string('payment_method', 50)->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['status', 'due_date']);
        });

        $defaultPlanId = $this->seedDefaultPlans();
        $this->provisionExistingOrganizations($defaultPlanId);
        $this->syncPermissions();

        if (DB::getDriverName() === 'pgsql') {
            foreach (self::TENANT_TABLES as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
                DB::statement("DROP POLICY IF EXISTS {$table}_tenant_isolation ON {$table}");
                DB::statement("
                    CREATE POLICY {$table}_tenant_isolation ON {$table}
                    USING (
                        COALESCE(NULLIF(current_setting('app.rls_bypass', true), ''), 'off') = 'on'
                        OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::bigint
                    )
                    WITH CHECK (
                        COALESCE(NULLIF(current_setting('app.rls_bypass', true), ''), 'off') = 'on'
                        OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::bigint
                    )
                ");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::TENANT_TABLES as $table) {
                DB::statement("DROP POLICY IF EXISTS {$table}_tenant_isolation ON {$table}");
                DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
            }
        }

        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }

    private function seedDefaultPlans(): int
    {
        $now = now();
        $starterId = DB::table('plans')->insertGetId([
            'name' => 'Inicial',
            'slug' => 'starter',
            'description' => 'Ideal para clínicas em fase de estruturação.',
            'price_monthly' => 199.00,
            'price_yearly' => 1990.00,
            'max_users' => 15,
            'max_units' => 3,
            'trial_days' => 14,
            'features' => json_encode(['agenda', 'prontuario', 'financeiro', 'relatorios', 'notificacoes_email']),
            'is_default' => true,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('plans')->insert([
            [
                'name' => 'Profissional',
                'slug' => 'professional',
                'description' => 'Para clínicas em expansão com múltiplas unidades e equipes.',
                'price_monthly' => 499.00,
                'price_yearly' => 4990.00,
                'max_users' => 50,
                'max_units' => 10,
                'trial_days' => 14,
                'features' => json_encode(['agenda', 'prontuario', 'financeiro', 'relatorios', 'notificacoes_email', 'suporte_prioritario']),
                'is_default' => false,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'description' => 'Redes de clínicas com usuários e unidades ilimitados.',
                'price_monthly' => 999.00,
                'price_yearly' => 9990.00,
                'max_users' => null,
                'max_units' => null,
                'trial_days' => 30,
                'features' => json_encode(['agenda', 'prontuario', 'financeiro', 'relatorios', 'notificacoes_email', 'suporte_dedicado']),
                'is_default' => false,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        return $starterId;
    }

    private function provisionExistingOrganizations(int $defaultPlanId): void
    {
        $now = now();
        PostgresRls::withoutRls(function () use ($defaultPlanId, $now) {
            $orgs = DB::table('organizations')->select('id')->get();
            foreach ($orgs as $org) {
                $exists = DB::table('subscriptions')->where('organization_id', $org->id)->exists();
                if (!$exists) {
                    DB::table('subscriptions')->insert([
                        'organization_id' => $org->id,
                        'plan_id' => $defaultPlanId,
                        'billing_cycle' => 'monthly',
                        'status' => 'trialing',
                        'trial_ends_at' => $now->copy()->addDays(14),
                        'current_period_start' => $now,
                        'current_period_end' => $now->copy()->addDays(14),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        });
    }

    private function syncPermissions(): void
    {
        $now = now();
        $permissionIdsByName = DB::table('permissions')->pluck('id', 'name')->all();

        foreach (RoleCatalog::permissions() as $permission) {
            if (!isset($permissionIdsByName[$permission['name']])) {
                $permissionIdsByName[$permission['name']] = DB::table('permissions')->insertGetId([
                    'name' => $permission['name'],
                    'label' => $permission['label'],
                    'module' => $permission['module'],
                    'description' => $permission['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        PostgresRls::withoutRls(function () use ($permissionIdsByName, $now) {
            $defaultRoles = RoleCatalog::defaultRoles();
            foreach (DB::table('organizations')->select('id')->get() as $organization) {
                foreach ($defaultRoles as $slug => $definition) {
                    $role = DB::table('roles')
                        ->where('organization_id', $organization->id)
                        ->where('slug', $slug)
                        ->first();

                    if (!$role) {
                        continue;
                    }

                    $desired = $definition['permissions'] === '*'
                        ? array_keys($permissionIdsByName)
                        : $definition['permissions'];

                    $existing = DB::table('permission_role')
                        ->where('organization_id', $organization->id)
                        ->where('role_id', $role->id)
                        ->pluck('permission_id')
                        ->all();

                    $rows = [];
                    foreach ($desired as $name) {
                        $permId = $permissionIdsByName[$name] ?? null;
                        if ($permId && str_starts_with($name, 'subscription.') && !in_array($permId, $existing, true)) {
                            $rows[] = [
                                'organization_id' => $organization->id,
                                'role_id' => $role->id,
                                'permission_id' => $permId,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    if ($rows !== []) {
                        DB::table('permission_role')->insert($rows);
                    }
                }
            }
        });
    }
};
