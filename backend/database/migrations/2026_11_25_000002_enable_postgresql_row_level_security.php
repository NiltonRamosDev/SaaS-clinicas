<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const STRICT_TENANT_TABLES = [
        'units',
        'unit_user',
        'patients',
        'roles',
        'permission_role',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::STRICT_TENANT_TABLES as $table) {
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

        // Em users, a leitura/escrita antes da resolução do tenant (login/Sanctum) ocorre
        // quando app.current_organization_id está vazio; quando definido no request autenticado,
        // o PostgreSQL restringe estritamente à organização ativa.
        DB::statement('ALTER TABLE users ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE users FORCE ROW LEVEL SECURITY');
        DB::statement('DROP POLICY IF EXISTS users_tenant_isolation ON users');
        DB::statement("
            CREATE POLICY users_tenant_isolation ON users
            USING (
                COALESCE(NULLIF(current_setting('app.rls_bypass', true), ''), 'off') = 'on'
                OR NULLIF(current_setting('app.current_organization_id', true), '') IS NULL
                OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::bigint
            )
            WITH CHECK (
                COALESCE(NULLIF(current_setting('app.rls_bypass', true), ''), 'off') = 'on'
                OR NULLIF(current_setting('app.current_organization_id', true), '') IS NULL
                OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::bigint
            )
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ([...self::STRICT_TENANT_TABLES, 'users'] as $table) {
            DB::statement("DROP POLICY IF EXISTS {$table}_tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};
