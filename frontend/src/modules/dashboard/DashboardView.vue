<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useAuthStore } from '@/stores/auth'
import reportService from '@/services/reportService'

const auth = useAuthStore()

const period = ref('Hoje')
const periods = ['Hoje', 'Esta semana', 'Este mês']
const loading = ref(false)
const errorMsg = ref('')
const overview = ref(null)

const currentDate = computed(() =>
  new Intl.DateTimeFormat('pt-BR', {
    dateStyle: 'full',
  }).format(new Date()),
)

function getDateRange(selectedPeriod) {
  const now = new Date()
  const fmt = (d) => d.toISOString().slice(0, 10)

  if (selectedPeriod === 'Hoje') {
    const today = fmt(now)
    return { start_date: today, end_date: today }
  }

  if (selectedPeriod === 'Esta semana') {
    const start = new Date(now)
    const day = start.getDay()
    const diff = day === 0 ? -6 : 1 - day
    start.setDate(start.getDate() + diff)
    const end = new Date(start)
    end.setDate(start.getDate() + 6)
    return { start_date: fmt(start), end_date: fmt(end) }
  }

  const start = new Date(now.getFullYear(), now.getMonth(), 1)
  const end = new Date(now.getFullYear(), now.getMonth() + 1, 0)
  return { start_date: fmt(start), end_date: fmt(end) }
}

async function loadOverview() {
  loading.value = true
  errorMsg.value = ''
  try {
    const range = getDateRange(period.value)
    overview.value = await reportService.overview(range)
  } catch (err) {
    errorMsg.value =
      err.response?.data?.message || 'Não foi possível carregar os indicadores do dashboard.'
  } finally {
    loading.value = false
  }
}

onMounted(loadOverview)
watch(period, loadOverview)
watch(() => auth.selectedUnitId, loadOverview)

const indicators = computed(() => {
  const data = overview.value
  const patientsTotal = data?.patients?.active ?? 0
  const apptsTotal = data?.appointments?.total ?? 0
  const awaiting = data?.appointments?.awaiting_confirmation ?? 0
  const activeProfs = data?.attendances?.active_professionals ?? 0

  return [
    {
      title: 'Pacientes ativos',
      value: String(patientsTotal),
      description: `Novos no período: ${data?.patients?.new_in_period ?? 0}`,
      icon: 'mdi-account-group-outline',
      color: 'primary',
    },
    {
      title: `Agendamentos (${period.value.toLowerCase()})`,
      value: String(apptsTotal),
      description: `Concluídos: ${data?.attendances?.completed_appointments ?? 0}`,
      icon: 'mdi-calendar-check-outline',
      color: 'info',
    },
    {
      title: 'Aguardando confirmação',
      value: String(awaiting),
      description: `Cancelamentos: ${data?.appointments?.by_status?.cancelled ?? 0}`,
      icon: 'mdi-clock-alert-outline',
      color: 'warning',
    },
    {
      title: 'Profissionais ativos',
      value: String(activeProfs),
      description: `Ocupação média: ${Number(data?.occupancy?.overall_professional_occupancy_rate ?? 0).toFixed(0)}%`,
      icon: 'mdi-doctor',
      color: 'success',
    },
  ]
})

const upcomingAppointments = computed(() => overview.value?.upcoming_appointments ?? [])

const totalAppts = computed(() => overview.value?.appointments?.total ?? 0)
const confirmedCount = computed(() => {
  const s = overview.value?.appointments?.by_status
  if (!s) return 0
  return (s.confirmed ?? 0) + (s.checked_in ?? 0) + (s.in_attendance ?? 0) + (s.completed ?? 0)
})
const awaitingCount = computed(() => overview.value?.appointments?.awaiting_confirmation ?? 0)
const confirmedPct = computed(() =>
  totalAppts.value > 0 ? Math.round((confirmedCount.value / totalAppts.value) * 100) : 0,
)
const awaitingPct = computed(() =>
  totalAppts.value > 0 ? Math.round((awaitingCount.value / totalAppts.value) * 100) : 0,
)

function statusLabel(status) {
  const labels = {
    scheduled: 'Aguardando',
    confirmed: 'Confirmado',
    checked_in: 'Check-in',
    in_attendance: 'Em atendimento',
    completed: 'Concluído',
    cancelled: 'Cancelado',
    no_show: 'Falta',
  }
  return labels[status] || status
}

function statusColor(status) {
  const colors = {
    confirmed: 'success',
    scheduled: 'warning',
    checked_in: 'primary',
    in_attendance: 'info',
    completed: 'teal',
    cancelled: 'error',
    no_show: 'error',
  }
  return colors[status] || 'secondary'
}

function fmtCurrency(v) {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
}
</script>

<template>
  <div class="dashboard-page">
    <div class="page-heading">
      <div>
        <div class="page-eyebrow">VISÃO GERAL</div>
        <h1 class="page-title">Dashboard</h1>
        <p class="page-description">
          Acompanhe os indicadores reais e a movimentação da sua clínica.
        </p>
      </div>

      <div class="dashboard-date">
        <v-icon icon="mdi-calendar-outline" size="20" />
        {{ currentDate }}
      </div>
    </div>

    <v-alert v-if="errorMsg" type="error" variant="tonal" density="compact" class="mb-4">
      {{ errorMsg }}
    </v-alert>

    <v-progress-linear v-if="loading" indeterminate color="primary" class="mb-4" />

    <v-row>
      <v-col
        v-for="indicator in indicators"
        :key="indicator.title"
        cols="12"
        sm="6"
        lg="3"
      >
        <v-card class="metric-card pa-5" elevation="0">
          <div class="d-flex justify-space-between align-start">
            <div>
              <div class="metric-title">
                {{ indicator.title }}
              </div>

              <div class="metric-value my-1">
                {{ indicator.value }}
              </div>

              <div class="metric-description">
                {{ indicator.description }}
              </div>
            </div>

            <v-avatar
              :color="indicator.color"
              variant="tonal"
              size="48"
              rounded="lg"
            >
              <v-icon :icon="indicator.icon" size="25" />
            </v-avatar>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <v-row class="mt-2">
      <v-col cols="12" lg="8">
        <v-card class="dashboard-card" elevation="0">
          <v-card-title class="d-flex align-center justify-space-between flex-wrap ga-3">
            <div>
              <div class="section-title">Próximos agendamentos</div>
              <div class="section-description">
                Atendimentos programados para o período selecionado.
              </div>
            </div>

            <v-select
              v-model="period"
              :items="periods"
              variant="outlined"
              density="compact"
              hide-details
              max-width="155"
            />
          </v-card-title>

          <v-divider />

          <v-table density="comfortable" class="appointments-table">
            <thead>
              <tr>
                <th>HORÁRIO</th>
                <th>PACIENTE</th>
                <th>PROFISSIONAL</th>
                <th>STATUS</th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="appointment in upcomingAppointments"
                :key="appointment.id"
              >
                <td class="font-weight-bold">
                  {{ appointment.time }}
                </td>

                <td>
                  <div class="patient-name">
                    {{ appointment.patient_name }}
                  </div>
                  <div class="patient-specialty">
                    {{ appointment.service_name || appointment.unit_name }}
                  </div>
                </td>

                <td>{{ appointment.professional_name }}</td>

                <td>
                  <v-chip
                    :color="statusColor(appointment.status)"
                    size="small"
                    variant="tonal"
                  >
                    {{ statusLabel(appointment.status) }}
                  </v-chip>
                </td>
              </tr>

              <tr v-if="!upcomingAppointments.length && !loading">
                <td colspan="4" class="text-center text-medium-emphasis py-6">
                  Nenhum agendamento ativo encontrado para o período selecionado.
                </td>
              </tr>
            </tbody>
          </v-table>
        </v-card>
      </v-col>

      <v-col cols="12" lg="4">
        <v-card class="dashboard-card" elevation="0">
          <v-card-title>
            <div class="section-title">Resumo do período</div>
            <div class="section-description">
              Indicadores da unidade selecionada.
            </div>
          </v-card-title>

          <v-divider />

          <v-card-text>
            <div class="summary-item">
              <div class="summary-label">Consultas programadas</div>
              <div class="summary-value">{{ totalAppts }}</div>
            </div>

            <v-progress-linear
              :model-value="totalAppts > 0 ? 100 : 0"
              color="primary"
              rounded
              height="8"
              class="my-3"
            />

            <div class="summary-item">
              <div class="summary-label">Confirmadas / Atendidas</div>
              <div class="summary-value">{{ confirmedCount }}</div>
            </div>

            <v-progress-linear
              :model-value="confirmedPct"
              color="success"
              rounded
              height="8"
              class="my-3"
            />

            <div class="summary-item">
              <div class="summary-label">Aguardando confirmação</div>
              <div class="summary-value">{{ awaitingCount }}</div>
            </div>

            <v-progress-linear
              :model-value="awaitingPct"
              color="warning"
              rounded
              height="8"
              class="my-3"
            />

            <template v-if="overview?.revenue">
              <v-divider class="my-4" />
              <div class="summary-item">
                <div class="summary-label">Recebimentos no período</div>
                <div class="summary-value text-success">
                  {{ fmtCurrency(overview.revenue.total_inflow) }}
                </div>
              </div>
              <div class="summary-item mt-2">
                <div class="summary-label">Saldo líquido</div>
                <div
                  class="summary-value"
                  :class="overview.revenue.net_cash_flow >= 0 ? 'text-success' : 'text-error'"
                >
                  {{ fmtCurrency(overview.revenue.net_cash_flow) }}
                </div>
              </div>
            </template>
          </v-card-text>
        </v-card>

        <v-card v-if="auth.can('reports.view')" class="dashboard-card mt-4" elevation="0">
          <v-card-text class="d-flex align-center justify-space-between ga-3">
            <div class="d-flex align-center ga-3">
              <v-avatar color="primary" variant="tonal">
                <v-icon icon="mdi-chart-box-outline" />
              </v-avatar>
              <div>
                <div class="section-title">Indicadores completos</div>
                <div class="section-description">
                  Ocupação, faltas e faturamento consolidado.
                </div>
              </div>
            </div>
            <v-btn to="/relatorios" size="small" color="primary" variant="tonal">
              Abrir
            </v-btn>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>
