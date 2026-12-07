<?php

use App\Support\PostgresRls;
use App\Support\RoleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CLINICAL_TENANT_TABLES = [
        'specialties',
        'services',
        'service_unit',
        'rooms',
        'professionals',
        'professional_specialty',
        'professional_service',
        'professional_unit',
        'professional_schedules',
        'appointments',
        'medical_records',
        'medical_record_attachments',
        'medical_record_audits',
    ];

    public function up(): void
    {
        $this->syncCatalogPermissionsAndRoles();

        if (DB::getDriverName() === 'pgsql') {
            foreach (self::CLINICAL_TENANT_TABLES as $table) {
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
            foreach (self::CLINICAL_TENANT_TABLES as $table) {
                DB::statement("DROP POLICY IF EXISTS {$table}_tenant_isolation ON {$table}");
                DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
            }
        }
    }

    private function syncCatalogPermissionsAndRoles(): void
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
                        $roleId = DB::table('roles')->insertGetId([
                            'organization_id' => $organization->id,
                            'name' => $definition['name'],
                            'slug' => $slug,
                            'description' => $definition['description'],
                            'is_system' => $definition['is_system'],
                            'status' => 'active',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    } else {
                        $roleId = $role->id;
                    }

                    $desiredNames = $definition['permissions'] === '*'
                        ? array_keys($permissionIdsByName)
                        : $definition['permissions'];

                    $existingPermissionIds = DB::table('permission_role')
                        ->where('organization_id', $organization->id)
                        ->where('role_id', $roleId)
                        ->pluck('permission_id')
                        ->all();

                    $toInsert = [];
                    foreach ($desiredNames as $name) {
                        $permId = $permissionIdsByName[$name] ?? null;
                        if ($permId && !in_array($permId, $existingPermissionIds, true)) {
                            // Para perfis já existentes, adiciona apenas permissões novas da Parte 2
                            // (mantendo intactas eventuais customizações de permissões da Parte 1).
                            $isPart2Permission = str_starts_with($name, 'professionals.')
                                || str_starts_with($name, 'specialties.')
                                || str_starts_with($name, 'services.')
                                || str_starts_with($name, 'rooms.')
                                || str_starts_with($name, 'appointments.')
                                || str_starts_with($name, 'medical_records.');

                            if (!$role || $isPart2Permission) {
                                $toInsert[] = [
                                    'organization_id' => $organization->id,
                                    'role_id' => $roleId,
                                    'permission_id' => $permId,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ];
                            }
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
