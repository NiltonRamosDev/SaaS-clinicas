<script setup>
import { computed, onMounted, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import notificationService from '@/services/notificationService'

const auth = useAuthStore()
const canManage = computed(() => auth.can('notifications.manage'))

const loading = ref(false)
const errorMsg = ref('')
const items = ref([])
const total = ref(0)
const page = ref(1)
const perPage = ref(25)
const channelsEnabled = ref([])
const retryingId = ref(null)

const filterStatus = ref('')
const filterChannel = ref('')
const filterType = ref('')

const statusOptions = [
  { value: '', label: 'Todos' },
  { value: 'sent', label: 'Enviado' },
  { value: 'failed', label: 'Falhou' },
  { value: 'skipped', label: 'Não enviado' },
  { value: 'pending', label: 'Pendente' },
]

const channelOptions = [
  { value: '', label: 'Todos' },
  { value: 'mail', label: 'E-mail' },
  { value: 'whatsapp', label: 'WhatsApp' },
]

const typeOptions = [
  { value: '', label: 'Todos' },
  { value: 'appointment_created', label: 'Agendamento' },
  { value: 'appointment_confirmed', label: 'Confirmação' },
  { value: 'appointment_reminder', label: 'Lembrete' },
  { value: 'appointment_cancelled', label: 'Cancelamento' },
  { value: 'appointment_rescheduled', label: 'Remarcação' },
]

const statusConfig = {
  sent: { color: 'success', label: 'Enviado' },
  failed: { color: 'error', label: 'Falhou' },
  skipped: { color: 'warning', label: 'Não enviado' },
  pending: { color: 'info', label: 'Pendente' },
}

const headers = [
  { title: 'Data', key: 'created_at', sortable: false },
  { title: 'Tipo', key: 'type', sortable: false },
  { title: 'Canal', key: 'channel', sortable: false },
  { title: 'Paciente', key: 'patient', sortable: false },
  { title: 'Destinatário', key: 'recipient', sortable: false },
  { title: 'Status', key: 'status', sortable: false },
  { title: 'Ações', key: 'actions', sortable: false, align: 'end' },
]

function typeLabel(type) {
  return typeOptions.find((o) => o.value === type)?.label ?? type
}

function channelLabel(channel) {
  return channelOptions.find((o) => o.value === channel)?.label ?? channel
}

function fmtDateTime(v) {
  if (!v) return '-'
  return new Date(v).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' })
}

async function load() {
  loading.value = true
  errorMsg.value = ''
  try {
    const params = { page: page.value, per_page: perPage.value }
    if (filterStatus.value) params.status = filterStatus.value
    if (filterChannel.value) params.channel = filterChannel.value
    if (filterType.value) params.type = filterType.value
    const res = await notificationService.list(params)
    items.value = res.data
    total.value = res.total
    channelsEnabled.value = res.channels_enabled ?? []
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Não foi possível carregar as notificações.'
  } finally {
    loading.value = false
  }
}

function applyFilters() {
  page.value = 1
  load()
}

async function retry(item) {
  retryingId.value = item.id
  try {
    await notificationService.retry(item.id)
    await load()
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Não foi possível reenviar a notificação.'
  } finally {
    retryingId.value = null
  }
}

onMounted(load)
</script>

<template>
  <v-container fluid class="pa-6">
    <div class="d-flex flex-wrap align-center mb-6 gap-3">
      <div>
        <h1 class="text-h6 font-weight-bold">Notificações</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Histórico de confirmações, lembretes e cancelamentos enviados aos pacientes.
        </p>
      </div>
      <v-spacer />
      <div class="d-flex align-center ga-2">
        <span class="text-caption text-medium-emphasis">Canais ativos:</span>
        <v-chip
          v-for="c in channelsEnabled"
          :key="c"
          size="small"
          color="primary"
          variant="tonal"
        >
          {{ channelLabel(c) }}
        </v-chip>
        <v-chip v-if="!channelsEnabled.includes('whatsapp')" size="small" variant="outlined">
          WhatsApp desativado
        </v-chip>
      </div>
    </div>

    <v-card class="mb-4" variant="outlined" rounded="lg">
      <v-card-text>
        <v-row dense align="center">
          <v-col cols="12" sm="4" md="3">
            <v-select
              v-model="filterStatus"
              :items="statusOptions"
              item-title="label"
              item-value="value"
              label="Status"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="12" sm="4" md="3">
            <v-select
              v-model="filterChannel"
              :items="channelOptions"
              item-title="label"
              item-value="value"
              label="Canal"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="12" sm="4" md="3">
            <v-select
              v-model="filterType"
              :items="typeOptions"
              item-title="label"
              item-value="value"
              label="Tipo"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="auto">
            <v-btn color="primary" variant="flat" prepend-icon="mdi-magnify" @click="applyFilters">
              Filtrar
            </v-btn>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <v-alert v-if="errorMsg" type="error" variant="tonal" density="compact" class="mb-4" closable>
      {{ errorMsg }}
    </v-alert>

    <v-card rounded="lg" elevation="0" border>
      <v-data-table-server
        :headers="headers"
        :items="items"
        :items-length="total"
        :loading="loading"
        :page="page"
        :items-per-page="perPage"
        no-data-text="Nenhuma notificação encontrada."
        @update:page="page = $event; load()"
        @update:items-per-page="perPage = $event; page = 1; load()"
      >
        <template #item.created_at="{ item }">{{ fmtDateTime(item.created_at) }}</template>
        <template #item.type="{ item }">{{ typeLabel(item.type) }}</template>
        <template #item.channel="{ item }">{{ channelLabel(item.channel) }}</template>
        <template #item.patient="{ item }">
          {{ item.patient?.social_name || item.patient?.name || '-' }}
        </template>
        <template #item.recipient="{ item }">{{ item.recipient || '-' }}</template>
        <template #item.status="{ item }">
          <v-chip
            :color="statusConfig[item.status]?.color ?? 'default'"
            variant="tonal"
            size="small"
          >
            {{ statusConfig[item.status]?.label ?? item.status }}
          </v-chip>
          <div v-if="item.error" class="text-caption text-medium-emphasis mt-1">
            {{ item.error }}
          </div>
        </template>
        <template #item.actions="{ item }">
          <v-btn
            v-if="canManage && item.status === 'failed'"
            size="small"
            variant="tonal"
            color="primary"
            prepend-icon="mdi-send-clock-outline"
            :loading="retryingId === item.id"
            @click="retry(item)"
          >
            Reenviar
          </v-btn>
        </template>
      </v-data-table-server>
    </v-card>
  </v-container>
</template>
