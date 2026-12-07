<script setup>
import { ref, computed, watch } from 'vue'
import financialService from '@/services/financialService'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  account: { type: Object, required: true },
  paymentMethods: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue', 'settled'])

const show = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const saving = ref(false)
const errorMsg = ref('')
const fieldErrors = ref({})

const form = ref({ amount: '', payment_method_id: null, paid_at: '', reference: '', notes: '' })

function resetForm() {
  fieldErrors.value = {}
  errorMsg.value = ''
  const remaining = props.account
    ? (parseFloat(props.account.amount) - parseFloat(props.account.discount_amount || 0) + parseFloat(props.account.fine_amount || 0) - parseFloat(props.account.paid_amount || 0))
    : 0
  form.value = {
    amount: remaining > 0 ? remaining.toFixed(2) : '',
    payment_method_id: null,
    paid_at: new Date().toISOString().slice(0, 10),
    reference: '',
    notes: '',
  }
}

watch(() => props.modelValue, (v) => { if (v) resetForm() })

async function save() {
  saving.value = true
  errorMsg.value = ''
  fieldErrors.value = {}
  try {
    await financialService.settleAccount(props.account.id, {
      amount: parseFloat(form.value.amount),
      payment_method_id: form.value.payment_method_id || undefined,
      paid_at: form.value.paid_at || undefined,
      reference: form.value.reference || undefined,
      notes: form.value.notes || undefined,
    })
    emit('settled')
    show.value = false
  } catch (err) {
    if (err.response?.status === 422) {
      fieldErrors.value = err.response.data.errors ?? {}
      errorMsg.value = err.response.data.message ?? 'Verifique os campos.'
    } else {
      errorMsg.value = 'Ocorreu um erro. Tente novamente.'
    }
  } finally {
    saving.value = false
  }
}

const remaining = computed(() => {
  if (!props.account) return 0
  const net = parseFloat(props.account.amount) - parseFloat(props.account.discount_amount || 0) + parseFloat(props.account.fine_amount || 0)
  return Math.max(0, net - parseFloat(props.account.paid_amount || 0))
})

const fmt = (v) => Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
</script>

<template>
  <v-dialog v-model="show" max-width="500" persistent>
    <v-card>
      <v-card-title class="text-subtitle-1 font-weight-bold py-4 px-6">
        Registrar Baixa
      </v-card-title>
      <v-divider />

      <v-card-text class="pt-4">
        <v-alert v-if="errorMsg" type="error" density="compact" class="mb-4" closable @click:close="errorMsg = ''">
          {{ errorMsg }}
        </v-alert>

        <div class="mb-4 text-body-2">
          <span class="text-medium-emphasis">Saldo em aberto:</span>
          <span class="font-weight-bold ml-2">{{ fmt(remaining) }}</span>
        </div>

        <v-row dense>
          <v-col cols="12">
            <v-text-field
              v-model="form.amount"
              label="Valor da baixa *"
              type="number"
              min="0.01"
              :max="remaining"
              step="0.01"
              prefix="R$"
              :error-messages="fieldErrors.amount"
            />
          </v-col>
          <v-col cols="12">
            <v-select
              v-model="form.payment_method_id"
              :items="paymentMethods"
              item-title="name"
              item-value="id"
              label="Forma de pagamento"
              clearable
              :error-messages="fieldErrors.payment_method_id"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              v-model="form.paid_at"
              label="Data do pagamento"
              type="date"
              :error-messages="fieldErrors.paid_at"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              v-model="form.reference"
              label="Nº referência / Comprovante"
              :error-messages="fieldErrors.reference"
            />
          </v-col>
          <v-col cols="12">
            <v-textarea
              v-model="form.notes"
              label="Observações"
              rows="2"
              auto-grow
              :error-messages="fieldErrors.notes"
            />
          </v-col>
        </v-row>
      </v-card-text>

      <v-divider />
      <v-card-actions class="px-6 py-3">
        <v-spacer />
        <v-btn variant="text" @click="show = false">Cancelar</v-btn>
        <v-btn color="success" variant="flat" :loading="saving" @click="save">Registrar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
