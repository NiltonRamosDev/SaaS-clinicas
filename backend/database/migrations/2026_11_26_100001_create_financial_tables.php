<?php

use App\Support\PostgresRls;
use App\Support\RoleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FINANCIAL_TENANT_TABLES = [
        'payment_methods',
        'financial_accounts',
        'financial_transactions',
    ];

    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('type', 30)->default('other'); // cash, pix, credit_card, debit_card, bank_transfer, boleto, insurance, other
            $table->decimal('fee_percent', 5, 2)->default(0);
            $table->unsignedSmallInteger('settlement_days')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('financial_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('type', 20); // receivable, payable
            $table->string('category', 80);
            $table->string('description', 255);
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('professional_id')->nullable()->constrained('professionals')->nullOnDelete();
            $table->string('counterparty_name', 150)->nullable();
            $table->decimal('amount', 12, 2);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('fine_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->date('due_date');
            $table->timestamp('paid_at')->nullable();
            $table->string('status', 20)->default('pending'); // pending, partial, paid, overdue, cancelled
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'type', 'status']);
            $table->index(['organization_id', 'unit_id', 'due_date']);
            $table->index(['organization_id', 'appointment_id']);
        });

        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('financial_account_id')->constrained('financial_accounts')->cascadeOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $table->string('type', 20); // inflow, outflow
            $table->decimal('amount', 12, 2);
            $table->decimal('fee_amount', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2);
            $table->timestamp('paid_at');
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'unit_id', 'paid_at']);
            $table->index(['organization_id', 'type', 'paid_at']);
        });

        $this->syncFinancialPermissionsAndRoles();

        if (DB::getDriverName() === 'pgsql') {
            foreach (self::FINANCIAL_TENANT_TABLES as $table) {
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
            foreach (self::FINANCIAL_TENANT_TABLES as $table) {
                DB::statement("DROP POLICY IF EXISTS {$table}_tenant_isolation ON {$table}");
                DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
            }
        }

        Schema::dropIfExists('financial_transactions');
        Schema::dropIfExists('financial_accounts');
        Schema::dropIfExists('payment_methods');
    }

    private function syncFinancialPermissionsAndRoles(): void
    {
        $now = now();
        $permissionIdsByName = DB::table('permissions')->pluck('id', 'name')->all();

        foreach (RoleCatalog::permissions() as $permission) {
            if (!isset($permissionIdsByName[$permission['name']])) {
                $id = DB::table('permissions')->insertGetId([
                    'name' => $permission['name'],
                    'label' => $permission['label'],
                    'module' => $permission['module'],
                    'description' => $permission['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $permissionIdsByName[$permission['name']] = $id;
            }
        }

        PostgresRls::withoutRls(function () use ($permissionIdsByName, $now) {
            $organizations = DB::table('organizations')->select('id')->get();
            $defaultRoles = RoleCatalog::defaultRoles();

            foreach ($organizations as $organization) {
                foreach ($defaultRoles as $slug => $definition) {
                    $role = DB::table('roles')
                        ->where('organization_id', $organization->id)
                        ->where('slug', $slug)
                        ->first();

                    if (!$role) {
                        continue;
                    }

                    $desiredNames = $definition['permissions'] === '*'
                        ? array_keys($permissionIdsByName)
                        : $definition['permissions'];

                    $existingPermissionIds = DB::table('permission_role')
                        ->where('organization_id', $organization->id)
                        ->where('role_id', $role->id)
                        ->pluck('permission_id')
                        ->all();

                    $toInsert = [];
                    foreach ($desiredNames as $name) {
                        $permId = $permissionIdsByName[$name] ?? null;
                        if ($permId && str_starts_with($name, 'finance.') && !in_array($permId, $existingPermissionIds, true)) {
                            $toInsert[] = [
                                'organization_id' => $organization->id,
                                'role_id' => $role->id,
                                'permission_id' => $permId,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    if ($toInsert !== []) {
                        DB::table('permission_role')->insert($toInsert);
                    }
                }
            }
        });
    }
};
