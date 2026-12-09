<script setup>
import { computed, onMounted, ref } from 'vue'
import subscriptionService from '@/services/subscriptionService'

const loading = ref(false)
const checkoutLoading = ref(false)
const errorMsg = ref('')
const feedbackMsg = ref('')
const data = ref(null)
const showCheckoutDialog = ref(false)
const checkoutForm = ref({
  plan_id: null,
  billing_cycle: 'monthly',
  billing_type: 'UNDEFINED',
})

const statusConfig = {
  trialing: { color: 'info', label: 'Período de teste' },
  active: { color: 'success', label: 'Ativa' },
  past_due: { color: 'warning', label: 'Inadimplente' },
  suspended: { color: 'error', label: 'Suspensa' },
  cancelled: { color: 'default', label: 'Cancelada' },
}

const invoiceStatusConfig = {
  pending: { color: 'warning', label: 'Pendente' },
  paid: { color: 'success', label: 'Paga' },
  overdue: { color: 'error', label: 'Vencida' },
  cancelled: { color: 'default', label: 'Cancelada' },
}

const sub = computed(() => data.value?.subscription ?? null)
const usage = computed(() => data.value?.usage ?? null)
const gateway = computed(() => data.value?.gateway ?? { enabled: false, environment: 'sandbox' })

function usagePct(active, limit) {
  if (!limit) return 0
  return Math.min(100, Math.round((active / limit) * 100))
}

function fmtCurrency(v) {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
}

function fmtDate(v) {
  if (!v) return '-'
  return new Date(v).toLocaleDateString('pt-BR')
}

async function load() {
  loading.value = true
  errorMsg.value = ''
  try {
    data.value = await subscriptionService.getCurrentSubscription()
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Não foi possível carregar os dados da assinatura.'
  } finally {
    loading.value = false
  }
}

function openCheckout() {
  checkoutForm.value = {
    plan_id: sub.value?.plan?.id ?? null,
    billing_cycle: sub.value?.billing_cycle || 'monthly',
    billing_type: 'UNDEFINED',
  }
  showCheckoutDialog.value = true
}

async function submitCheckout() {
  checkoutLoading.value = true
  errorMsg.value = ''
  feedbackMsg.value = ''
  try {
    const inv = await subscriptionService.createCheckout(checkoutForm.value)
    showCheckoutDialog.value = false
    feedbackMsg.value = 'Cobrança gerada com sucesso via Asaas! Use o link abaixo ou o PIX Copia e Cola para pagar.'
    await load()
    if (inv?.invoice_url) {
      window.open(inv.invoice_url, '_blank', 'noopener')
    }
  } catch (err) {
    errorMsg.value =
      err.response?.data?.message ||
      Object.values(err.response?.data?.errors || {})[0]?.[0] ||
      'Não foi possível gerar a cobrança no Asaas.'
  } finally {
    checkoutLoading.value = false
  }
}

async function copyPix(code) {
  try {
    await navigator.clipboard.writeText(code)
    feedbackMsg.value = 'Código PIX Copia e Cola copiado!'
  } catch {
    errorMsg.value = 'Não foi possível copiar o código PIX automaticamente.'
  }
}

onMounted(load)
</script>

<template>
  <v-container fluid class="pa-6">
    <div class="d-flex flex-wrap align-center mb-6 gap-3">
      <div>
        <h1 class="text-h6 font-weight-bold">Assinatura e Limites do Plano</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Acompanhe o plano contratado, consumo de usuários e unidades e histórico de faturas.
        </p>
      </div>
      <v-spacer />
      <v-chip
        v-if="gateway.enabled && gateway.environment === 'sandbox'"
        color="warning"
        variant="tonal"
        size="small"
        class="mr-2"
      >
        Asaas Sandbox (Testes)
      </v-chip>
      <v-btn
        v-if="gateway.enabled && sub"
        color="primary"
        variant="flat"
        prepend-icon="mdi-qrcode"
        @click="openCheckout"
      >
        Pagar / Contratar Plano
      </v-btn>
    </div>

    <v-alert v-if="errorMsg" type="error" variant="tonal" density="compact" class="mb-4" closable @click:close="errorMsg = ''">
      {{ errorMsg }}
    </v-alert>
    <v-alert v-if="feedbackMsg" type="success" variant="tonal" density="compact" class="mb-4" closable @click:close="feedbackMsg = ''">
      {{ feedbackMsg }}
    </v-alert>

    <v-progress-linear v-if="loading" indeterminate color="primary" class="mb-4" />

    <template v-if="sub">
      <v-alert
        v-if="sub.status === 'suspended'"
        type="error"
        variant="tonal"
        class="mb-4"
        prominent
      >
        <strong>Assinatura suspensa:</strong>
        {{ sub.suspension_reason || 'Entre em contato com o suporte para regularizar o acesso.' }}
      </v-alert>

      <v-alert
        v-else-if="sub.status === 'past_due'"
        type="warning"
        variant="tonal"
        class="mb-4"
      >
        Existem pendências financeiras na sua assinatura. Regularize para evitar a suspensão automática.
      </v-alert>

      <v-alert
        v-else-if="sub.status === 'trialing'"
        type="info"
        variant="tonal"
        class="mb-4"
      >
        Você está no período de teste gratuito.
        <span v-if="sub.trial_days_remaining !== null">
          Restam <strong>{{ sub.trial_days_remaining }} dia(s)</strong> (término em {{ fmtDate(sub.trial_ends_at) }}).
        </span>
      </v-alert>

      <v-row dense class="mb-6">
        <v-col cols="12" md="4">
          <v-card class="pa-5" rounded="lg" variant="outlined">
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="text-caption text-medium-emphasis">Plano atual</span>
              <v-chip
                :color="statusConfig[sub.status]?.color ?? 'default'"
                variant="tonal"
                size="small"
              >
                {{ statusConfig[sub.status]?.label ?? sub.status }}
              </v-chip>
            </div>
            <div class="text-h5 font-weight-bold">{{ sub.plan?.name }}</div>
            <div class="text-body-2 text-medium-emphasis mt-1">
              {{ sub.plan?.description }}
            </div>
            <v-divider class="my-3" />
            <div class="text-body-2">
              Ciclo:
              <strong>{{ sub.billing_cycle === 'yearly' ? 'Anual' : 'Mensal' }}</strong>
              ·
              <strong>
                {{
                  fmtCurrency(
                    sub.billing_cycle === 'yearly'
                      ? sub.plan?.price_yearly
                      : sub.plan?.price_monthly,
                  )
                }}
              </strong>
            </div>
            <div class="text-caption text-medium-emphasis mt-1">
              Período vigente até {{ fmtDate(sub.current_period_end) }}
            </div>
          </v-card>
        </v-col>

        <v-col cols="12" md="4" v-if="usage">
          <v-card class="pa-5" rounded="lg" variant="outlined">
            <div class="text-caption text-medium-emphasis mb-2">Usuários ativos</div>
            <div class="text-h5 font-weight-bold">
              {{ usage.users.active }}
              <span class="text-body-1 text-medium-emphasis">
                / {{ usage.users.limit ?? 'Ilimitado' }}
              </span>
            </div>
            <v-progress-linear
              v-if="usage.users.limit"
              :model-value="usagePct(usage.users.active, usage.users.limit)"
              :color="usagePct(usage.users.active, usage.users.limit) >= 90 ? 'error' : 'primary'"
              height="8"
              rounded
              class="mt-3"
            />
            <div class="text-caption text-medium-emphasis mt-2">
              Usuários ativos consomem o limite do plano contratado.
            </div>
          </v-card>
        </v-col>

        <v-col cols="12" md="4" v-if="usage">
          <v-card class="pa-5" rounded="lg" variant="outlined">
            <div class="text-caption text-medium-emphasis mb-2">Unidades ativas</div>
            <div class="text-h5 font-weight-bold">
              {{ usage.units.active }}
              <span class="text-body-1 text-medium-emphasis">
                / {{ usage.units.limit ?? 'Ilimitado' }}
              </span>
            </div>
            <v-progress-linear
              v-if="usage.units.limit"
              :model-value="usagePct(usage.units.active, usage.units.limit)"
              :color="usagePct(usage.units.active, usage.units.limit) >= 90 ? 'error' : 'teal'"
              height="8"
              rounded
              class="mt-3"
            />
            <div class="text-caption text-medium-emphasis mt-2">
              Para expandir unidades ou equipe, solicite mudança de plano ao fornecedor.
            </div>
          </v-card>
        </v-col>
      </v-row>

      <!-- Planos disponíveis -->
      <v-card class="mb-6" rounded="lg" elevation="0" border v-if="data?.available_plans?.length">
        <v-card-title class="text-subtitle-2 py-3 px-4">Planos Disponíveis</v-card-title>
        <v-divider />
        <v-table density="comfortable">
          <thead>
            <tr>
              <th>Plano</th>
              <th class="text-right">Mensal</th>
              <th class="text-right">Anual</th>
              <th class="text-right">Limite Usuários</th>
              <th class="text-right">Limite Unidades</th>
              <th class="text-right">Teste</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="plan in data.available_plans" :key="plan.id">
              <td class="font-weight-medium">
                {{ plan.name }}
                <v-chip
                  v-if="plan.id === sub.plan?.id"
                  size="x-small"
                  color="primary"
                  variant="tonal"
                  class="ml-2"
                >
                  Atual
                </v-chip>
              </td>
              <td class="text-right">{{ fmtCurrency(plan.price_monthly) }}</td>
              <td class="text-right">{{ fmtCurrency(plan.price_yearly) }}</td>
              <td class="text-right">{{ plan.max_users ?? 'Ilimitado' }}</td>
              <td class="text-right">{{ plan.max_units ?? 'Ilimitado' }}</td>
              <td class="text-right">{{ plan.trial_days }} dias</td>
            </tr>
          </tbody>
        </v-table>
      </v-card>

      <!-- Histórico de Faturas -->
      <v-card rounded="lg" elevation="0" border>
        <v-card-title class="text-subtitle-2 py-3 px-4">Faturas da Assinatura</v-card-title>
        <v-divider />
        <v-table density="comfortable">
          <thead>
            <tr>
              <th>Vencimento</th>
              <th>Plano</th>
              <th class="text-right">Valor</th>
              <th>Status</th>
              <th>Pagamento</th>
              <th>Link / PIX</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="inv in data.invoices" :key="inv.id">
              <td>{{ fmtDate(inv.due_date) }}</td>
              <td>{{ inv.plan?.name ?? '-' }}</td>
              <td class="text-right font-weight-medium">{{ fmtCurrency(inv.amount) }}</td>
              <td>
                <v-chip
                  :color="invoiceStatusConfig[inv.status]?.color ?? 'default'"
                  variant="tonal"
                  size="small"
                >
                  {{ invoiceStatusConfig[inv.status]?.label ?? inv.status }}
                </v-chip>
              </td>
              <td>{{ inv.paid_at ? fmtDate(inv.paid_at) : '-' }}</td>
              <td>
                <div class="d-flex align-center ga-2">
                  <v-btn
                    v-if="inv.invoice_url && ['pending', 'overdue'].includes(inv.status)"
                    :href="inv.invoice_url"
                    target="_blank"
                    rel="noopener"
                    size="x-small"
                    color="primary"
                    variant="tonal"
                    prepend-icon="mdi-open-in-new"
                  >
                    Pagar fatura
                  </v-btn>
                  <v-btn
                    v-if="inv.pix_qr_code && ['pending', 'overdue'].includes(inv.status)"
                    size="x-small"
                    color="teal"
                    variant="tonal"
                    prepend-icon="mdi-content-copy"
                    @click="copyPix(inv.pix_qr_code)"
                  >
                    Copiar PIX
                  </v-btn>
                  <span v-if="!inv.invoice_url && !inv.pix_qr_code" class="text-caption text-medium-emphasis">
                    {{ inv.payment_reference || '-' }}
                  </span>
                </div>
              </td>
            </tr>
            <tr v-if="!data.invoices?.length">
              <td colspan="6" class="text-center text-medium-emphasis py-6">
                Nenhuma fatura emitida até o momento.
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card>

      <!-- Dialog Checkout Asaas -->
      <v-dialog v-model="showCheckoutDialog" max-width="480">
        <v-card>
          <v-card-title class="py-4 px-6">Contratar / Pagar Assinatura</v-card-title>
          <v-divider />
          <v-card-text class="pt-4">
            <v-select
              v-model="checkoutForm.plan_id"
              :items="data.available_plans"
              item-title="name"
              item-value="id"
              label="Plano"
              density="compact"
              class="mb-3"
            />
            <v-select
              v-model="checkoutForm.billing_cycle"
              :items="[
                { value: 'monthly', label: 'Mensal' },
                { value: 'yearly', label: 'Anual' },
              ]"
              item-title="label"
              item-value="value"
              label="Ciclo de cobrança"
              density="compact"
              class="mb-3"
            />
            <v-select
              v-model="checkoutForm.billing_type"
              :items="[
                { value: 'UNDEFINED', label: 'Escolher no link (PIX, Boleto ou Cartão)' },
                { value: 'PIX', label: 'PIX (aprovação imediata)' },
                { value: 'BOLETO', label: 'Boleto Bancário' },
                { value: 'CREDIT_CARD', label: 'Cartão de Crédito' },
              ]"
              item-title="label"
              item-value="value"
              label="Forma de pagamento"
              density="compact"
            />
          </v-card-text>
          <v-divider />
          <v-card-actions class="px-6 py-3">
            <v-spacer />
            <v-btn variant="text" @click="showCheckoutDialog = false">Cancelar</v-btn>
            <v-btn color="primary" variant="flat" :loading="checkoutLoading" @click="submitCheckout">
              Gerar Cobrança
            </v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>
    </template>
  </v-container>
</template>
