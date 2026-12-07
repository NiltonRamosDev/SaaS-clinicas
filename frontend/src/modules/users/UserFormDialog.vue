<script setup>
import { reactive, ref, watch } from 'vue'
import roleService from '@/services/roleService'
import unitService from '@/services/unitService'
import userService from '@/services/userService'
import { useAuthStore } from '@/stores/auth'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  userId: {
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
const roles = ref([])
const units = ref([])

const fieldErrors = reactive({
  name: [],
  email: [],
  password: [],
  role_id: [],
  status: [],
  unit_ids: [],
})

const userForm = reactive({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  role_id: null,
  status: 'active',
  unit_ids: [],
})

const statusOptions = [
  { title: 'Ativo', value: 'active' },
  { title: 'Inativo', value: 'inactive' },
]

const rules = {
  requiredName: (value) => !!value?.trim() || 'O nome é obrigatório.',
  requiredEmail: (value) => !!value?.trim() || 'O e-mail é obrigatório.',
  email: (value) =>
    !value ||
    /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ||
    'Informe um e-mail válido.',
  requiredRole: (value) => !!value || 'Selecione um perfil de acesso.',
  password: (value) => {
    if (!props.userId && !value) {
      return 'A senha é obrigatória.'
    }
    if (value && value.length < 8) {
      return 'A senha deve ter ao menos 8 caracteres.'
    }
    return true
  },
  passwordConfirm: (value) =>
    value === userForm.password || 'As senhas não conferem.',
}

function clearErrors() {
  Object.keys(fieldErrors).forEach((key) => {
    fieldErrors[key] = []
  })
  errorMessage.value = ''
}

function resetForm() {
  Object.assign(userForm, {
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    role_id: null,
    status: 'active',
    unit_ids: [],
  })
  clearErrors()
  form.value?.resetValidation()
}

async function loadOptions() {
  const [rolesResult, unitsResult] = await Promise.all([
    roleService.list({ all: 1, status: 'active' }),
    unitService.list({ all: 1 }),
  ])

  roles.value = (rolesResult.data || []).filter((role) => {
    if (role.slug === 'owner' && auth.user?.role !== 'owner' && !auth.user?.is_super_admin) {
      return false
    }
    return true
  })
  units.value = unitsResult.data || []
}

async function loadUser() {
  loading.value = true
  clearErrors()

  try {
    await loadOptions()

    if (!props.userId) {
      resetForm()
      return
    }

    const result = await userService.get(props.userId)
    const data = result.data

    Object.assign(userForm, {
      name: data.name || '',
      email: data.email || '',
      password: '',
      password_confirmation: '',
      role_id: data.role_id || data.role_relation?.id || null,
      status: data.status || 'active',
      unit_ids: (data.units || []).map((unit) => unit.id),
    })
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message ||
      'Não foi possível carregar os dados do usuário.'
  } finally {
    loading.value = false
  }
}

function closeDialog() {
  emit('update:modelValue', false)
}

async function saveUser() {
  clearErrors()

  const validation = await form.value.validate()
  if (!validation.valid) return

  loading.value = true

  const payload = {
    name: userForm.name,
    email: userForm.email,
    role_id: userForm.role_id,
    status: userForm.status,
    unit_ids: userForm.unit_ids,
  }

  if (userForm.password) {
    payload.password = userForm.password
    payload.password_confirmation = userForm.password_confirmation
  }

  try {
    if (props.userId) {
      await userService.update(props.userId, payload)
    } else {
      await userService.create(payload)
    }

    if (props.userId && props.userId === auth.user?.id) {
      await auth.refreshUser()
    }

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
        error.response?.data?.message || 'Não foi possível salvar o usuário.'
    }
  } finally {
    loading.value = false
  }
}

watch(
  () => [props.modelValue, props.userId],
  ([isOpen]) => {
    if (isOpen) {
      loadUser()
    }
  },
)
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="680"
    persistent
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card rounded="lg">
      <v-card-title class="d-flex align-center justify-space-between pa-5">
        <span class="text-h6 font-weight-bold">
          {{
            readonly
              ? 'Dados do usuário'
              : userId
                ? 'Editar usuário'
                : 'Novo usuário'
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

        <v-form ref="form" @submit.prevent="saveUser">
          <v-row>
            <v-col cols="12" md="6">
              <v-text-field
                v-model="userForm.name"
                label="Nome completo *"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :rules="[rules.requiredName]"
                :error-messages="fieldErrors.name"
                autofocus
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-text-field
                v-model="userForm.email"
                label="E-mail *"
                type="email"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :rules="[rules.requiredEmail, rules.email]"
                :error-messages="fieldErrors.email"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-select
                v-model="userForm.role_id"
                :items="roles"
                item-title="name"
                item-value="id"
                label="Perfil de acesso *"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :rules="[rules.requiredRole]"
                :error-messages="fieldErrors.role_id"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-select
                v-model="userForm.status"
                :items="statusOptions"
                label="Situação"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :error-messages="fieldErrors.status"
              />
            </v-col>

            <v-col cols="12">
              <v-select
                v-model="userForm.unit_ids"
                :items="units"
                item-title="name"
                item-value="id"
                label="Unidades vinculadas"
                variant="outlined"
                density="comfortable"
                multiple
                chips
                closable-chips
                :readonly="readonly"
                :error-messages="fieldErrors.unit_ids"
              />
            </v-col>

            <template v-if="!readonly">
              <v-col cols="12" md="6">
                <v-text-field
                  v-model="userForm.password"
                  :label="userId ? 'Nova senha (opcional)' : 'Senha *'"
                  type="password"
                  variant="outlined"
                  density="comfortable"
                  autocomplete="new-password"
                  :rules="[rules.password]"
                  :error-messages="fieldErrors.password"
                />
              </v-col>

              <v-col cols="12" md="6">
                <v-text-field
                  v-model="userForm.password_confirmation"
                  :label="
                    userId ? 'Confirmar nova senha' : 'Confirmar senha *'
                  "
                  type="password"
                  variant="outlined"
                  density="comfortable"
                  autocomplete="new-password"
                  :rules="[rules.passwordConfirm]"
                />
              </v-col>
            </template>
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
          @click="saveUser"
        >
          Salvar usuário
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
