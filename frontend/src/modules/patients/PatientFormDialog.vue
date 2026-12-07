<script setup>
import { computed, reactive, ref, watch } from 'vue'
import patientService from '@/services/patientService'
import { formatCpf, isValidCpf, stripDigits } from '@/utils/formatters'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  patientId: {
    type: Number,
    default: null,
  },
  readonly: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const form = ref(null)
const loading = ref(false)
const errorMessage = ref('')

const fieldErrors = reactive({
  name: [],
  social_name: [],
  cpf: [],
  birth_date: [],
  phone: [],
  email: [],
  accepts_notifications: [],
  status: [],
})

const patient = reactive({
  name: '',
  social_name: '',
  cpf: '',
  birth_date: '',
  phone: '',
  email: '',
  accepts_notifications: true,
  status: 'active',
})

const statusOptions = [
  { title: 'Ativo', value: 'active' },
  { title: 'Inativo', value: 'inactive' },
]

const cpfMasked = computed({
  get: () => formatCpf(patient.cpf),
  set(value) {
    patient.cpf = stripDigits(value).slice(0, 11)
  },
})

const rules = {
  required: (value) => !!value?.trim() || 'O nome é obrigatório.',
  max255: (value) =>
    !value || value.length <= 255 || 'Máximo de 255 caracteres.',
  cpfRequired: (value) => !!value?.trim() || 'O CPF é obrigatório.',
  cpfLength: (value) =>
    !value ||
    stripDigits(value).length === 11 ||
    'O CPF deve conter 11 dígitos.',
  cpfValid: (value) =>
    !value || isValidCpf(value) || 'O CPF informado é inválido.',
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
  Object.assign(patient, {
    name: '',
    social_name: '',
    cpf: '',
    birth_date: '',
    phone: '',
    email: '',
    accepts_notifications: true,
    status: 'active',
  })

  clearErrors()
  form.value?.resetValidation()
}

async function loadPatient() {
  if (!props.patientId) {
    resetForm()
    return
  }

  loading.value = true
  clearErrors()

  try {
    const result = await patientService.get(props.patientId)
    const data = result.data

    Object.assign(patient, {
      name: data.name || '',
      social_name: data.social_name || '',
      cpf: data.cpf || '',
      birth_date: data.birth_date ? data.birth_date.substring(0, 10) : '',
      phone: data.phone || '',
      email: data.email || '',
      accepts_notifications: data.accepts_notifications ?? true,
      status: data.status || 'active',
    })
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message ||
      'Não foi possível carregar os dados do paciente.'
  } finally {
    loading.value = false
  }
}

function closeDialog() {
  emit('update:modelValue', false)
}

watch(
  () => [props.modelValue, props.patientId],
  ([isOpen]) => {
    if (isOpen) {
      loadPatient()
    }
  },
)

async function savePatient() {
  clearErrors()

  const validation = await form.value.validate()

  if (!validation.valid) {
    return
  }

  loading.value = true

  const data = {
    name: patient.name,
    social_name: patient.social_name || null,
    cpf: stripDigits(patient.cpf) || null,
    birth_date: patient.birth_date || null,
    phone: patient.phone || null,
    email: patient.email || null,
    accepts_notifications: patient.accepts_notifications,
    status: patient.status,
  }

  try {
    if (props.patientId) {
      await patientService.update(props.patientId, data)
    } else {
      await patientService.create(data)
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
        error.response?.data?.message ||
        'Não foi possível salvar o paciente. Tente novamente.'
    }
  } finally {
    loading.value = false
  }
}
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
            props.readonly
              ? 'Dados do paciente'
              : props.patientId
                ? 'Editar paciente'
                : 'Novo paciente'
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

        <v-form ref="form" @submit.prevent="savePatient">
          <v-row>
            <v-col cols="12">
              <v-text-field
                v-model="patient.name"
                label="Nome completo *"
                variant="outlined"
                density="comfortable"
                :readonly="props.readonly"
                :rules="[rules.required, rules.max255]"
                :error-messages="fieldErrors.name"
                autofocus
              />
            </v-col>

            <v-col cols="12">
              <v-text-field
                v-model="patient.social_name"
                label="Nome social"
                variant="outlined"
                density="comfortable"
                :readonly="props.readonly"
                :error-messages="fieldErrors.social_name"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-text-field
                v-model="cpfMasked"
                label="CPF *"
                placeholder="000.000.000-00"
                variant="outlined"
                density="comfortable"
                :readonly="props.readonly"
                :rules="[rules.cpfRequired, rules.cpfLength, rules.cpfValid]"
                :error-messages="fieldErrors.cpf"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-text-field
                v-model="patient.birth_date"
                label="Data de nascimento"
                type="date"
                variant="outlined"
                density="comfortable"
                :readonly="props.readonly"
                :error-messages="fieldErrors.birth_date"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-text-field
                v-model="patient.phone"
                label="Telefone"
                placeholder="(00) 00000-0000"
                variant="outlined"
                density="comfortable"
                :readonly="props.readonly"
                :error-messages="fieldErrors.phone"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-text-field
                v-model="patient.email"
                label="E-mail"
                variant="outlined"
                density="comfortable"
                :readonly="props.readonly"
                :rules="[rules.email]"
                :error-messages="fieldErrors.email"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-select
                v-model="patient.status"
                :items="statusOptions"
                label="Situação"
                variant="outlined"
                density="comfortable"
                :readonly="props.readonly"
                :error-messages="fieldErrors.status"
              />
            </v-col>

            <v-col cols="12">
              <v-switch
                v-model="patient.accepts_notifications"
                label="Autoriza receber lembretes e avisos de consulta por e-mail/WhatsApp"
                color="primary"
                density="comfortable"
                hide-details
                :readonly="props.readonly"
                :error-messages="fieldErrors.accepts_notifications"
              />
            </v-col>
          </v-row>

          <div class="text-caption text-medium-emphasis">
            * Campos obrigatórios: nome completo e CPF.
          </div>
        </v-form>
      </v-card-text>

      <v-divider />

      <v-card-actions class="pa-5">
        <v-spacer />

        <v-btn variant="text" :disabled="loading" @click="closeDialog">
          {{ props.readonly ? 'Fechar' : 'Cancelar' }}
        </v-btn>

        <v-btn
          v-if="!props.readonly"
          color="primary"
          :loading="loading"
          prepend-icon="mdi-content-save-outline"
          @click="savePatient"
        >
          Salvar paciente
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
