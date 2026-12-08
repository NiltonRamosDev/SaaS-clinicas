#!/usr/bin/env bash
set -euo pipefail

# Script simples de monitoramento externo (pode ser usado por cron/UptimeRobot/Zabbix).
BASE_URL="${1:-http://localhost:8000}"

STATUS_CODE="$(curl -sS -o /tmp/health_resp.json -w "%{http_code}" "${BASE_URL}/api/health")"

if [ "${STATUS_CODE}" != "200" ]; then
    echo "ALERTA: ${BASE_URL}/api/health retornou HTTP ${STATUS_CODE}"
    cat /tmp/health_resp.json 2>/dev/null || true
    exit 1
fi

echo "OK (HTTP 200): $(cat /tmp/health_resp.json)"
