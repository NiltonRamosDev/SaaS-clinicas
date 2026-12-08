#!/usr/bin/env bash
set -euo pipefail

# Restauração controlada de backup PostgreSQL com verificação de integridade SHA-256.
# Uso:
#   ./scripts/restore-postgres.sh ./backups/pg_saas_clinicas_20261207_020000.dump

DUMP_FILE="${1:-}"
COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
DB_SERVICE="${DB_SERVICE:-db}"
DB_USER="${DB_USERNAME:-saas_app}"
TARGET_DB="${TARGET_DB:-${DB_DATABASE:-saas_clinicas}}"

if [ -z "${DUMP_FILE}" ] || [ ! -f "${DUMP_FILE}" ]; then
    echo "Erro: informe o caminho de um arquivo .dump válido." >&2
    exit 1
fi

if [ -f "${DUMP_FILE}.sha256" ]; then
    echo "Verificando integridade SHA-256..."
    sha256sum -c "${DUMP_FILE}.sha256"
fi

if [ "${CONFIRM_RESTORE:-}" != "YES" ]; then
    echo "ATENÇÃO: esta operação sobrescreve o banco '${TARGET_DB}'."
    echo "Para prosseguir, execute com CONFIRM_RESTORE=YES."
    exit 1
fi

echo "[$(date -Is)] Restaurando ${DUMP_FILE} em ${TARGET_DB}..."
docker compose -f "${COMPOSE_FILE}" exec -T "${DB_SERVICE}" \
    pg_restore -U "${DB_USER}" -d "${TARGET_DB}" --clean --if-exists --no-owner --no-acl < "${DUMP_FILE}"

echo "[$(date -Is)] Validando tabelas restauradas..."
docker compose -f "${COMPOSE_FILE}" exec -T "${DB_SERVICE}" \
    psql -U "${DB_USER}" -d "${TARGET_DB}" -c "SELECT count(*) AS organizations FROM organizations; SELECT count(*) AS patients FROM patients;"

echo "[$(date -Is)] Restauração concluída com sucesso."
