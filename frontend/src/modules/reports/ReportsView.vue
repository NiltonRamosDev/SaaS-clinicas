<script setup>
import { ref, onMounted } from 'vue'
import reportService from '@/services/reportService'
import unitService from '@/services/unitService'

const loading = ref(false)
const errorMsg = ref('')
const report = ref(null)
const units = ref([])
const activeTab = ref('professionals')

const today = new Date()
const firstDay = new Date(today.getFullYear(), today.getMonth(), 1).toISOString().slice(0, 10)
const todayStr = today.toISOString().slice(0, 10)

const filterStartDate = ref(firstDay)
const filterEndDate = ref(todayStr)
const filterUnitId = ref(null)
const consolidated = ref(true)

function fmtCurrency(v) {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
}

function fmtPercent(v) {
  if (v === null || v === undefined) return 'Sem grade'
  return `${Number(v).toFixed(1)}%`
}

function fmtHours(minutes) {
  const mins = Number(minutes || 0)
  const h = Math.floor(mins / 60)
  const m = mins % 60
  return m > 0 ? `${h}h ${m}m` : `${h}h`
}

function occupancyColor(rate) {
  if (rate === null || rate === undefined) return 'default'
  if (rate >= 75) return 'success'
  if (rate >= 40) return 'warning'
  return 'error'
}

async function loadReport() {
  loading.value = true
  errorMsg.value = ''
  try {
    const params = {
      start_date: filterStartDate.value,
      end_date: filterEndDate.value,
    }
    if (filterUnitId.value) {
      params.unit_id = filterUnitId.value
    } else if (consolidated.value) {
      params.consolidated = 1
    }
    report.value = await reportService.overview(params)
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Não foi possível carregar os indicadores gerenciais.'
  } finally {
    loading.value = false
  }
}

function exportCsv() {
  if (!report.value) return
  const rows = [
    ['Unidade', 'Agendamentos', 'Concluídos', 'Cancelados', 'Faltas', 'Taxa Cancelamento (%)', 'Taxa Faltas (%)', 'Entradas (R$)', 'Saídas (R$)', 'Saldo (R$)'],
    ...(report.value.by_unit || []).map((u) => [
      u.unit_name,
      u.appointments_total,
      u.completed,
      u.cancelled,
      u.no_show,
      u.cancellation_rate,
      u.no_show_rate,
      u.inflow ?? '',
      u.outflow ?? '',
      u.net_cash_flow ?? '',
    ]),
  ]
  const csv = rows.map((r) => r.map((v) => `"${String(v).replaceAll('"', '""')}"`).join(';')).join('\n')
  const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `indicadores-${filterStartDate.value}-a-${filterEndDate.value}.csv`
  link.click()
  URL.revokeObjectURL(url)
}

onMounted(async () => {
  try {
    const unitsRes = await unitService.list()
    units.value = unitsRes.data ?? unitsRes
  } catch {
    units.value = []
  }
  await loadReport()
})
</script>

<template>
  <v-container fluid class="pa-6">
    <!-- Cabeçalho -->
    <div class="d-flex flex-wrap align-center mb-6 gap-3">
      <div>
        <h1 class="text-h6 font-weight-bold">Relatórios e Indicadores Gerenciais</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Pacientes, agendamentos, atendimentos, cancelamentos, ocupação e faturamento por unidade ou consolidado.
        </p>
      </div>
      <v-spacer />
      <v-btn
        variant="outlined"
        prepend-icon="mdi-download"
        :disabled="!report"
        @click="exportCsv"
      >
        Exportar CSV
      </v-btn>
    </div>

    <!-- Filtros -->
    <v-card class="mb-4" variant="outlined" rounded="lg">
      <v-card-text>
        <v-row dense align="center">
          <v-col cols="12" sm="6" md="3">
            <v-select
              v-model="filterUnitId"
              :items="units"
              item-title="name"
              item-value="id"
              label="Unidade (vazio = consolidado)"
              density="compact"
              hide-details
              clearable
            />
          </v-col>
          <v-col cols="12" sm="6" md="2">
            <v-text-field v-model="filterStartDate" label="De" type="date" density="compact" hide-details />
          </v-col>
          <v-col cols="12" sm="6" md="2">
            <v-text-field v-model="filterEndDate" label="Até" type="date" density="compact" hide-details />
          </v-col>
          <v-col cols="12" sm="6" md="3">
            <v-switch
              v-model="consolidated"
              :disabled="!!filterUnitId"
              label="Visão consolidada da organização"
              color="primary"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="auto">
            <v-btn color="primary" variant="flat" prepend-icon="mdi-refresh" :loading="loading" @click="loadReport">
              Atualizar
            </v-btn>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <v-alert v-if="errorMsg" type="error" variant="tonal" density="compact" class="mb-4">
      {{ errorMsg }}
    </v-alert>

    <v-progress-linear v-if="loading" indeterminate color="primary" class="mb-4" />

    <template v-if="report">
      <!-- Bloco 1: KPIs Clínicos e Operacionais -->
      <v-row dense class="mb-4">
        <v-col cols="12" sm="6" md="3">
          <v-card class="pa-4" rounded="lg" color="primary" variant="tonal">
            <div class="text-caption">Pacientes Ativos / Total</div>
            <div class="text-h6 font-weight-bold">
              {{ report.patients.active }} / {{ report.patients.total }}
            </div>
            <div class="text-caption mt-1">
              Novos no período: <strong>{{ report.patients.new_in_period }}</strong> · Atendidos únicos: <strong>{{ report.patients.unique_attended_in_period }}</strong>
            </div>
          </v-card>
        </v-col>

        <v-col cols="12" sm="6" md="3">
          <v-card class="pa-4" rounded="lg" color="info" variant="tonal">
            <div class="text-caption">Agendamentos e Atendimentos</div>
            <div class="text-h6 font-weight-bold">
              {{ report.appointments.total }} agend. · {{ report.attendances.completed_appointments }} concl.
            </div>
            <div class="text-caption mt-1">
              Taxa de conclusão: <strong>{{ fmtPercent(report.appointments.completion_rate) }}</strong> · Prontuários finalizados: <strong>{{ report.attendances.medical_records_finalized }}</strong>
            </div>
          </v-card>
        </v-col>

        <v-col cols="12" sm="6" md="3">
          <v-card class="pa-4" rounded="lg" color="warning" variant="tonal">
            <div class="text-caption">Cancelamentos e Faltas (No-show)</div>
            <div class="text-h6 font-weight-bold">
              {{ report.appointments.by_status.cancelled }} canc. · {{ report.appointments.by_status.no_show }} faltas
            </div>
            <div class="text-caption mt-1">
              Cancel.: <strong>{{ fmtPercent(report.appointments.cancellation_rate) }}</strong> · Faltas: <strong>{{ fmtPercent(report.appointments.no_show_rate) }}</strong>
            </div>
          </v-card>
        </v-col>

        <v-col cols="12" sm="6" md="3">
          <v-card class="pa-4" rounded="lg" color="teal" variant="tonal">
            <div class="text-caption">Ocupação Média</div>
            <div class="text-h6 font-weight-bold">
              Prof.: {{ fmtPercent(report.occupancy.overall_professional_occupancy_rate) }}
            </div>
            <div class="text-caption mt-1">
              Salas (ref. 8h/dia útil): <strong>{{ fmtPercent(report.occupancy.overall_room_occupancy_rate) }}</strong>
            </div>
          </v-card>
        </v-col>
      </v-row>

      <!-- Bloco 2: KPIs de Faturamento (se autorizado) -->
      <v-row dense class="mb-6" v-if="report.revenue">
        <v-col cols="12" sm="6" md="3">
          <v-card class="pa-4" rounded="lg" color="success" variant="tonal">
            <div class="text-caption">Faturamento (Entradas Brutas)</div>
            <div class="text-h6 font-weight-bold">{{ fmtCurrency(report.revenue.total_inflow) }}</div>
            <div class="text-caption mt-1">
              Líquido (após taxas): <strong>{{ fmtCurrency(report.revenue.total_inflow_net) }}</strong>
            </div>
          </v-card>
        </v-col>
        <v-col cols="12" sm="6" md="3">
          <v-card class="pa-4" rounded="lg" color="error" variant="tonal">
            <div class="text-caption">Saídas (Pagamentos)</div>
            <div class="text-h6 font-weight-bold">{{ fmtCurrency(report.revenue.total_outflow) }}</div>
          </v-card>
        </v-col>
        <v-col cols="12" sm="6" md="3">
          <v-card class="pa-4" rounded="lg" variant="outlined">
            <div class="text-caption text-medium-emphasis">Saldo Líquido do Período</div>
            <div
              class="text-h6 font-weight-bold"
              :class="report.revenue.net_cash_flow >= 0 ? 'text-success' : 'text-error'"
            >
              {{ fmtCurrency(report.revenue.net_cash_flow) }}
            </div>
          </v-card>
        </v-col>
        <v-col cols="12" sm="6" md="3">
          <v-card class="pa-4" rounded="lg" variant="outlined">
            <div class="text-caption text-medium-emphasis">Ticket Médio por Atendimento</div>
            <div class="text-h6 font-weight-bold">{{ fmtCurrency(report.revenue.average_ticket) }}</div>
            <div class="text-caption text-medium-emphasis mt-1">
              Em aberto: {{ fmtCurrency(report.revenue.pending_receivable) }}
            </div>
          </v-card>
        </v-col>
      </v-row>

      <!-- Detalhamento em Abas -->
      <v-card rounded="lg" elevation="0" border>
        <v-tabs v-model="activeTab" color="primary">
          <v-tab value="professionals">Ocupação de Profissionais</v-tab>
          <v-tab value="rooms">Ocupação de Salas</v-tab>
          <v-tab value="units">Comparativo por Unidade</v-tab>
          <v-tab value="status">Distribuição de Agendamentos</v-tab>
        </v-tabs>
        <v-divider />

        <v-window v-model="activeTab">
          <!-- Ocupação Profissionais -->
          <v-window-item value="professionals">
            <v-table density="comfortable">
              <thead>
                <tr>
                  <th>Profissional</th>
                  <th>Registro</th>
                  <th class="text-right">Agend.</th>
                  <th class="text-right">Concluídos</th>
                  <th class="text-right">Cancel.</th>
                  <th class="text-right">Faltas</th>
                  <th class="text-right">Horas Ocupadas</th>
                  <th class="text-right">Grade Disponível</th>
                  <th class="text-right">Ocupação</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="p in report.occupancy.professionals" :key="p.professional_id">
                  <td class="font-weight-medium">{{ p.professional_name }}</td>
                  <td class="text-medium-emphasis">{{ p.council || '-' }}</td>
                  <td class="text-right">{{ p.appointments_count }}</td>
                  <td class="text-right text-success">{{ p.completed_count }}</td>
                  <td class="text-right text-warning">{{ p.cancelled_count }}</td>
                  <td class="text-right text-error">{{ p.no_show_count }}</td>
                  <td class="text-right">{{ fmtHours(p.scheduled_minutes) }}</td>
                  <td class="text-right">{{ fmtHours(p.available_minutes) }}</td>
                  <td class="text-right">
                    <v-chip :color="occupancyColor(p.occupancy_rate)" variant="tonal" size="small">
                      {{ fmtPercent(p.occupancy_rate) }}
                    </v-chip>
                  </td>
                </tr>
                <tr v-if="!report.occupancy.professionals.length">
                  <td colspan="9" class="text-center text-medium-emphasis py-6">
                    Nenhum profissional ativo encontrado para o filtro selecionado.
                  </td>
                </tr>
              </tbody>
            </v-table>
          </v-window-item>

          <!-- Ocupação Salas -->
          <v-window-item value="rooms">
            <v-table density="comfortable">
              <thead>
                <tr>
                  <th>Sala</th>
                  <th>Unidade</th>
                  <th>Tipo</th>
                  <th class="text-right">Agend.</th>
                  <th class="text-right">Concluídos</th>
                  <th class="text-right">Tempo Ocupado</th>
                  <th class="text-right">Ref. Período</th>
                  <th class="text-right">Ocupação</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in report.occupancy.rooms" :key="r.room_id">
                  <td class="font-weight-medium">{{ r.room_name }}</td>
                  <td>{{ r.unit_name || '-' }}</td>
                  <td>{{ r.room_type }}</td>
                  <td class="text-right">{{ r.appointments_count }}</td>
                  <td class="text-right text-success">{{ r.completed_count }}</td>
                  <td class="text-right">{{ fmtHours(r.occupied_minutes) }}</td>
                  <td class="text-right">{{ fmtHours(r.reference_minutes) }}</td>
                  <td class="text-right">
                    <v-chip :color="occupancyColor(r.occupancy_rate)" variant="tonal" size="small">
                      {{ fmtPercent(r.occupancy_rate) }}
                    </v-chip>
                  </td>
                </tr>
                <tr v-if="!report.occupancy.rooms.length">
                  <td colspan="8" class="text-center text-medium-emphasis py-6">
                    Nenhuma sala ativa encontrada para o filtro selecionado.
                  </td>
                </tr>
              </tbody>
            </v-table>
          </v-window-item>

          <!-- Comparativo por Unidade -->
          <v-window-item value="units">
            <v-table density="comfortable">
              <thead>
                <tr>
                  <th>Unidade</th>
                  <th class="text-right">Agendamentos</th>
                  <th class="text-right">Concluídos</th>
                  <th class="text-right">Cancel. (%)</th>
                  <th class="text-right">Faltas (%)</th>
                  <th v-if="report.revenue" class="text-right">Entradas</th>
                  <th v-if="report.revenue" class="text-right">Saídas</th>
                  <th v-if="report.revenue" class="text-right">Saldo</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="u in report.by_unit" :key="u.unit_id">
                  <td class="font-weight-medium">{{ u.unit_name }}</td>
                  <td class="text-right">{{ u.appointments_total }}</td>
                  <td class="text-right text-success">{{ u.completed }}</td>
                  <td class="text-right text-warning">
                    {{ u.cancelled }} ({{ fmtPercent(u.cancellation_rate) }})
                  </td>
                  <td class="text-right text-error">
                    {{ u.no_show }} ({{ fmtPercent(u.no_show_rate) }})
                  </td>
                  <td v-if="report.revenue" class="text-right text-success">
                    {{ fmtCurrency(u.inflow) }}
                  </td>
                  <td v-if="report.revenue" class="text-right text-error">
                    {{ fmtCurrency(u.outflow) }}
                  </td>
                  <td
                    v-if="report.revenue"
                    class="text-right font-weight-bold"
                    :class="u.net_cash_flow >= 0 ? 'text-success' : 'text-error'"
                  >
                    {{ fmtCurrency(u.net_cash_flow) }}
                  </td>
                </tr>
              </tbody>
            </v-table>
          </v-window-item>

          <!-- Distribuição por Status -->
          <v-window-item value="status">
            <v-table density="comfortable">
              <thead>
                <tr>
                  <th>Status do Agendamento</th>
                  <th class="text-right">Quantidade</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="[label, value] in [
                    ['Agendado (aguardando confirmação)', report.appointments.by_status.scheduled],
                    ['Confirmado', report.appointments.by_status.confirmed],
                    ['Check-in realizado', report.appointments.by_status.checked_in],
                    ['Em atendimento', report.appointments.by_status.in_attendance],
                    ['Concluído', report.appointments.by_status.completed],
                    ['Cancelado', report.appointments.by_status.cancelled],
                    ['Falta (No-show)', report.appointments.by_status.no_show],
                    ['Remarcado', report.appointments.by_status.rescheduled],
                  ]"
                  :key="label"
                >
                  <td>{{ label }}</td>
                  <td class="text-right font-weight-bold">{{ value }}</td>
                </tr>
              </tbody>
            </v-table>
          </v-window-item>
        </v-window>
      </v-card>
    </template>
  </v-container>
</template>
