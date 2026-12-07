<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

final class PostgresRls
{
    public static function isPostgres(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    /**
     * Define a organização ativa na sessão PostgreSQL para aplicação das políticas de RLS.
     */
    public static function setOrganization(?int $organizationId): void
    {
        if (!self::isPostgres()) {
            return;
        }

        $value = $organizationId !== null ? (string) $organizationId : '';

        DB::statement("SELECT set_config('app.current_organization_id', ?, false)", [$value]);
    }

    /**
     * Limpa as variáveis de sessão de RLS na conexão PostgreSQL.
     */
    public static function reset(): void
    {
        if (!self::isPostgres()) {
            return;
        }

        try {
            DB::statement("SELECT set_config('app.current_organization_id', '', false)");
            DB::statement("SELECT set_config('app.rls_bypass', 'off', false)");
        } catch (Throwable) {
            // Evita mascarar erro original caso uma transação PostgreSQL esteja abortada (25P02).
        }
    }

    /**
     * Executa uma rotina administrativa/sistema com bypass temporário de RLS, restaurando o estado anterior.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function withoutRls(callable $callback): mixed
    {
        if (!self::isPostgres()) {
            return $callback();
        }

        $previousBypass = DB::selectOne("SELECT current_setting('app.rls_bypass', true) AS val")?->val ?? 'off';

        DB::statement("SELECT set_config('app.rls_bypass', 'on', false)");

        try {
            return $callback();
        } finally {
            DB::statement("SELECT set_config('app.rls_bypass', ?, false)", [$previousBypass !== '' ? $previousBypass : 'off']);
        }
    }
}
