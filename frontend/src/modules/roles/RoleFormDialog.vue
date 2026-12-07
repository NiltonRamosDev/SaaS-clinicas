<script setup>
import { computed, reactive, ref, watch } from 'vue'
import roleService from '@/services/roleService'
import { useAuthStore } from '@/stores/auth'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  roleId: {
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
const allPermissions = ref([])

const fieldErrors = reactive({
  name: [],
  slug: [],
  description: [],
  status: [],
  permission_ids: [],
})

const roleForm = reactive({
  name: '',
  slug: '',
  description: '',
  status: 'active',
  is_system: false,
  permission_ids: [],
})

const statusOptions = [
  { title: 'Ativo', value: 'active' },
  { title: 'Inativo', value: 'inactive' },
]

const moduleLabels = {
  dashboard: 'Dashboard',
  organization: 'Organização',
  units: 'Unidades',
  users: 'Usuários',
  roles: 'Perfis e Permissões',
  patients: 'Pacientes',
}

const groupedPermissions = computed(() => {
  const groups = {}

  for (const permission of allPermissions.value) {
    if (!groups[permission.module]) {
      groups[permission.module] = {
        module: permission.module,
        label: moduleLabels[permission.module] || permission.module,
        items: [],
      }
    }
    groups[permission.module].items.push(permission)
  }

  return Object.values(groups)
})

const rules = {
  requiredName: (value) => !!value?.trim() || 'O nome do perfil é obrigatório.',
}

function clearErrors() {
  Object.keys(fieldErrors).forEach((key) => {
    fieldErrors[key] = []
  })
  errorMessage.value = ''
}

function resetForm() {
  Object.assign(roleForm, {
    name: '',
    slug: '',
    description: '',
    status: 'active',
    is_system: false,
    permission_ids: [],
  })
  clearErrors()
  form.value?.resetValidation()
}

function isModuleAllSelected(items) {
  return items.every((item) => roleForm.permission_ids.includes(item.id))
}

function toggleModule(items) {
  if (props.readonly) return

  const ids = items.map((item) => item.id)

  if (isModuleAllSelected(items)) {
    roleForm.permission_ids = roleForm.permission_ids.filter(
      (id) => !ids.includes(id),
    )
  } else {
    const merged = new Set([...roleForm.permission_ids, ...ids])
    roleForm.permission_ids = Array.from(merged)
  }
}

async function loadRole() {
  loading.value = true
  clearErrors()

  try {
    const permissionsResult = await roleService.listPermissions()
    allPermissions.value = permissionsResult.data || []

    if (!props.roleId) {
      resetForm()
      return
    }

    const result = await roleService.get(props.roleId)
    const data = result.data

    Object.assign(roleForm, {
      name: data.name || '',
      slug: data.slug || '',
      description: data.description || '',
      status: data.status || 'active',
      is_system: Boolean(data.is_system),
      permission_ids: (data.permissions || []).map((p) => p.id),
    })
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message ||
      'Não foi possível carregar os dados do perfil.'
  } finally {
    loading.value = false
  }
}

function closeDialog() {
  emit('update:modelValue', false)
}

async function saveRole() {
  clearErrors()

  const validation = await form.value.validate()
  if (!validation.valid) return

  loading.value = true

  const payload = {
    name: roleForm.name,
    description: roleForm.description || null,
    status: roleForm.status,
    permission_ids: roleForm.permission_ids,
  }

  if (!roleForm.is_system && roleForm.slug) {
    payload.slug = roleForm.slug
  }

  try {
    if (props.roleId) {
      await roleService.update(props.roleId, payload)
    } else {
      await roleService.create(payload)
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
        error.response?.data?.message || 'Não foi possível salvar o perfil.'
    }
  } finally {
    loading.value = false
  }
}

watch(
  () => [props.modelValue, props.roleId],
  ([isOpen]) => {
    if (isOpen) {
      loadRole()
    }
  },
)
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="760"
    persistent
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card rounded="lg">
      <v-card-title class="d-flex align-center justify-space-between pa-5">
        <span class="text-h6 font-weight-bold">
          {{
            readonly
              ? 'Dados do perfil'
              : roleId
                ? 'Editar perfil e permissões'
                : 'Novo perfil'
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

        <v-form ref="form" @submit.prevent="saveRole">
          <v-row>
            <v-col cols="12" md="6">
              <v-text-field
                v-model="roleForm.name"
                label="Nome do perfil *"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :rules="[rules.requiredName]"
                :error-messages="fieldErrors.name"
                autofocus
              />
            </v-col>

            <v-col cols="12" md="3">
              <v-text-field
                v-model="roleForm.slug"
                label="Identificador"
                placeholder="Gerado automaticamente"
                variant="outlined"
                density="comfortable"
                :readonly="readonly || roleForm.is_system"
                :error-messages="fieldErrors.slug"
              />
            </v-col>

            <v-col cols="12" md="3">
              <v-select
                v-model="roleForm.status"
                :items="statusOptions"
                label="Situação"
                variant="outlined"
                density="comfortable"
                :readonly="readonly || roleForm.slug === 'owner'"
                :error-messages="fieldErrors.status"
              />
            </v-col>

            <v-col cols="12">
              <v-text-field
                v-model="roleForm.description"
                label="Descrição"
                variant="outlined"
                density="comfortable"
                :readonly="readonly"
                :error-messages="fieldErrors.description"
              />
            </v-col>
          </v-row>

          <div class="d-flex align-center justify-space-between mt-2 mb-3">
            <div class="text-subtitle-2 font-weight-bold">
              Permissões do perfil
            </div>
            <div
              v-if="fieldErrors.permission_ids.length > 0"
              class="text-caption text-error"
            >
              {{ fieldErrors.permission_ids[0] }}
            </div>
          </div>

          <v-row>
            <v-col
              v-for="group in groupedPermissions"
              :key="group.module"
              cols="12"
              md="6"
            >
              <v-card variant="outlined" rounded="lg" class="pa-3 h-100">
                <div class="d-flex align-center justify-space-between mb-2">
                  <span class="text-subtitle-2 font-weight-bold text-primary">
                    {{ group.label }}
                  </span>

                  <v-btn
                    v-if="!readonly"
                    size="x-small"
                    variant="text"
                    color="primary"
                    @click="toggleModule(group.items)"
                  >
                    {{
                      isModuleAllSelected(group.items)
                        ? 'Desmarcar'
                        : 'Marcar todos'
                    }}
                  </v-btn>
                </div>

                <v-checkbox
                  v-for="permission in group.items"
                  :key="permission.id"
                  v-model="roleForm.permission_ids"
                  :value="permission.id"
                  :label="permission.label"
                  :readonly="readonly"
                  density="compact"
                  hide-details
                  color="primary"
                />
              </v-card>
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
          @click="saveRole"
        >
          Salvar perfil
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
