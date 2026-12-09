#!/usr/bin/env bash
set -euo pipefail

# Backup automatizado do PostgreSQL (formato custom comprimido) + anexos privados de prontuário.
# Uso:
#   BACKUP_DIR=./backups RETENTION_DAYS=14 COMPOSE_FILE=docker-compose.prod.yml ./scripts/backup-postgres.sh

BACKUP_DIR="${BACKUP_DIR:-./backups}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
DB_SERVICE="${DB_SERVICE:-db}"
# Usar role de backup dedicada com BYPASSRLS (ex.: postgres), diferente da role de aplicação sem BYPASSRLS
DB_USER="${DB_BACKUP_USER:-${DB_USERNAME:-postgres}}"
DB_NAME="${DB_DATABASE:-saas_clinicas}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"

mkdir -p "${BACKUP_DIR}"

DUMP_FILE="${BACKUP_DIR}/pg_${DB_NAME}_${TIMESTAMP}.dump"
CHECKSUM_FILE="${DUMP_FILE}.sha256"

echo "[$(date -Is)] Iniciando backup do banco ${DB_NAME}..."
docker compose -f "${COMPOSE_FILE}" exec -T "${DB_SERVICE}" \
    pg_dump -U "${DB_USER}" -d "${DB_NAME}" -Fc --no-owner --no-acl > "${DUMP_FILE}"

sha256sum "${DUMP_FILE}" > "${CHECKSUM_FILE}"
echo "[$(date -Is)] Backup concluído: ${DUMP_FILE} ($(du -h "${DUMP_FILE}" | cut -f1))"

# Backup opcional dos anexos privados clínicos (volume local)
if [ "${BACKUP_ATTACHMENTS:-true}" = "true" ]; then
    ATTACH_FILE="${BACKUP_DIR}/private_storage_${TIMESTAMP}.tar.gz"
    docker compose -f "${COMPOSE_FILE}" exec -T backend \
        tar -czf - -C /var/www/html/storage/app private > "${ATTACH_FILE}" || true
    if [ -s "${ATTACH_FILE}" ]; then
        sha256sum "${ATTACH_FILE}" > "${ATTACH_FILE}.sha256"
        echo "[$(date -Is)] Anexos privados salvos em: ${ATTACH_FILE}"
    fi
fi

# Envio opcional para bucket S3 externo (criptografado)
if [ -n "${BACKUP_S3_BUCKET:-}" ] && command -v aws >/dev/null 2>&1; then
    echo "[$(date -Is)] Enviando backup para s3://${BACKUP_S3_BUCKET}/..."
    aws s3 cp "${DUMP_FILE}" "s3://${BACKUP_S3_BUCKET}/db/" --sse AES256
    aws s3 cp "${CHECKSUM_FILE}" "s3://${BACKUP_S3_BUCKET}/db/" --sse AES256
fi

# Rotação de backups antigos
find "${BACKUP_DIR}" -type f \( -name "*.dump" -o -name "*.tar.gz" -o -name "*.sha256" \) -mtime "+${RETENTION_DAYS}" -delete
echo "[$(date -Is)] Retenção aplicada (> ${RETENTION_DAYS} dias removidos)."
