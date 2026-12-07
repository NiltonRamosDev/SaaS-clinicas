<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import appointmentService from '@/services/appointmentService'
import patientService from '@/services/patientService'
import professionalService from '@/services/professionalService'
import roomService from '@/services/roomService'
import serviceCatalogService from '@/services/serviceCatalogService'
import unitService from '@/services/unitService'
import { useAuthStore } from '@/stores/auth'
import AppointmentFormDialog from './AppointmentFormDialog.vue'
import RescheduleDialog from './RescheduleDialog.vue'

const auth = useAuthStore()
const router = useRouter()

const viewMode = ref('daily') // daily | weekly | monthly
const referenceDate = ref(new Date().toISOString().slice(0, 10))
const professionalFilter = ref(null)
const statusFilter = ref(null)

const appointments = ref([])
const patients = ref([])
const professionals = ref([])
const services = ref([])
const rooms = ref([])
const units = ref([])

const loading = ref(false)
const errorMessage = ref('')
const showNewDialog = ref(false)
const showRescheduleDialog = ref(false)
const selectedAppointment = ref(null)

const statusConfig = {
  scheduled: { label: 'Agendado', color: 'info' },
  confirmed: { label: 'Confirmado', color: 'primary' },
  checked_in: { label: 'Na recepção', color: 'teal' },
  in_attendance: { label: 'Em atendimento', color: 'warning' },
  completed: { label: 'Concluído', color: 'success' },
  cancelled: { label: 'Cancelado', color: 'error' },
  no_show: { label: 'Faltou', color: 'secondary' },
  rescheduled: { label: 'Remarcado', color: 'default' },
}

const dateRange = computed(() => {
  const base = new Date(`${referenceDate.value}T12:00:00`)
  if (viewMode.value === 'daily') {
    return { start: referenceDate.value, end: referenceDate.value }
  }
  if (viewMode.value === 'weekly') {
    const day = base.getDay()
    const start = new Date(base)
    start.setDate(base.getDate() - day)
    const end = new Date(start)
    end.setDate(start.getDate() + 6)
    return {
      start: start.toISOString().slice(0, 10),
      end: end.toISOString().slice(0, 10),
    }
  }
  const start = new Date(base.getFullYear(), base.getMonth(), 1)
  const end = new Date(base.getFullYear(), base.getMonth() + 1, 0)
  return {
    start: start.toISOString().slice(0, 10),
    end: end.toISOString().slice(0, 10),
  }
})

const groupedAppointments = computed(() => {
  const groups = {}
  for (const appt of appointments.value) {
    const day = String(appt.starts_at || '').slice(0, 10)
    if (!groups[day]) groups[day] = []
    groups[day].push(appt)
  }
  return groups
})

function formatTime(iso) {
  if (!iso) return ''
  const d = new Date(iso)
  return d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })
}

function formatDateBr(dateStr) {
  const [y, m, d] = dateStr.split('-')
  return `${d}/${m}/${y}`
}

async function loadDependencies() {
  const [patRes, profRes, servRes, roomRes, unitRes] = await Promise.all([
    patientService.list({ status: 'active', per_page: 100 }).catch(() => ({ data: [] })),
    professionalService.list({ status: 'active', per_page: 100 }).catch(() => ({ data: [] })),
    serviceCatalogService.list({ status: 'active', per_page: 100 }).catch(() => ({ data: [] })),
    roomService.list({ status: 'active', per_page: 100 }).catch(() => ({ data: [] })),
    unitService.list({ status: 'active', per_page: 100 }).catch(() => ({ data: auth.units || [] })),
  ])
  patients.value = patRes.data || []
  professionals.value = profRes.data || []
  services.value = servRes.data || []
  rooms.value = roomRes.data || []
  units.value = unitRes.data || auth.units || []
}

async function loadAppointments() {
  loading.value = true
  errorMessage.value = ''
  try {
    const res = await appointmentService.list({
      start_date: dateRange.value.start,
      end_date: dateRange.value.end,
      unit_id: auth.selectedUnitId || undefined,
      professional_id: professionalFilter.value || undefined,
      status: statusFilter.value || undefined,
      per_page: 200,
    })
    appointments.value = res.data || []
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao carregar agenda.'
  } finally {
    loading.value = false
  }
}

async function runAction(actionFn, appt) {
  errorMessage.value = ''
  try {
    await actionFn(appt.id)
    await loadAppointments()
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Não foi possível executar a ação.'
  }
}

async function cancelAppointment(appt) {
  const reason = window.prompt('Motivo do cancelamento (opcional):')
  if (reason === null) return
  errorMessage.value = ''
  try {
    await appointmentService.cancel(appt.id, reason)
    await loadAppointments()
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao cancelar agendamento.'
  }
}

function openReschedule(appt) {
  selectedAppointment.value = appt
  showRescheduleDialog.value = true
}

function openAttendance(appt) {
  router.push({
    name: 'patient-medical-record',
    params: { patientId: appt.patient_id },
    query: { appointmentId: appt.id },
  })
}

watch([viewMode, referenceDate, () => auth.selectedUnitId], loadAppointments)

onMounted(async () => {
  await loadDependencies()
  await loadAppointments()
})
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center justify-space-between mb-6 ga-3">
      <div>
        <h1 class="text-h4 font-weight-bold">Agenda e Agendamentos</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Visualização diária, semanal e mensal com controle de conflitos e fluxo de atendimento.
        </p>
      </div>

      <v-btn
        v-if="auth.can('appointments.create')"
        color="primary"
        prepend-icon="mdi-calendar-plus"
        @click="showNewDialog = true"
      >
        Novo agendamento
      </v-btn>
    </div>

    <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
      {{ errorMessage }}
    </v-alert>

    <v-card rounded="lg" elevation="1" class="mb-4">
      <v-card-text>
        <v-row align="center">
          <v-col cols="12" md="3">
            <v-btn-toggle v-model="viewMode" mandatory color="primary" density="comfortable">
              <v-btn value="daily">Diária</v-btn>
              <v-btn value="weekly">Semanal</v-btn>
              <v-btn value="monthly">Mensal</v-btn>
            </v-btn-toggle>
          </v-col>
          <v-col cols="12" md="3">
            <v-text-field
              v-model="referenceDate"
              type="date"
              label="Data de referência"
              variant="outlined"
              density="comfortable"
              hide-details
            />
          </v-col>
          <v-col cols="12" md="3">
            <v-select
              v-model="professionalFilter"
              :items="professionals"
              item-title="name"
              item-value="id"
              label="Profissional"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              @update:model-value="loadAppointments"
            />
          </v-col>
          <v-col cols="12" md="3">
            <v-select
              v-model="statusFilter"
              :items="Object.entries(statusConfig).map(([value, cfg]) => ({ title: cfg.label, value }))"
              label="Status"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              @update:model-value="loadAppointments"
            />
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <v-progress-linear v-if="loading" indeterminate class="mb-4" />

    <v-card v-if="!loading && appointments.length === 0" rounded="lg" elevation="1">
      <v-card-text class="text-center py-10 text-medium-emphasis">
        Nenhum agendamento encontrado para o período ({{ formatDateBr(dateRange.start) }} a {{ formatDateBr(dateRange.end) }}).
      </v-card-text>
    </v-card>

    <div v-for="(dayItems, dayKey) in groupedAppointments" :key="dayKey" class="mb-4">
      <div class="text-subtitle-1 font-weight-bold mb-2">
        {{ formatDateBr(dayKey) }} ({{ dayItems.length }})
      </div>

      <v-card rounded="lg" elevation="1">
        <v-table>
          <thead>
            <tr>
              <th>Horário</th>
              <th>Paciente</th>
              <th>Profissional</th>
              <th>Serviço / Sala</th>
              <th>Status</th>
              <th class="text-right">Ações</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="appt in dayItems" :key="appt.id">
              <td class="font-weight-medium">
                {{ formatTime(appt.starts_at) }} - {{ formatTime(appt.ends_at) }}
              </td>
              <td>
                <div class="font-weight-medium">{{ appt.patient?.name }}</div>
                <div v-if="appt.patient?.phone" class="text-caption text-medium-emphasis">
                  {{ appt.patient.phone }}
                </div>
              </td>
              <td>{{ appt.professional?.name }}</td>
              <td>
                <div>{{ appt.service?.name }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ appt.room?.name ? `Sala: ${appt.room.name}` : 'Sem sala definida' }}
                </div>
              </td>
              <td>
                <v-chip
                  :color="statusConfig[appt.status]?.color || 'default'"
                  size="small"
                  variant="tonal"
                >
                  {{ statusConfig[appt.status]?.label || appt.status }}
                </v-chip>
              </td>
              <td class="text-right">
                <v-btn
                  v-if="auth.can('appointments.update') && appt.status === 'scheduled'"
                  size="x-small"
                  color="primary"
                  variant="tonal"
                  class="mr-1"
                  @click="runAction(appointmentService.confirm, appt)"
                >
                  Confirmar
                </v-btn>
                <v-btn
                  v-if="auth.can('appointments.update') && ['scheduled', 'confirmed'].includes(appt.status)"
                  size="x-small"
                  color="teal"
                  variant="tonal"
                  class="mr-1"
                  @click="runAction(appointmentService.checkIn, appt)"
                >
                  Check-in
                </v-btn>
                <v-btn
                  v-if="auth.can('medical_records.view') && ['scheduled', 'confirmed', 'checked_in', 'in_attendance', 'completed'].includes(appt.status)"
                  size="x-small"
                  color="warning"
                  variant="flat"
                  class="mr-1"
                  @click="openAttendance(appt)"
                >
                  Atender / Prontuário
                </v-btn>
                <v-btn
                  v-if="auth.can('appointments.update') && ['scheduled', 'confirmed', 'checked_in'].includes(appt.status)"
                  icon="mdi-calendar-refresh"
                  size="small"
                  variant="text"
                  title="Remarcar"
                  @click="openReschedule(appt)"
                />
                <v-btn
                  v-if="auth.can('appointments.update') && ['scheduled', 'confirmed'].includes(appt.status)"
                  icon="mdi-account-off-outline"
                  size="small"
                  variant="text"
                  title="Registrar falta"
                  @click="runAction(appointmentService.noShow, appt)"
                />
                <v-btn
                  v-if="auth.can('appointments.update') && ['scheduled', 'confirmed', 'checked_in'].includes(appt.status)"
                  icon="mdi-close-circle-outline"
                  size="small"
                  color="error"
                  variant="text"
                  title="Cancelar"
                  @click="cancelAppointment(appt)"
                />
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card>
    </div>

    <AppointmentFormDialog
      v-model="showNewDialog"
      :patients="patients"
      :professionals="professionals"
      :services="services"
      :rooms="rooms"
      :units="units"
      :default-date="referenceDate"
      @saved="loadAppointments"
    />

    <RescheduleDialog
      v-model="showRescheduleDialog"
      :appointment="selectedAppointment"
      :rooms="rooms"
      @saved="loadAppointments"
    />
  </div>
</template>
