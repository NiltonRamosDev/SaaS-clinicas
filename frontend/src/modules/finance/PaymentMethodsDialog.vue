<script setup>
import { ref, computed, watch } from 'vue'
import financialService from '@/services/financialService'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue', 'updated'])

const show = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const loading = ref(false)
const saving = ref(false)
const errorMsg = ref('')
const fieldErrors = ref({})
const methods = ref([])
const editingId = ref(null)

const typeOptions = [
  { value: 'cash', label: 'Dinheiro' },
  { value: 'pix', label: 'PIX' },
  { value: 'debit_card', label: 'Cartão de Débito' },
  { value: 'credit_card', label: 'Cartão de Crédito' },
  { value: 'boleto', label: 'Boleto Bancário' },
  { value: 'bank_transfer', label: 'Transferência Bancária' },
  { value: 'insurance', label: 'Convênio' },
  { value: 'other', label: 'Outro' },
]

const defaultForm = () => ({
  name: '',
  type: 'pix',
  fee_percent: 0,
  settlement_days: 0,
  status: 'active',
})

const form = ref(defaultForm())

async function loadMethods() {
  loading.value = true
  try {
    const res = await financialService.listPaymentMethods()
    methods.value = res.data ?? []
  } finally {
    loading.value = false
  }
}

watch(
  () => props.modelValue,
  (open) => {
    if (open) {
      resetForm()
      loadMethods()
    }
  },
)

function resetForm() {
  editingId.value = null
  form.value = defaultForm()
  errorMsg.value = ''
  fieldErrors.value = {}
}

function startEdit(method) {
  editingId.value = method.id
  errorMsg.value = ''
  fieldErrors.value = {}
  form.value = {
    name: method.name,
    type: method.type,
    fee_percent: Number(method.fee_percent ?? 0),
    settlement_days: Number(method.settlement_days ?? 0),
    status: method.status,
  }
}

async function save() {
  saving.value = true
  errorMsg.value = ''
  fieldErrors.value = {}
  try {
    const payload = {
      ...form.value,
      fee_percent: Number(form.value.fee_percent) || 0,
      settlement_days: Number(form.value.settlement_days) || 0,
    }
    if (editingId.value) {
      await financialService.updatePaymentMethod(editingId.value, payload)
    } else {
      await financialService.createPaymentMethod(payload)
    }
    resetForm()
    await loadMethods()
    emit('updated')
  } catch (err) {
    if (err.response?.status === 422) {
      fieldErrors.value = err.response.data.errors ?? {}
      errorMsg.value = err.response.data.message ?? 'Verifique os campos.'
    } else {
      errorMsg.value = 'Não foi possível salvar a forma de pagamento.'
    }
  } finally {
    saving.value = false
  }
}

async function toggleStatus(method) {
  const nextStatus = method.status === 'active' ? 'inactive' : 'active'
  await financialService.updatePaymentMethod(method.id, { status: nextStatus })
  await loadMethods()
  emit('updated')
}

function typeLabel(type) {
  return typeOptions.find((o) => o.value === type)?.label ?? type
}
</script>

<template>
  <v-dialog v-model="show" max-width="760" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center py-4 px-6">
        <span class="text-subtitle-1 font-weight-bold">Formas de Pagamento</span>
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="show = false" />
      </v-card-title>
      <v-divider />

      <v-card-text class="pt-4">
        <v-alert
          v-if="errorMsg"
          type="error"
          density="compact"
          class="mb-4"
          closable
          @click:close="errorMsg = ''"
        >
          {{ errorMsg }}
        </v-alert>

        <v-card variant="outlined" rounded="lg" class="pa-4 mb-4">
          <div class="text-subtitle-2 mb-3">
            {{ editingId ? 'Editar forma de pagamento' : 'Nova forma de pagamento' }}
          </div>
          <v-row dense>
            <v-col cols="12" md="4">
              <v-text-field
                v-model="form.name"
                label="Nome *"
                density="compact"
                :error-messages="fieldErrors.name"
              />
            </v-col>
            <v-col cols="12" md="3">
              <v-select
                v-model="form.type"
                :items="typeOptions"
                item-title="label"
                item-value="value"
                label="Tipo *"
                density="compact"
                :error-messages="fieldErrors.type"
              />
            </v-col>
            <v-col cols="6" md="2">
              <v-text-field
                v-model="form.fee_percent"
                label="Taxa (%)"
                type="number"
                min="0"
                max="100"
                step="0.01"
                density="compact"
                :error-messages="fieldErrors.fee_percent"
              />
            </v-col>
            <v-col cols="6" md="3">
              <v-text-field
                v-model="form.settlement_days"
                label="Liquidação (dias)"
                type="number"
                min="0"
                max="365"
                density="compact"
                :error-messages="fieldErrors.settlement_days"
              />
            </v-col>
          </v-row>
          <div class="d-flex justify-end gap-2 mt-2">
            <v-btn v-if="editingId" variant="text" size="small" @click="resetForm">
              Cancelar edição
            </v-btn>
            <v-btn color="primary" variant="flat" size="small" :loading="saving" @click="save">
              {{ editingId ? 'Salvar alterações' : 'Adicionar' }}
            </v-btn>
          </div>
        </v-card>

        <v-progress-linear v-if="loading" indeterminate color="primary" class="mb-2" />

        <v-table density="compact">
          <thead>
            <tr>
              <th>Nome</th>
              <th>Tipo</th>
              <th class="text-right">Taxa (%)</th>
              <th class="text-right">Prazo (dias)</th>
              <th>Status</th>
              <th class="text-right">Ações</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="m in methods" :key="m.id">
              <td class="font-weight-medium">{{ m.name }}</td>
              <td>{{ typeLabel(m.type) }}</td>
              <td class="text-right">{{ Number(m.fee_percent).toFixed(2) }}%</td>
              <td class="text-right">{{ m.settlement_days }}</td>
              <td>
                <v-chip
                  :color="m.status === 'active' ? 'success' : 'default'"
                  variant="tonal"
                  size="x-small"
                >
                  {{ m.status === 'active' ? 'Ativo' : 'Inativo' }}
                </v-chip>
              </td>
              <td class="text-right">
                <v-btn
                  icon="mdi-pencil-outline"
                  size="x-small"
                  variant="text"
                  color="primary"
                  title="Editar"
                  @click="startEdit(m)"
                />
                <v-btn
                  :icon="m.status === 'active' ? 'mdi-pause-circle-outline' : 'mdi-play-circle-outline'"
                  size="x-small"
                  variant="text"
                  :color="m.status === 'active' ? 'warning' : 'success'"
                  :title="m.status === 'active' ? 'Desativar' : 'Ativar'"
                  @click="toggleStatus(m)"
                />
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>
  </v-dialog>
</template>
