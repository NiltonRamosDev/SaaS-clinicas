<script setup>
import { reactive, ref, watch } from 'vue'
import unitService from '@/services/unitService'
import userService from '@/services/userService'
import { useAuthStore } from '@/stores/auth'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  unitId: {
    type: Number,
    default: null,
  },
  readonly: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const auth = useAuthStore()
const form = ref(null)
const loading = ref(false)
const errorMessage = ref('')
const availableUsers = ref([])

const fieldErrors = reactive({
  name: [],
  code: [],
  phone: [],
  email: [],
  address: [],
  status: [],
  user_ids: [],
})

const unit = reactive({
  name: '',
  code: '',
  phone: '',
  email: '',
  address: '',
  status: 'active',
  user_ids: [],
})

const statusOptions = [
  { title: 'Ativa', value: 'active' },
  { title: 'Inativa', value: 'inactive' },
]

const rules = {
  requiredName: (value) =>
    !!value?.trim() || 'O nome da unidade é obrigatório.',
  email: (value) =>
    !value ||
    /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ||
    'Informe um e-mail válido.',
}

function clearErrors() {
  Object.keys(fieldErrors).forEach((key) => {
    fieldErrors[key] = []
  })
  errorMessage.value = ''
}

function resetForm() {
  Object.assign(unit, {
    name: '',
    code: '',
    phone: '',
    email: '',
    address: '',
    status: 'active',
    user_ids: auth.user?.id ? [auth.user.id] : [],
  })
  clearErrors()
  form.value?.resetValidation()
}

async function loadUsersOption() {
  if (!auth.canAny(['users.view', 'units.create', 'units.update'])) {
    availableUsers.value = []
    return
  }

  try {
    const result = await userService.list({ all: 1 })
    availableUsers.value = result.data || []
  } catch {
    availableUsers.value = []
  }
}

async function loadUnit() {
  await loadUsersOption()

  if (!props.unitId) {
    resetForm()
    return
  }

  loading.value = true
  clearErrors()

  try {
    const result = await unitService.get(props.unitId)
    const data = result.data

    Object.assign(unit, {
      name: data.name || '',
      code: data.code || '',
      phone: data.phone || '',
      email: data.email || '',
      address: data.address || '',
      status: data.status || 'active',
      user_ids: (data.users || []).map((user) => user.id),
    })
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message ||
      'Não foi possível carregar os dados da unidade.'
  } finally {
    loading.value = false
  }
}

function closeDialog() {
  emit('update:modelValue', false)
}

async function saveUnit() {
  clearErrors()

  const validation = await form.value.validate()
  if (!validation.valid) return

  loading.value = true

  const payload = {
    name: unit.name,
    code: unit.code || null,
    phone: unit.phone || null,
    email: unit.email || null,
    address: unit.address || null,
    status: unit.status,
    user_ids: unit.user_ids,
  }

  try {
    if (props.unitId) {
      await unitService.update(props.unitId, payload)
    } else {
      await unitService.create(payload)
    }

    await auth.refreshUser()
    closeDialog()
    emit('saved')
  } catch (error) {
    if (error.response?.status === 422) {
      const errors = error.response.data.errors || {}
      Object.keys(fieldErrors).forEach((key) => {
        fieldErrors[key] = errors[key] || []
      })
      errorMessage.value =
        error.response.data.message || 'Verifique os dados informados.'
    } else {
      errorMessage.value =
        error.response?.data?.message || 'Não foi possível salvar a unidade.'
    }
  } finally {
    loading.value = false
  }
}

watch(
  () => [props.modelValue, props.unitId],
  ([isOpen]) => {
    if (isOpen) {
      loadUnit()
    }
  },
)
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="650"
    persistent
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card rounded="lg">
      <v-card-title class="d-flex align-center justify-space-between pa-5">
        <span class="text-h6 font-weight-bold">
          {{
            readonly
              ? 'Dados da unidade'
              : unitId
                ? 'Editar unidade'
                : 'Nova unidade'
          }}
        </span>

        <v-btn
          icon="mdi-close"
          variant="text"
          :disabled="loading"
          @click="closeDialog"
        />
      </v-card-title>

      <v-divider />

      <v-card-text class="pa-5">
        <v-alert
          v-if="errorMessage"
          type="error"
          variant="tonal"
          class="mb-4"
        >
          {{ errorMessage }}
        </v-alert>

        <v-form ref="form" @submit.prevent="saveUnit">
          <v-row>
            <v-col cols="12" md="8">
              <v-text-field
                v-model="unit.name"
                label="Nome da unidade *"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :rules="[rules.requiredName]"
                :error-messages="fieldErrors.name"
                autofocus
              />
            </v-col>

            <v-col cols="12" md="4">
              <v-text-field
                v-model="unit.code"
                label="Código"
                placeholder="EX: CENTRO"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :error-messages="fieldErrors.code"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-text-field
                v-model="unit.phone"
                label="Telefone"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :error-messages="fieldErrors.phone"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-text-field
                v-model="unit.email"
                label="E-mail"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :rules="[rules.email]"
                :error-messages="fieldErrors.email"
              />
            </v-col>

            <v-col cols="12" md="8">
              <v-text-field
                v-model="unit.address"
                label="Endereço"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :error-messages="fieldErrors.address"
              />
            </v-col>

            <v-col cols="12" md="4">
              <v-select
                v-model="unit.status"
                :items="statusOptions"
                label="Situação"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :error-messages="fieldErrors.status"
              />
            </v-col>

            <v-col v-if="availableUsers.length > 0" cols="12">
              <v-select
                v-model="unit.user_ids"
                :items="availableUsers"
                item-title="name"
                item-value="id"
                label="Usuários com acesso à unidade"
                variant="outlined"
                density="comfortable"
                multiple
                chips
                closable-chips
                :readonly="readonly"
                :error-messages="fieldErrors.user_ids"
              />
            </v-col>
          </v-row>
        </v-form>
      </v-card-text>

      <v-divider />

      <v-card-actions class="pa-5">
        <v-spacer />

        <v-btn variant="text" :disabled="loading" @click="closeDialog">
          {{ readonly ? 'Fechar' : 'Cancelar' }}
        </v-btn>

        <v-btn
          v-if="!readonly"
          color="primary"
          :loading="loading"
          prepend-icon="mdi-content-save-outline"
          @click="saveUnit"
        >
          Salvar unidade
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
