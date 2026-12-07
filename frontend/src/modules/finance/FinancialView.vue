<script setup>
import { ref, computed, onMounted } from 'vue'
import { useAuthStore } from '@/stores/auth'
import financialService from '@/services/financialService'
import unitService from '@/services/unitService'
import FinancialAccountFormDialog from './FinancialAccountFormDialog.vue'
import SettleAccountDialog from './SettleAccountDialog.vue'
import PaymentMethodsDialog from './PaymentMethodsDialog.vue'

const auth = useAuthStore()

// ── Dados ────────────────────────────────────────────────────────────────────
const loading = ref(false)
const accounts = ref([])
const totalItems = ref(0)
const page = ref(1)
const perPage = ref(25)
const units = ref([])
const paymentMethods = ref([])

// ── Filtros ───────────────────────────────────────────────────────────────────
const filterType = ref('')
const filterStatus = ref('')
const filterUnitId = ref(null)
const filterStartDate = ref('')
const filterEndDate = ref('')
const filterSearch = ref('')

// ── Dialogs ───────────────────────────────────────────────────────────────────
const showFormDialog = ref(false)
const showSettleDialog = ref(false)
const showPaymentMethodsDialog = ref(false)
const selectedAccount = ref(null)

// ── Relatório resumo ─────────────────────────────────────────────────────────
const summary = ref(null)
const summaryLoading = ref(false)

const typeOptions = [
  { value: '', label: 'Todos' },
  { value: 'receivable', label: 'A Receber' },
  { value: 'payable', label: 'A Pagar' },
]

const statusOptions = [
  { value: '', label: 'Todos' },
  { value: 'pending', label: 'Pendente' },
  { value: 'partial', label: 'Parcial' },
  { value: 'paid', label: 'Pago' },
  { value: 'overdue', label: 'Vencido' },
  { value: 'cancelled', label: 'Cancelado' },
]

const statusConfig = {
  pending: { color: 'warning', label: 'Pendente' },
  partial: { color: 'info', label: 'Parcial' },
  paid: { color: 'success', label: 'Pago' },
  overdue: { color: 'error', label: 'Vencido' },
  cancelled: { color: 'default', label: 'Cancelado' },
}

const headers = [
  { title: 'Vencimento', key: 'due_date', sortable: false },
  { title: 'Tipo', key: 'type', sortable: false },
  { title: 'Categoria', key: 'category', sortable: false },
  { title: 'Descrição', key: 'description', sortable: false },
  { title: 'Valor', key: 'amount', sortable: false, align: 'end' },
  { title: 'Pago', key: 'paid_amount', sortable: false, align: 'end' },
  { title: 'Status', key: 'status', sortable: false },
  { title: 'Ações', key: 'actions', sortable: false, align: 'end' },
]

// ── Computed ─────────────────────────────────────────────────────────────────
const canCreate = computed(() => auth.can('finance.create'))
const canSettle = computed(() => auth.can('finance.settle'))
const canUpdate = computed(() => auth.can('finance.update'))

function fmt(v) {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
}

function fmtDate(v) {
  if (!v) return '-'
  const [y, m, d] = v.split('-')
  return `${d}/${m}/${y}`
}

// ── Carregamento ──────────────────────────────────────────────────────────────
async function loadAccounts() {
  loading.value = true
  try {
    const params = {
      page: page.value,
      per_page: perPage.value,
    }
    if (filterType.value) params.type = filterType.value
    if (filterStatus.value) params.status = filterStatus.value
    if (filterUnitId.value) params.unit_id = filterUnitId.value
    if (filterStartDate.value) params.start_date = filterStartDate.value
    if (filterEndDate.value) params.end_date = filterEndDate.value
    if (filterSearch.value) params.search = filterSearch.value

    const res = await financialService.listAccounts(params)
    accounts.value = res.data
    totalItems.value = res.total
  } catch {
    // silently fail — erros de rede serão visíveis na UI
  } finally {
    loading.value = false
  }
}

async function loadSummary() {
  summaryLoading.value = true
  try {
    const params = {}
    if (filterUnitId.value) params.unit_id = filterUnitId.value
    if (filterStartDate.value) params.start_date = filterStartDate.value
    if (filterEndDate.value) params.end_date = filterEndDate.value
    summary.value = await financialService.summary(params)
  } finally {
    summaryLoading.value = false
  }
}

onMounted(async () => {
  const [unitsRes, methodsRes] = await Promise.all([
    unitService.list(),
    financialService.listPaymentMethods({ status: 'active' }),
  ])
  units.value = unitsRes.data ?? unitsRes
  paymentMethods.value = methodsRes.data ?? []
  await Promise.all([loadAccounts(), loadSummary()])
})

function applyFilters() {
  page.value = 1
  loadAccounts()
  loadSummary()
}

function clearFilters() {
  filterType.value = ''
  filterStatus.value = ''
  filterUnitId.value = null
  filterStartDate.value = ''
  filterEndDate.value = ''
  filterSearch.value = ''
  applyFilters()
}

// ── Ações ─────────────────────────────────────────────────────────────────────
function openCreate() {
  selectedAccount.value = null
  showFormDialog.value = true
}

function openEdit(account) {
  selectedAccount.value = account
  showFormDialog.value = true
}

function openSettle(account) {
  selectedAccount.value = account
  showSettleDialog.value = true
}

async function cancelAccount(account) {
  if (!confirm(`Cancelar a conta "${account.description}"?`)) return
  try {
    await financialService.cancelAccount(account.id)
    await loadAccounts()
    await loadSummary()
  } catch (err) {
    alert(err.response?.data?.message ?? 'Erro ao cancelar.')
  }
}

function onSaved() {
  loadAccounts()
  loadSummary()
}

async function reloadPaymentMethods() {
  const methodsRes = await financialService.listPaymentMethods({ status: 'active' })
  paymentMethods.value = methodsRes.data ?? []
}

function onSettled() {
  loadAccounts()
  loadSummary()
}
</script>

<template>
  <v-container fluid class="pa-6">
    <!-- Cabeçalho -->
    <div class="d-flex align-center mb-6 gap-3">
      <div>
        <h1 class="text-h6 font-weight-bold">Gestão Financeira</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Contas a receber, contas a pagar, baixas e fluxo de caixa.
        </p>
      </div>
      <v-spacer />
      <v-btn
        v-if="canUpdate"
        variant="outlined"
        prepend-icon="mdi-credit-card-settings-outline"
        class="mr-2"
        @click="showPaymentMethodsDialog = true"
      >
        Formas de Pagamento
      </v-btn>
      <v-btn v-if="canCreate" color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCreate">
        Novo Lançamento
      </v-btn>
    </div>

    <!-- Resumo financeiro -->
    <v-row dense class="mb-4" v-if="summary">
      <v-col cols="12" sm="6" md="3">
        <v-card class="pa-4" rounded="lg" color="success" variant="tonal">
          <div class="text-caption text-medium-emphasis">Recebimentos (período)</div>
          <div class="text-h6 font-weight-bold">{{ fmt(summary.totals.total_inflow) }}</div>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="3">
        <v-card class="pa-4" rounded="lg" color="error" variant="tonal">
          <div class="text-caption text-medium-emphasis">Pagamentos (período)</div>
          <div class="text-h6 font-weight-bold">{{ fmt(summary.totals.total_outflow) }}</div>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="3">
        <v-card class="pa-4" rounded="lg" color="warning" variant="tonal">
          <div class="text-caption text-medium-emphasis">A Receber em Aberto</div>
          <div class="text-h6 font-weight-bold">{{ fmt(summary.totals.pending_receivable) }}</div>
          <div v-if="summary.totals.overdue_receivable > 0" class="text-caption text-error">
            Vencido: {{ fmt(summary.totals.overdue_receivable) }}
          </div>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="3">
        <v-card class="pa-4" rounded="lg" color="info" variant="tonal">
          <div class="text-caption text-medium-emphasis">Saldo Líquido (período)</div>
          <div
            class="text-h6 font-weight-bold"
            :class="summary.totals.net_cash_flow >= 0 ? 'text-success' : 'text-error'"
          >
            {{ fmt(summary.totals.net_cash_flow) }}
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Filtros -->
    <v-card class="mb-4" rounded="lg" variant="outlined">
      <v-card-text>
        <v-row dense align="center">
          <v-col cols="12" sm="6" md="2">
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
          <v-col cols="12" sm="6" md="2">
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
          <v-col cols="12" sm="6" md="2">
            <v-select
              v-model="filterUnitId"
              :items="units"
              item-title="name"
              item-value="id"
              label="Unidade"
              density="compact"
              hide-details
              clearable
            />
          </v-col>
          <v-col cols="12" sm="6" md="2">
            <v-text-field
              v-model="filterStartDate"
              label="De"
              type="date"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="12" sm="6" md="2">
            <v-text-field
              v-model="filterEndDate"
              label="Até"
              type="date"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="12" sm="6" md="1">
            <v-btn icon="mdi-magnify" density="comfortable" @click="applyFilters" title="Filtrar" />
            <v-btn icon="mdi-close" density="comfortable" variant="text" @click="clearFilters" title="Limpar" class="ml-1" />
          </v-col>
        </v-row>
        <v-row dense class="mt-1">
          <v-col cols="12" md="4">
            <v-text-field
              v-model="filterSearch"
              label="Buscar descrição ou fornecedor"
              density="compact"
              hide-details
              clearable
              prepend-inner-icon="mdi-magnify"
              @keyup.enter="applyFilters"
            />
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- Tabela -->
    <v-card rounded="lg" elevation="0" border>
      <v-data-table-server
        :headers="headers"
        :items="accounts"
        :items-length="totalItems"
        :loading="loading"
        :page="page"
        :items-per-page="perPage"
        @update:page="page = $event; loadAccounts()"
        @update:items-per-page="perPage = $event; page = 1; loadAccounts()"
        no-data-text="Nenhum lançamento encontrado."
      >
        <template #item.due_date="{ item }">
          <span :class="{ 'text-error font-weight-bold': item.status === 'overdue' }">
            {{ fmtDate(item.due_date) }}
          </span>
        </template>

        <template #item.type="{ item }">
          <v-chip
            :color="item.type === 'receivable' ? 'success' : 'error'"
            variant="tonal"
            size="small"
          >
            {{ item.type === 'receivable' ? 'A Receber' : 'A Pagar' }}
          </v-chip>
        </template>

        <template #item.amount="{ item }">
          <span class="font-weight-medium">{{ fmt(item.amount) }}</span>
        </template>

        <template #item.paid_amount="{ item }">
          {{ fmt(item.paid_amount) }}
        </template>

        <template #item.status="{ item }">
          <v-chip
            :color="statusConfig[item.status]?.color ?? 'default'"
            variant="tonal"
            size="small"
          >
            {{ statusConfig[item.status]?.label ?? item.status }}
          </v-chip>
        </template>

        <template #item.actions="{ item }">
          <div class="d-flex gap-1 justify-end">
            <v-btn
              v-if="canSettle && !['paid','cancelled'].includes(item.status)"
              icon="mdi-cash-check"
              size="small"
              variant="text"
              color="success"
              title="Registrar baixa"
              @click="openSettle(item)"
            />
            <v-btn
              v-if="canUpdate && item.status !== 'cancelled'"
              icon="mdi-pencil-outline"
              size="small"
              variant="text"
              color="primary"
              title="Editar"
              @click="openEdit(item)"
            />
            <v-btn
              v-if="canUpdate && !['paid','cancelled'].includes(item.status)"
              icon="mdi-cancel"
              size="small"
              variant="text"
              color="error"
              title="Cancelar"
              @click="cancelAccount(item)"
            />
          </div>
        </template>
      </v-data-table-server>
    </v-card>

    <!-- Dialogs -->
    <FinancialAccountFormDialog
      v-model="showFormDialog"
      :account="selectedAccount"
      :units="units"
      @saved="onSaved"
    />

    <SettleAccountDialog
      v-if="selectedAccount"
      v-model="showSettleDialog"
      :account="selectedAccount"
      :payment-methods="paymentMethods"
      @settled="onSettled"
    />

    <PaymentMethodsDialog
      v-model="showPaymentMethodsDialog"
      @updated="reloadPaymentMethods"
    />
  </v-container>
</template>
