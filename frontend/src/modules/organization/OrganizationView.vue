<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import organizationService from '@/services/organizationService'
import { useAuthStore } from '@/stores/auth'
import {
  formatDocument,
  isValidDocument,
  stripDigits,
} from '@/utils/formatters'

const auth = useAuthStore()

const form = ref(null)
const loading = ref(false)
const saving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const summary = reactive({
  status: 'active',
  units_count: 0,
  active_units_count: 0,
  users_count: 0,
  active_users_count: 0,
  patients_count: 0,
})

const organization = reactive({
  name: '',
  legal_name: '',
  slug: '',
  document: '',
  email: '',
  phone: '',
})

const fieldErrors = reactive({
  name: [],
  legal_name: [],
  slug: [],
  document: [],
  email: [],
  phone: [],
})

const canUpdate = computed(() => auth.can('organization.update'))

const documentMasked = computed({
  get: () => formatDocument(organization.document),
  set: (value) => {
    organization.document = stripDigits(value).slice(0, 14)
  },
})

const rules = {
  requiredName: (value) =>
    !!value?.trim() || 'O nome da organização é obrigatório.',
  requiredSlug: (value) =>
    !!value?.trim() || 'O identificador (slug) é obrigatório.',
  document: (value) =>
    !value ||
    isValidDocument(value) ||
    'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.',
  email: (value) =>
    !value ||
    /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ||
    'Informe um e-mail válido.',
}

function clearMessages() {
  errorMessage.value = ''
  successMessage.value = ''
  Object.keys(fieldErrors).forEach((key) => {
    fieldErrors[key] = []
  })
}

async function loadOrganization() {
  loading.value = true
  clearMessages()

  try {
    const result = await organizationService.getCurrent()
    const data = result.data

    Object.assign(organization, {
      name: data.name || '',
      legal_name: data.legal_name || '',
      slug: data.slug || '',
      document: data.document || '',
      email: data.email || '',
      phone: data.phone || '',
    })

    Object.assign(summary, {
      status: data.status || 'active',
      units_count: data.units_count ?? 0,
      active_units_count: data.active_units_count ?? 0,
      users_count: data.users_count ?? 0,
      active_users_count: data.active_users_count ?? 0,
      patients_count: data.patients_count ?? 0,
    })
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message ||
      'Não foi possível carregar os dados da organização.'
  } finally {
    loading.value = false
  }
}

async function saveOrganization() {
  if (!canUpdate.value) return

  clearMessages()

  const validation = await form.value.validate()
  if (!validation.valid) return

  saving.value = true

  try {
    const result = await organizationService.updateCurrent({
      name: organization.name,
      legal_name: organization.legal_name || null,
      slug: organization.slug,
      document: organization.document || null,
      email: organization.email || null,
      phone: organization.phone || null,
    })

    const data = result.data
    Object.assign(organization, {
      name: data.name || '',
      legal_name: data.legal_name || '',
      slug: data.slug || '',
      document: data.document || '',
      email: data.email || '',
      phone: data.phone || '',
    })

    await auth.refreshUser()
    successMessage.value =
      result.message || 'Organização atualizada com sucesso.'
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
        error.response?.data?.message ||
        'Não foi possível salvar os dados da organização.'
    }
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  loadOrganization()
})
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center justify-space-between mb-6">
      <div>
        <h1 class="text-h4 font-weight-bold">Organização</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Dados cadastrais e indicadores gerais da clínica.
        </p>
      </div>

      <v-chip
        :color="summary.status === 'active' ? 'success' : 'default'"
        variant="tonal"
        prepend-icon="mdi-domain"
      >
        {{ summary.status === 'active' ? 'Organização ativa' : 'Inativa' }}
      </v-chip>
    </div>

    <v-row class="mb-4">
      <v-col cols="12" md="4">
        <v-card rounded="lg" elevation="1" class="pa-4">
          <div class="text-caption text-medium-emphasis">Unidades ativas</div>
          <div class="text-h5 font-weight-bold mt-1">
            {{ summary.active_units_count }}
            <span class="text-body-2 text-medium-emphasis">
              / {{ summary.units_count }} total
            </span>
          </div>
        </v-card>
      </v-col>

      <v-col cols="12" md="4">
        <v-card rounded="lg" elevation="1" class="pa-4">
          <div class="text-caption text-medium-emphasis">Usuários ativos</div>
          <div class="text-h5 font-weight-bold mt-1">
            {{ summary.active_users_count }}
            <span class="text-body-2 text-medium-emphasis">
              / {{ summary.users_count }} total
            </span>
          </div>
        </v-card>
      </v-col>

      <v-col cols="12" md="4">
        <v-card rounded="lg" elevation="1" class="pa-4">
          <div class="text-caption text-medium-emphasis">Pacientes</div>
          <div class="text-h5 font-weight-bold mt-1">
            {{ summary.patients_count }}
          </div>
        </v-card>
      </v-col>
    </v-row>

    <v-card rounded="lg" elevation="1">
      <v-card-text class="pa-6">
        <v-alert
          v-if="errorMessage"
          type="error"
          variant="tonal"
          class="mb-4"
        >
          {{ errorMessage }}
        </v-alert>

        <v-alert
          v-if="successMessage"
          type="success"
          variant="tonal"
          class="mb-4"
        >
          {{ successMessage }}
        </v-alert>

        <v-form ref="form" @submit.prevent="saveOrganization">
          <v-row>
            <v-col cols="12" md="6">
              <v-text-field
                v-model="organization.name"
                label="Nome fantasia *"
                variant="outlined"
                density="comfortable"
                :readonly="!canUpdate"
                :rules="[rules.requiredName]"
                :error-messages="fieldErrors.name"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-text-field
                v-model="organization.legal_name"
                label="Razão social"
                variant="outlined"
                density="comfortable"
                :readonly="!canUpdate"
                :error-messages="fieldErrors.legal_name"
              />
            </v-col>

            <v-col cols="12" md="4">
              <v-text-field
                v-model="organization.slug"
                label="Identificador (slug) *"
                variant="outlined"
                density="comfortable"
                :readonly="!canUpdate"
                :rules="[rules.requiredSlug]"
                :error-messages="fieldErrors.slug"
              />
            </v-col>

            <v-col cols="12" md="4">
              <v-text-field
                v-model="documentMasked"
                label="CNPJ / CPF"
                placeholder="00.000.000/0000-00"
                variant="outlined"
                density="comfortable"
                :readonly="!canUpdate"
                :rules="[rules.document]"
                :error-messages="fieldErrors.document"
              />
            </v-col>

            <v-col cols="12" md="4">
              <v-text-field
                v-model="organization.phone"
                label="Telefone"
                placeholder="(00) 00000-0000"
                variant="outlined"
                density="comfortable"
                :readonly="!canUpdate"
                :error-messages="fieldErrors.phone"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-text-field
                v-model="organization.email"
                label="E-mail institucional"
                variant="outlined"
                density="comfortable"
                :readonly="!canUpdate"
                :rules="[rules.email]"
                :error-messages="fieldErrors.email"
              />
            </v-col>
          </v-row>

          <div v-if="canUpdate" class="d-flex justify-end mt-4">
            <v-btn
              type="submit"
              color="primary"
              :loading="saving"
              prepend-icon="mdi-content-save-outline"
            >
              Salvar organização
            </v-btn>
          </div>
        </v-form>

        <v-overlay
          :model-value="loading"
          contained
          class="align-center justify-center"
        >
          <v-progress-circular indeterminate color="primary" />
        </v-overlay>
      </v-card-text>
    </v-card>
  </div>
</template>
