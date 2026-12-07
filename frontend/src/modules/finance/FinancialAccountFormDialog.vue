<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import financialService from '@/services/financialService'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  account: { type: Object, default: null }, // null = novo
  units: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const show = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const saving = ref(false)
const errorMsg = ref('')
const fieldErrors = ref({})
const paymentMethods = ref([])

const defaultForm = () => ({
  unit_id: null,
  type: 'receivable',
  category: '',
  description: '',
  counterparty_name: '',
  amount: '',
  discount_amount: '',
  fine_amount: '',
  due_date: '',
  notes: '',
})

const form = ref(defaultForm())

const typeOptions = [
  { value: 'receivable', label: 'Conta a Receber' },
  { value: 'payable', label: 'Conta a Pagar' },
]

const categoryOptions = [
  'Consulta',
  'Exame',
  'Procedimento',
  'Honorário Profissional',
  'Aluguel',
  'Fornecedor',
  'Folha de Pagamento',
  'Materiais',
  'Outros',
]

function resetForm() {
  fieldErrors.value = {}
  errorMsg.value = ''
  if (props.account) {
    form.value = {
      unit_id: props.account.unit_id ?? null,
      type: props.account.type,
      category: props.account.category ?? '',
      description: props.account.description ?? '',
      counterparty_name: props.account.counterparty_name ?? '',
      amount: props.account.amount ?? '',
      discount_amount: props.account.discount_amount ?? '',
      fine_amount: props.account.fine_amount ?? '',
      due_date: props.account.due_date ?? '',
      notes: props.account.notes ?? '',
    }
  } else {
    form.value = defaultForm()
  }
}

watch(() => props.modelValue, (v) => { if (v) resetForm() })
onMounted(async () => {
  const res = await financialService.listPaymentMethods({ status: 'active' })
  paymentMethods.value = res.data ?? []
})

async function save() {
  saving.value = true
  errorMsg.value = ''
  fieldErrors.value = {}
  try {
    const payload = {
      ...form.value,
      amount: parseFloat(form.value.amount) || 0,
      discount_amount: parseFloat(form.value.discount_amount) || 0,
      fine_amount: parseFloat(form.value.fine_amount) || 0,
    }
    if (props.account?.id) {
      await financialService.updateAccount(props.account.id, payload)
    } else {
      await financialService.createAccount(payload)
    }
    emit('saved')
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
</script>

<template>
  <v-dialog v-model="show" max-width="680" persistent scrollable>
    <v-card>
      <v-card-title class="text-subtitle-1 font-weight-bold py-4 px-6">
        {{ account ? 'Editar Lançamento' : 'Novo Lançamento Financeiro' }}
      </v-card-title>

      <v-divider />

      <v-card-text class="pt-4">
        <v-alert v-if="errorMsg" type="error" density="compact" class="mb-4" closable @click:close="errorMsg = ''">
          {{ errorMsg }}
        </v-alert>

        <v-row dense>
          <v-col cols="12" md="6">
            <v-select
              v-model="form.type"
              :items="typeOptions"
              item-title="label"
              item-value="value"
              label="Tipo *"
              :error-messages="fieldErrors.type"
              :disabled="!!account"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-select
              v-model="form.unit_id"
              :items="units"
              item-title="name"
              item-value="id"
              label="Unidade *"
              :error-messages="fieldErrors.unit_id"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-combobox
              v-model="form.category"
              :items="categoryOptions"
              label="Categoria *"
              :error-messages="fieldErrors.category"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              v-model="form.due_date"
              label="Vencimento *"
              type="date"
              :error-messages="fieldErrors.due_date"
            />
          </v-col>
          <v-col cols="12">
            <v-text-field
              v-model="form.description"
              label="Descrição *"
              :error-messages="fieldErrors.description"
            />
          </v-col>
          <v-col cols="12">
            <v-text-field
              v-model="form.counterparty_name"
              label="Paciente / Fornecedor"
              :error-messages="fieldErrors.counterparty_name"
            />
          </v-col>
          <v-col cols="12" md="4">
            <v-text-field
              v-model="form.amount"
              label="Valor *"
              type="number"
              min="0.01"
              step="0.01"
              prefix="R$"
              :error-messages="fieldErrors.amount"
            />
          </v-col>
          <v-col cols="12" md="4">
            <v-text-field
              v-model="form.discount_amount"
              label="Desconto"
              type="number"
              min="0"
              step="0.01"
              prefix="R$"
              :error-messages="fieldErrors.discount_amount"
            />
          </v-col>
          <v-col cols="12" md="4">
            <v-text-field
              v-model="form.fine_amount"
              label="Juros / Multa"
              type="number"
              min="0"
              step="0.01"
              prefix="R$"
              :error-messages="fieldErrors.fine_amount"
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
        <v-btn color="primary" variant="flat" :loading="saving" @click="save">
          {{ account ? 'Salvar' : 'Criar' }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
