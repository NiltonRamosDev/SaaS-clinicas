<script setup>
import { onMounted, ref } from 'vue'
import subscriptionService from '@/services/subscriptionService'

const loading = ref(false)
const processingOverdue = ref(false)
const errorMsg = ref('')
const feedbackMsg = ref('')
const activeTab = ref('subscriptions')

const overview = ref(null)
const plans = ref([])
const subscriptions = ref([])
const filterStatus = ref('')

// Dialogs
const showPlanDialog = ref(false)
const editingPlan = ref(null)
const planForm = ref({
  name: '',
  slug: '',
  description: '',
  price_monthly: 199,
  price_yearly: 1990,
  max_users: 15,
  max_units: 3,
  trial_days: 14,
  is_default: false,
  status: 'active',
})

const showChangePlanDialog = ref(false)
const selectedSub = ref(null)
const changePlanForm = ref({ plan_id: null, billing_cycle: 'monthly' })

const showInvoiceDialog = ref(false)
const invoiceForm = ref({ amount: '', due_date: '', notes: '' })

const statusConfig = {
  trialing: { color: 'info', label: 'Em teste' },
  active: { color: 'success', label: 'Ativa' },
  past_due: { color: 'warning', label: 'Inadimplente' },
  suspended: { color: 'error', label: 'Suspensa' },
  cancelled: { color: 'default', label: 'Cancelada' },
}

function fmtCurrency(v) {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
}

function fmtDate(v) {
  if (!v) return '-'
  return new Date(v).toLocaleDateString('pt-BR')
}

async function loadAll() {
  loading.value = true
  errorMsg.value = ''
  try {
    const [ov, pl, subs] = await Promise.all([
      subscriptionService.getPlatformOverview(),
      subscriptionService.listPlans(),
      subscriptionService.listSubscriptions(filterStatus.value ? { status: filterStatus.value } : {}),
    ])
    overview.value = ov
    plans.value = pl.data ?? []
    subscriptions.value = subs.data ?? []
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Erro ao carregar painel do fornecedor.'
  } finally {
    loading.value = false
  }
}

function openNewPlan() {
  editingPlan.value = null
  planForm.value = {
    name: '',
    slug: '',
    description: '',
    price_monthly: 199,
    price_yearly: 1990,
    max_users: 15,
    max_units: 3,
    trial_days: 14,
    is_default: false,
    status: 'active',
  }
  showPlanDialog.value = true
}

function openEditPlan(plan) {
  editingPlan.value = plan
  planForm.value = {
    name: plan.name,
    slug: plan.slug,
    description: plan.description || '',
    price_monthly: Number(plan.price_monthly),
    price_yearly: Number(plan.price_yearly),
    max_users: plan.max_users,
    max_units: plan.max_units,
    trial_days: plan.trial_days,
    is_default: !!plan.is_default,
    status: plan.status,
  }
  showPlanDialog.value = true
}

async function savePlan() {
  errorMsg.value = ''
  try {
    const payload = {
      ...planForm.value,
      max_users: planForm.value.max_users ? Number(planForm.value.max_users) : null,
      max_units: planForm.value.max_units ? Number(planForm.value.max_units) : null,
    }
    if (editingPlan.value) {
      await subscriptionService.updatePlan(editingPlan.value.id, payload)
      feedbackMsg.value = 'Plano atualizado com sucesso.'
    } else {
      await subscriptionService.createPlan(payload)
      feedbackMsg.value = 'Plano cadastrado com sucesso.'
    }
    showPlanDialog.value = false
    await loadAll()
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Não foi possível salvar o plano.'
  }
}

function openChangePlan(sub) {
  selectedSub.value = sub
  changePlanForm.value = {
    plan_id: sub.plan?.id ?? null,
    billing_cycle: sub.billing_cycle || 'monthly',
  }
  showChangePlanDialog.value = true
}

async function confirmChangePlan() {
  try {
    await subscriptionService.changeSubscriptionPlan(selectedSub.value.id, changePlanForm.value)
    showChangePlanDialog.value = false
    feedbackMsg.value = 'Plano da assinatura atualizado.'
    await loadAll()
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Não foi possível alterar o plano.'
  }
}

function openNewInvoice(sub) {
  selectedSub.value = sub
  invoiceForm.value = {
    amount: sub.billing_cycle === 'yearly' ? sub.plan?.price_yearly : sub.plan?.price_monthly,
    due_date: new Date(Date.now() + 5 * 86400000).toISOString().slice(0, 10),
    notes: '',
  }
  showInvoiceDialog.value = true
}

async function confirmNewInvoice() {
  try {
    await subscriptionService.createInvoice(selectedSub.value.id, invoiceForm.value)
    showInvoiceDialog.value = false
    feedbackMsg.value = 'Fatura gerada com sucesso.'
    await loadAll()
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Erro ao gerar fatura.'
  }
}

async function payInvoice(invoice) {
  try {
    await subscriptionService.payInvoice(invoice.id, { payment_method: 'manual' })
    feedbackMsg.value = `Fatura #${invoice.id} marcada como paga.`
    await loadAll()
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Erro ao registrar pagamento.'
  }
}

async function generateAsaasLink(invoice) {
  try {
    await subscriptionService.generateAsaasCharge(invoice.id, 'UNDEFINED')
    feedbackMsg.value = `Link de pagamento Asaas gerado para a fatura #${invoice.id}.`
    await loadAll()
  } catch (err) {
    errorMsg.value =
      err.response?.data?.message ||
      Object.values(err.response?.data?.errors || {})[0]?.[0] ||
      'Erro ao gerar cobrança no Asaas.'
  }
}

async function suspendSub(sub) {
  const reason = prompt('Motivo da suspensão:', 'Inadimplência')
  if (reason === null) return
  try {
    await subscriptionService.suspendSubscription(sub.id, reason)
    feedbackMsg.value = `Assinatura de ${sub.organization?.name} suspensa.`
    await loadAll()
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Erro ao suspender.'
  }
}

async function reactivateSub(sub) {
  try {
    await subscriptionService.reactivateSubscription(sub.id)
    feedbackMsg.value = `Assinatura de ${sub.organization?.name} reativada.`
    await loadAll()
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Erro ao reativar.'
  }
}

async function runOverdueCheck() {
  processingOverdue.value = true
  try {
    const res = await subscriptionService.processOverdue(7)
    feedbackMsg.value = `Processamento concluído: ${res.invoices_marked_overdue} fatura(s) vencida(s), ${res.subscriptions_past_due} inadimplente(s), ${res.subscriptions_suspended} suspensa(s).`
    await loadAll()
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Erro ao processar inadimplência.'
  } finally {
    processingOverdue.value = false
  }
}

onMounted(loadAll)
</script>

<template>
  <v-container fluid class="pa-6">
    <div class="d-flex flex-wrap align-center mb-6 gap-3">
      <div>
        <h1 class="text-h6 font-weight-bold">Painel Administrativo do Fornecedor SaaS</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Gestão de planos, assinaturas, limites, inadimplência, suspensão e reativação de clínicas.
        </p>
      </div>
      <v-spacer />
      <v-btn
        variant="outlined"
        color="warning"
        prepend-icon="mdi-clock-alert-outline"
        :loading="processingOverdue"
        class="mr-2"
        @click="runOverdueCheck"
      >
        Verificar Inadimplência
      </v-btn>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openNewPlan">
        Novo Plano
      </v-btn>
    </div>

    <v-alert v-if="errorMsg" type="error" variant="tonal" density="compact" class="mb-4" closable @click:close="errorMsg = ''">
      {{ errorMsg }}
    </v-alert>
    <v-alert v-if="feedbackMsg" type="success" variant="tonal" density="compact" class="mb-4" closable @click:close="feedbackMsg = ''">
      {{ feedbackMsg }}
    </v-alert>

    <!-- KPIs do Fornecedor -->
    <v-row dense class="mb-6" v-if="overview">
      <v-col cols="12" sm="6" md="2">
        <v-card class="pa-3" rounded="lg" color="primary" variant="tonal">
          <div class="text-caption">Organizações</div>
          <div class="text-h6 font-weight-bold">{{ overview.organizations_total }}</div>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="2">
        <v-card class="pa-3" rounded="lg" color="success" variant="tonal">
          <div class="text-caption">Ativas / Teste</div>
          <div class="text-h6 font-weight-bold">
            {{ overview.subscriptions.active }} / {{ overview.subscriptions.trialing }}
          </div>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="2">
        <v-card class="pa-3" rounded="lg" color="warning" variant="tonal">
          <div class="text-caption">Inadimplentes</div>
          <div class="text-h6 font-weight-bold">{{ overview.subscriptions.past_due }}</div>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="2">
        <v-card class="pa-3" rounded="lg" color="error" variant="tonal">
          <div class="text-caption">Suspensas</div>
          <div class="text-h6 font-weight-bold">{{ overview.subscriptions.suspended }}</div>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="2">
        <v-card class="pa-3" rounded="lg" color="teal" variant="tonal">
          <div class="text-caption">MRR Estimado</div>
          <div class="text-h6 font-weight-bold">{{ fmtCurrency(overview.mrr_estimated) }}</div>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="2">
        <v-card class="pa-3" rounded="lg" variant="outlined">
          <div class="text-caption text-medium-emphasis">Faturas Vencidas</div>
          <div class="text-h6 font-weight-bold text-error">
            {{ fmtCurrency(overview.invoices.overdue_amount) }}
          </div>
        </v-card>
      </v-col>
    </v-row>

    <v-card rounded="lg" elevation="0" border>
      <v-tabs v-model="activeTab" color="primary">
        <v-tab value="subscriptions">Assinaturas e Cobrança</v-tab>
        <v-tab value="plans">Planos Comerciais</v-tab>
      </v-tabs>
      <v-divider />

      <v-window v-model="activeTab">
        <!-- Assinaturas -->
        <v-window-item value="subscriptions">
          <div class="pa-4 d-flex align-center gap-3">
            <v-select
              v-model="filterStatus"
              :items="[
                { value: '', label: 'Todos os status' },
                { value: 'trialing', label: 'Em teste' },
                { value: 'active', label: 'Ativa' },
                { value: 'past_due', label: 'Inadimplente' },
                { value: 'suspended', label: 'Suspensa' },
              ]"
              item-title="label"
              item-value="value"
              label="Filtrar status"
              density="compact"
              hide-details
              max-width="240"
              @update:model-value="loadAll"
            />
          </div>
          <v-table density="comfortable">
            <thead>
              <tr>
                <th>Organização</th>
                <th>Plano</th>
                <th>Uso (Usuários / Unidades)</th>
                <th>Status</th>
                <th>Faturas Recentes</th>
                <th class="text-right">Ações</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="s in subscriptions" :key="s.id">
                <td>
                  <div class="font-weight-medium">{{ s.organization?.name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ s.organization?.email || s.organization?.slug }}</div>
                </td>
                <td>
                  {{ s.plan?.name }}
                  <div class="text-caption text-medium-emphasis">{{ s.billing_cycle === 'yearly' ? 'Anual' : 'Mensal' }}</div>
                </td>
                <td>
                  Usuários: <strong>{{ s.usage?.users_active ?? 0 }}/{{ s.usage?.users_limit ?? '∞' }}</strong>
                  <br />
                  Unidades: <strong>{{ s.usage?.units_active ?? 0 }}/{{ s.usage?.units_limit ?? '∞' }}</strong>
                </td>
                <td>
                  <v-chip :color="statusConfig[s.status]?.color ?? 'default'" variant="tonal" size="small">
                    {{ statusConfig[s.status]?.label ?? s.status }}
                  </v-chip>
                  <div v-if="s.suspension_reason" class="text-caption text-error mt-1">
                    {{ s.suspension_reason }}
                  </div>
                </td>
                <td>
                  <div v-for="inv in (s.invoices || []).slice(0, 2)" :key="inv.id" class="d-flex align-center gap-1 mb-1">
                    <span class="text-caption">{{ fmtDate(inv.due_date) }} · {{ fmtCurrency(inv.amount) }} ({{ inv.status }})</span>
                    <v-btn
                      v-if="['pending', 'overdue'].includes(inv.status)"
                      size="x-small"
                      color="success"
                      variant="tonal"
                      @click="payInvoice(inv)"
                    >
                      Baixar
                    </v-btn>
                    <v-btn
                      v-if="['pending', 'overdue'].includes(inv.status) && !inv.invoice_url"
                      size="x-small"
                      color="primary"
                      variant="tonal"
                      @click="generateAsaasLink(inv)"
                    >
                      Asaas
                    </v-btn>
                    <v-btn
                      v-if="inv.invoice_url && ['pending', 'overdue'].includes(inv.status)"
                      :href="inv.invoice_url"
                      target="_blank"
                      rel="noopener"
                      size="x-small"
                      color="info"
                      variant="text"
                      icon="mdi-open-in-new"
                      title="Abrir link Asaas"
                    />
                  </div>
                </td>
                <td class="text-right">
                  <v-btn icon="mdi-swap-horizontal" size="small" variant="text" title="Trocar plano" @click="openChangePlan(s)" />
                  <v-btn icon="mdi-file-document-plus-outline" size="small" variant="text" title="Gerar fatura" @click="openNewInvoice(s)" />
                  <v-btn
                    v-if="s.status !== 'suspended'"
                    icon="mdi-pause-circle-outline"
                    size="small"
                    variant="text"
                    color="error"
                    title="Suspender"
                    @click="suspendSub(s)"
                  />
                  <v-btn
                    v-else
                    icon="mdi-play-circle-outline"
                    size="small"
                    variant="text"
                    color="success"
                    title="Reativar"
                    @click="reactivateSub(s)"
                  />
                </td>
              </tr>
            </tbody>
          </v-table>
        </v-window-item>

        <!-- Planos -->
        <v-window-item value="plans">
          <v-table density="comfortable">
            <thead>
              <tr>
                <th>Nome</th>
                <th class="text-right">Mensal</th>
                <th class="text-right">Anual</th>
                <th class="text-right">Usuários</th>
                <th class="text-right">Unidades</th>
                <th class="text-right">Teste</th>
                <th class="text-right">Assinaturas</th>
                <th>Status</th>
                <th class="text-right">Ações</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in plans" :key="p.id">
                <td class="font-weight-medium">
                  {{ p.name }}
                  <v-chip v-if="p.is_default" size="x-small" color="primary" variant="tonal" class="ml-1">Padrão</v-chip>
                </td>
                <td class="text-right">{{ fmtCurrency(p.price_monthly) }}</td>
                <td class="text-right">{{ fmtCurrency(p.price_yearly) }}</td>
                <td class="text-right">{{ p.max_users ?? 'Ilimitado' }}</td>
                <td class="text-right">{{ p.max_units ?? 'Ilimitado' }}</td>
                <td class="text-right">{{ p.trial_days }} dias</td>
                <td class="text-right">{{ p.subscriptions_count ?? 0 }}</td>
                <td>
                  <v-chip :color="p.status === 'active' ? 'success' : 'default'" variant="tonal" size="small">
                    {{ p.status === 'active' ? 'Ativo' : 'Inativo' }}
                  </v-chip>
                </td>
                <td class="text-right">
                  <v-btn icon="mdi-pencil-outline" size="small" variant="text" color="primary" @click="openEditPlan(p)" />
                </td>
              </tr>
            </tbody>
          </v-table>
        </v-window-item>
      </v-window>
    </v-card>

    <!-- Dialog Criar/Editar Plano -->
    <v-dialog v-model="showPlanDialog" max-width="600">
      <v-card>
        <v-card-title class="py-4 px-6">{{ editingPlan ? 'Editar Plano' : 'Novo Plano' }}</v-card-title>
        <v-divider />
        <v-card-text class="pt-4">
          <v-row dense>
            <v-col cols="12" md="6"><v-text-field v-model="planForm.name" label="Nome *" density="compact" /></v-col>
            <v-col cols="12" md="6"><v-text-field v-model="planForm.slug" label="Slug" :disabled="!!editingPlan" density="compact" /></v-col>
            <v-col cols="12"><v-text-field v-model="planForm.description" label="Descrição" density="compact" /></v-col>
            <v-col cols="6"><v-text-field v-model="planForm.price_monthly" label="Preço Mensal (R$)" type="number" density="compact" /></v-col>
            <v-col cols="6"><v-text-field v-model="planForm.price_yearly" label="Preço Anual (R$)" type="number" density="compact" /></v-col>
            <v-col cols="4"><v-text-field v-model="planForm.max_users" label="Máx. Usuários (vazio=∞)" type="number" density="compact" /></v-col>
            <v-col cols="4"><v-text-field v-model="planForm.max_units" label="Máx. Unidades (vazio=∞)" type="number" density="compact" /></v-col>
            <v-col cols="4"><v-text-field v-model="planForm.trial_days" label="Dias de Teste" type="number" density="compact" /></v-col>
            <v-col cols="6">
              <v-select
                v-model="planForm.status"
                :items="[{ value: 'active', label: 'Ativo' }, { value: 'inactive', label: 'Inativo' }]"
                item-title="label"
                item-value="value"
                label="Status"
                density="compact"
              />
            </v-col>
            <v-col cols="6" class="d-flex align-center">
              <v-switch v-model="planForm.is_default" label="Plano padrão de trial" color="primary" density="compact" hide-details />
            </v-col>
          </v-row>
        </v-card-text>
        <v-divider />
        <v-card-actions class="px-6 py-3">
          <v-spacer />
          <v-btn variant="text" @click="showPlanDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" @click="savePlan">Salvar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Dialog Trocar Plano -->
    <v-dialog v-model="showChangePlanDialog" max-width="460">
      <v-card>
        <v-card-title class="py-4 px-6">Alterar Plano da Assinatura</v-card-title>
        <v-divider />
        <v-card-text class="pt-4">
          <v-select
            v-model="changePlanForm.plan_id"
            :items="plans.filter((p) => p.status === 'active')"
            item-title="name"
            item-value="id"
            label="Plano"
            density="compact"
            class="mb-3"
          />
          <v-select
            v-model="changePlanForm.billing_cycle"
            :items="[{ value: 'monthly', label: 'Mensal' }, { value: 'yearly', label: 'Anual' }]"
            item-title="label"
            item-value="value"
            label="Ciclo de cobrança"
            density="compact"
          />
        </v-card-text>
        <v-divider />
        <v-card-actions class="px-6 py-3">
          <v-spacer />
          <v-btn variant="text" @click="showChangePlanDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" @click="confirmChangePlan">Confirmar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Dialog Gerar Fatura -->
    <v-dialog v-model="showInvoiceDialog" max-width="460">
      <v-card>
        <v-card-title class="py-4 px-6">Gerar Fatura de Assinatura</v-card-title>
        <v-divider />
        <v-card-text class="pt-4">
          <v-text-field v-model="invoiceForm.amount" label="Valor (R$)" type="number" density="compact" class="mb-3" />
          <v-text-field v-model="invoiceForm.due_date" label="Vencimento" type="date" density="compact" class="mb-3" />
          <v-text-field v-model="invoiceForm.notes" label="Observações" density="compact" />
        </v-card-text>
        <v-divider />
        <v-card-actions class="px-6 py-3">
          <v-spacer />
          <v-btn variant="text" @click="showInvoiceDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" @click="confirmNewInvoice">Gerar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>
