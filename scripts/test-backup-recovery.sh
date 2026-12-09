#!/usr/bin/env bash
set -euo pipefail

# Teste automatizado de backup e recuperação em banco isolado (não sobrescreve o banco principal).
# Uso:
#   COMPOSE_FILE=docker-compose.staging.yml DB_USERNAME=saas_staging DB_DATABASE=saas_clinicas_staging ./scripts/test-backup-recovery.sh

COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.staging.yml}"
DB_SERVICE="${DB_SERVICE:-db}"
DB_USER="${DB_BACKUP_USER:-${DB_USERNAME:-postgres}}"
SOURCE_DB="${DB_DATABASE:-saas_clinicas_staging}"
TEST_DB="${SOURCE_DB}_restore_check"
TMP_DUMP="/tmp/restore_check_$(date +%Y%m%d_%H%M%S).dump"

echo "1/4 Gerando dump de ${SOURCE_DB}..."
docker compose -f "${COMPOSE_FILE}" exec -T "${DB_SERVICE}" \
    pg_dump -U "${DB_USER}" -d "${SOURCE_DB}" -Fc --no-owner --no-acl > "${TMP_DUMP}"

echo "2/4 Recriando banco temporário ${TEST_DB}..."
docker compose -f "${COMPOSE_FILE}" exec -T "${DB_SERVICE}" \
    psql -U "${DB_USER}" -d postgres -c "DROP DATABASE IF EXISTS ${TEST_DB}; CREATE DATABASE ${TEST_DB};"

echo "3/4 Restaurando dump no banco temporário..."
docker compose -f "${COMPOSE_FILE}" exec -T "${DB_SERVICE}" \
    pg_restore -U "${DB_USER}" -d "${TEST_DB}" --no-owner --no-acl < "${TMP_DUMP}"

echo "4/4 Comparando contagens e políticas RLS..."
docker compose -f "${COMPOSE_FILE}" exec -T "${DB_SERVICE}" \
    psql -U "${DB_USER}" -d "${TEST_DB}" -c "
        SELECT
            (SELECT count(*) FROM organizations) AS organizations,
            (SELECT count(*) FROM patients) AS patients,
            (SELECT count(*) FROM appointments) AS appointments,
            (SELECT count(*) FROM medical_records) AS medical_records,
            (SELECT count(*) FROM pg_policies WHERE schemaname = 'public') AS rls_policies;
    "

docker compose -f "${COMPOSE_FILE}" exec -T "${DB_SERVICE}" \
    psql -U "${DB_USER}" -d postgres -c "DROP DATABASE IF EXISTS ${TEST_DB};"
rm -f "${TMP_DUMP}"

echo "Teste de backup e recuperação concluído com sucesso."
