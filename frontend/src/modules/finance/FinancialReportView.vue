<script setup>
import { ref, onMounted } from 'vue'
import financialService from '@/services/financialService'
import unitService from '@/services/unitService'

const loading = ref(false)
const summaryLoading = ref(false)
const summary = ref(null)
const transactions = ref([])
const totalTx = ref(0)
const pageTx = ref(1)
const perPageTx = ref(30)
const units = ref([])

const filterUnitId = ref(null)
const consolidated = ref(true)
const filterStartDate = ref(new Date().toISOString().slice(0, 7) + '-01')
const filterEndDate = ref(new Date().toISOString().slice(0, 10))
const filterType = ref('')

const txHeaders = [
  { title: 'Data', key: 'paid_at', sortable: false },
  { title: 'Tipo', key: 'type', sortable: false },
  { title: 'Conta / Descrição', key: 'description', sortable: false },
  { title: 'Forma Pagto', key: 'payment_method', sortable: false },
  { title: 'Valor Bruto', key: 'amount', sortable: false, align: 'end' },
  { title: 'Taxa', key: 'fee_amount', sortable: false, align: 'end' },
  { title: 'Valor Líquido', key: 'net_amount', sortable: false, align: 'end' },
]

function fmt(v) {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
}

function fmtDate(v) {
  if (!v) return '-'
  const [y, m, d] = v.split('-')
  return `${d}/${m}/${y}`
}

function fmtDateTime(v) {
  if (!v) return '-'
  const d = new Date(v)
  return d.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' })
}

function buildScopeParams() {
  const params = {
    start_date: filterStartDate.value,
    end_date: filterEndDate.value,
  }
  if (filterUnitId.value) {
    params.unit_id = filterUnitId.value
  } else if (consolidated.value) {
    params.consolidated = 1
  }
  return params
}

async function loadSummary() {
  summaryLoading.value = true
  try {
    summary.value = await financialService.summary(buildScopeParams())
  } finally {
    summaryLoading.value = false
  }
}

async function loadTransactions() {
  loading.value = true
  try {
    const params = {
      ...buildScopeParams(),
      page: pageTx.value,
      per_page: perPageTx.value,
    }
    if (filterType.value) params.type = filterType.value
    const res = await financialService.listTransactions(params)
    transactions.value = res.data
    totalTx.value = res.total
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  const unitsRes = await unitService.list()
  units.value = unitsRes.data ?? unitsRes
  await Promise.all([loadSummary(), loadTransactions()])
})

function applyFilters() {
  pageTx.value = 1
  Promise.all([loadSummary(), loadTransactions()])
}
</script>

<template>
  <v-container fluid class="pa-6">
    <div class="d-flex align-center mb-6">
      <div>
        <h1 class="text-h6 font-weight-bold">Relatórios Financeiros</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Fluxo de caixa, faturamento por unidade, formas de pagamento e movimentações.
        </p>
      </div>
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
          <v-col cols="12" sm="6" md="2">
            <v-select
              v-model="filterType"
              :items="[
                { value: '', label: 'Todos' },
                { value: 'inflow', label: 'Entradas' },
                { value: 'outflow', label: 'Saídas' },
              ]"
              item-title="label"
              item-value="value"
              label="Tipo"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="12" sm="6" md="2">
            <v-switch
              v-model="consolidated"
              :disabled="!!filterUnitId"
              label="Consolidado"
              color="primary"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="auto">
            <v-btn icon="mdi-magnify" density="comfortable" title="Aplicar filtros" @click="applyFilters" />
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- KPIs -->
    <v-row dense class="mb-6" v-if="summary">
      <v-col
        v-for="kpi in [
          { label: 'Total Entradas', value: summary.totals.total_inflow, color: 'success' },
          { label: 'Taxas', value: summary.totals.total_fees, color: 'warning' },
          { label: 'Entradas Líquidas', value: summary.totals.total_inflow_net, color: 'teal' },
          { label: 'Total Saídas', value: summary.totals.total_outflow, color: 'error' },
          {
            label: 'Saldo Líquido',
            value: summary.totals.net_cash_flow,
            color: summary.totals.net_cash_flow >= 0 ? 'success' : 'error',
          },
          { label: 'A Pagar em Aberto', value: summary.totals.pending_payable, color: 'deep-orange' },
        ]"
        :key="kpi.label"
        cols="12"
        sm="6"
        md="2"
      >
        <v-card class="pa-3" rounded="lg" :color="kpi.color" variant="tonal">
          <div class="text-caption">{{ kpi.label }}</div>
          <div class="text-subtitle-1 font-weight-bold">{{ fmt(kpi.value) }}</div>
        </v-card>
      </v-col>
    </v-row>

    <v-row dense class="mb-6" v-if="summary">
      <!-- Faturamento por Unidade -->
      <v-col cols="12" md="6" v-if="summary.by_unit?.length">
        <v-card rounded="lg" elevation="0" border>
          <v-card-title class="text-subtitle-2 py-3 px-4">Faturamento por Unidade</v-card-title>
          <v-divider />
          <v-table density="compact">
            <thead>
              <tr>
                <th>Unidade</th>
                <th class="text-right">Entradas</th>
                <th class="text-right">Saídas</th>
                <th class="text-right">Saldo</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="u in summary.by_unit" :key="u.unit_id">
                <td>{{ u.unit_name }}</td>
                <td class="text-right text-success">{{ fmt(u.inflow) }}</td>
                <td class="text-right text-error">{{ fmt(u.outflow) }}</td>
                <td
                  class="text-right font-weight-bold"
                  :class="u.net >= 0 ? 'text-success' : 'text-error'"
                >
                  {{ fmt(u.net) }}
                </td>
              </tr>
            </tbody>
          </v-table>
        </v-card>
      </v-col>

      <!-- Recebimentos por Forma de Pagamento -->
      <v-col cols="12" md="6" v-if="summary.by_payment_method?.length">
        <v-card rounded="lg" elevation="0" border>
          <v-card-title class="text-subtitle-2 py-3 px-4">
            Recebimentos por Forma de Pagamento
          </v-card-title>
          <v-divider />
          <v-table density="compact">
            <thead>
              <tr>
                <th>Forma</th>
                <th class="text-right">Qtd</th>
                <th class="text-right">Bruto</th>
                <th class="text-right">Taxas</th>
                <th class="text-right">Líquido</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="pm in summary.by_payment_method"
                :key="pm.payment_method_id ?? pm.payment_method_name"
              >
                <td>{{ pm.payment_method_name }}</td>
                <td class="text-right">{{ pm.count }}</td>
                <td class="text-right">{{ fmt(pm.gross_amount) }}</td>
                <td class="text-right text-warning">{{ fmt(pm.fee_amount) }}</td>
                <td class="text-right font-weight-medium text-success">{{ fmt(pm.net_amount) }}</td>
              </tr>
            </tbody>
          </v-table>
        </v-card>
      </v-col>
    </v-row>

    <!-- Fluxo de Caixa Diário -->
    <v-card class="mb-6" rounded="lg" elevation="0" border v-if="summary?.cash_flow_by_day?.length">
      <v-card-title class="text-subtitle-2 py-3 px-4">Fluxo de Caixa Diário</v-card-title>
      <v-divider />
      <v-table density="compact">
        <thead>
          <tr>
            <th>Data</th>
            <th class="text-right">Entradas</th>
            <th class="text-right">Saídas</th>
            <th class="text-right">Saldo do Dia</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="day in summary.cash_flow_by_day" :key="day.date">
            <td>{{ fmtDate(day.date) }}</td>
            <td class="text-right text-success">{{ fmt(day.inflow) }}</td>
            <td class="text-right text-error">{{ fmt(day.outflow) }}</td>
            <td
              class="text-right font-weight-bold"
              :class="day.net >= 0 ? 'text-success' : 'text-error'"
            >
              {{ fmt(day.net) }}
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <!-- Movimentações -->
    <v-card rounded="lg" elevation="0" border>
      <v-card-title class="text-subtitle-2 py-3 px-4">Movimentações</v-card-title>
      <v-divider />
      <v-data-table-server
        :headers="txHeaders"
        :items="transactions"
        :items-length="totalTx"
        :loading="loading"
        :page="pageTx"
        :items-per-page="perPageTx"
        @update:page="pageTx = $event; loadTransactions()"
        @update:items-per-page="perPageTx = $event; pageTx = 1; loadTransactions()"
        no-data-text="Sem movimentações no período."
      >
        <template #item.paid_at="{ item }">{{ fmtDateTime(item.paid_at) }}</template>
        <template #item.type="{ item }">
          <v-chip :color="item.type === 'inflow' ? 'success' : 'error'" variant="tonal" size="small">
            {{ item.type === 'inflow' ? 'Entrada' : 'Saída' }}
          </v-chip>
        </template>
        <template #item.description="{ item }">
          {{ item.account?.description ?? '-' }}
          <div class="text-caption text-medium-emphasis">{{ item.account?.category ?? '' }}</div>
        </template>
        <template #item.payment_method="{ item }">{{ item.payment_method?.name ?? '-' }}</template>
        <template #item.amount="{ item }">{{ fmt(item.amount) }}</template>
        <template #item.fee_amount="{ item }">
          <span :class="parseFloat(item.fee_amount) > 0 ? 'text-warning' : 'text-medium-emphasis'">
            {{ fmt(item.fee_amount) }}
          </span>
        </template>
        <template #item.net_amount="{ item }">
          <span class="font-weight-medium">{{ fmt(item.net_amount) }}</span>
        </template>
      </v-data-table-server>
    </v-card>
  </v-container>
</template>
