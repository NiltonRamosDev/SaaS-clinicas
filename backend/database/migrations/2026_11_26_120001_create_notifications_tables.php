<?php

use App\Support\PostgresRls;
use App\Support\RoleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            // LGPD: o paciente pode recusar o recebimento de comunicações automáticas.
            $table->boolean('accepts_notifications')->default(true)->after('email');
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->string('type', 40);      // appointment_created, appointment_confirmed, appointment_reminder, appointment_cancelled, appointment_rescheduled
            $table->string('channel', 20);   // mail, whatsapp
            $table->string('recipient', 255)->nullable();
            $table->string('subject', 255);
            $table->text('body');
            $table->string('status', 20)->default('pending'); // pending, sent, failed, skipped
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->string('dedupe_key', 191);
            $table->timestamps();

            $table->unique(['organization_id', 'dedupe_key']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'appointment_id']);
            $table->index(['organization_id', 'created_at']);
        });

        $this->syncPermissions();

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE notification_logs ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE notification_logs FORCE ROW LEVEL SECURITY');
            DB::statement('DROP POLICY IF EXISTS notification_logs_tenant_isolation ON notification_logs');
            DB::statement("
                CREATE POLICY notification_logs_tenant_isolation ON notification_logs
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

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS notification_logs_tenant_isolation ON notification_logs');
        }

        Schema::dropIfExists('notification_logs');

        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('accepts_notifications');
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
                        if ($permId && str_starts_with($name, 'notifications.') && !in_array($permId, $existing, true)) {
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
