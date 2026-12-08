/**
 * Script de teste de carga (k6) para homologação/pré-produção.
 *
 * Pré-requisitos:
 *   - Instalar k6 (https://k6.io)
 *   - Apontar BASE_URL para o ambiente de homologação (NUNCA rodar carga destrutiva em produção)
 *
 * Exemplo de execução:
 *   k6 run -e BASE_URL=https://staging.suaclinica.com.br -e BEARER_TOKEN=seu_token -e UNIT_ID=1 scripts/load-test-k6.js
 */
import http from 'k6/http'
import { check, sleep } from 'k6'

export const options = {
  stages: [
    { duration: '30s', target: 10 }, // aquecimento
    { duration: '1m', target: 30 },  // carga sustentada
    { duration: '30s', target: 50 }, // pico moderado
    { duration: '30s', target: 0 },  // desaquecimento
  ],
  thresholds: {
    http_req_failed: ['rate<0.01'],   // < 1% de falhas
    http_req_duration: ['p(95)<500'], // p95 abaixo de 500ms
  },
}

const BASE_URL = __ENV.BASE_URL || 'http://localhost:8000'
const TOKEN = __ENV.BEARER_TOKEN || ''
const UNIT_ID = __ENV.UNIT_ID || '1'

export default function () {
  const health = http.get(`${BASE_URL}/api/health`)
  check(health, { 'health status 200': (r) => r.status === 200 })

  if (TOKEN) {
    const headers = {
      Authorization: `Bearer ${TOKEN}`,
      Accept: 'application/json',
      'X-Unit-Id': UNIT_ID,
    }

    const patients = http.get(`${BASE_URL}/api/patients`, { headers })
    check(patients, { 'patients 200': (r) => r.status === 200 })

    const appointments = http.get(`${BASE_URL}/api/appointments`, { headers })
    check(appointments, { 'appointments 200': (r) => r.status === 200 })

    const overview = http.get(`${BASE_URL}/api/reports/overview`, { headers })
    check(overview, { 'reports overview 200': (r) => r.status === 200 })
  }

  sleep(1)
}
