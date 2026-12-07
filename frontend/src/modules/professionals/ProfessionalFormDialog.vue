<script setup>
import { computed, ref, watch } from 'vue'
import professionalService from '@/services/professionalService'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  professional: { type: Object, default: null },
  specialties: { type: Array, default: () => [] },
  services: { type: Array, default: () => [] },
  units: { type: Array, default: () => [] },
  users: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const saving = ref(false)
const errorMessage = ref('')
const councilTypes = ['CRM', 'CRO', 'CRP', 'CREFITO', 'COREN', 'CRN', 'CRF', 'CRFa', 'OUTRO']

const form = ref({
  name: '',
  cpf: '',
  council_type: 'CRM',
  council_number: '',
  council_state: 'SP',
  phone: '',
  email: '',
  user_id: null,
  appointment_interval_minutes: 30,
  status: 'active',
  specialty_ids: [],
  service_ids: [],
  unit_ids: [],
})

const isEdit = computed(() => Boolean(props.professional?.id))

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    errorMessage.value = ''
    if (props.professional) {
      form.value = {
        name: props.professional.name || '',
        cpf: props.professional.cpf || '',
        council_type: props.professional.council_type || 'CRM',
        council_number: props.professional.council_number || '',
        council_state: props.professional.council_state || 'SP',
        phone: props.professional.phone || '',
        email: props.professional.email || '',
        user_id: props.professional.user_id || null,
        appointment_interval_minutes: props.professional.appointment_interval_minutes ?? 30,
        status: props.professional.status || 'active',
        specialty_ids: (props.professional.specialties || []).map((s) => s.id),
        service_ids: (props.professional.services || []).map((s) => s.id),
        unit_ids: (props.professional.units || []).map((u) => u.id),
      }
    } else {
      form.value = {
        name: '',
        cpf: '',
        council_type: 'CRM',
        council_number: '',
        council_state: 'SP',
        phone: '',
        email: '',
        user_id: null,
        appointment_interval_minutes: 30,
        status: 'active',
        specialty_ids: [],
        service_ids: [],
        unit_ids: props.units.map((u) => u.id),
      }
    }
  }
)

async function submit() {
  saving.value = true
  errorMessage.value = ''
  try {
    const payload = {
      ...form.value,
      cpf: form.value.cpf || null,
      user_id: form.value.user_id || null,
      appointment_interval_minutes: Number(form.value.appointment_interval_minutes),
    }

    if (isEdit.value) {
      await professionalService.update(props.professional.id, payload)
    } else {
      await professionalService.create(payload)
    }
    emit('saved')
    emit('update:modelValue', false)
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao salvar profissional.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="760"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card rounded="lg">
      <v-card-title class="pa-5 pb-3 font-weight-bold">
        {{ isEdit ? 'Editar profissional' : 'Novo profissional' }}
      </v-card-title>
      <v-divider />
      <v-form @submit.prevent="submit">
        <v-card-text class="pa-5">
          <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
            {{ errorMessage }}
          </v-alert>

          <v-row>
            <v-col cols="12" md="7">
              <v-text-field
                v-model="form.name"
                label="Nome completo *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="12" md="5">
              <v-text-field
                v-model="form.cpf"
                label="CPF"
                placeholder="Somente números"
                variant="outlined"
                density="comfortable"
              />
            </v-col>

            <v-col cols="4" md="3">
              <v-select
                v-model="form.council_type"
                :items="councilTypes"
                label="Conselho *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="5" md="4">
              <v-text-field
                v-model="form.council_number"
                label="Nº Registro *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="3" md="2">
              <v-text-field
                v-model="form.council_state"
                label="UF *"
                maxlength="2"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="12" md="3">
              <v-text-field
                v-model.number="form.appointment_interval_minutes"
                type="number"
                min="5"
                max="240"
                label="Intervalo (min)"
                variant="outlined"
                density="comfortable"
              />
            </v-col>

            <v-col cols="12" md="4">
              <v-text-field
                v-model="form.phone"
                label="Telefone"
                variant="outlined"
                density="comfortable"
              />
            </v-col>
            <v-col cols="12" md="5">
              <v-text-field
                v-model="form.email"
                type="email"
                label="E-mail"
                variant="outlined"
                density="comfortable"
              />
            </v-col>
            <v-col cols="12" md="3">
              <v-select
                v-model="form.status"
                :items="[
                  { title: 'Ativo', value: 'active' },
                  { title: 'Inativo', value: 'inactive' },
                ]"
                label="Situação"
                variant="outlined"
                density="comfortable"
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-select
                v-model="form.unit_ids"
                :items="units"
                item-title="name"
                item-value="id"
                label="Unidades de atuação"
                variant="outlined"
                density="comfortable"
                multiple
                chips
                closable-chips
              />
            </v-col>
            <v-col cols="12" md="6">
              <v-select
                v-model="form.user_id"
                :items="users"
                item-title="name"
                item-value="id"
                label="Usuário do sistema vinculado (opcional)"
                variant="outlined"
                density="comfortable"
                clearable
              />
            </v-col>

            <v-col cols="12" md="6">
              <v-select
                v-model="form.specialty_ids"
                :items="specialties"
                item-title="name"
                item-value="id"
                label="Especialidades"
                variant="outlined"
                density="comfortable"
                multiple
                chips
                closable-chips
              />
            </v-col>
            <v-col cols="12" md="6">
              <v-select
                v-model="form.service_ids"
                :items="services"
                item-title="name"
                item-value="id"
                label="Serviços / Procedimentos habilitados"
                variant="outlined"
                density="comfortable"
                multiple
                chips
                closable-chips
              />
            </v-col>
          </v-row>
        </v-card-text>
        <v-divider />
        <v-card-actions class="pa-4 justify-end">
          <v-btn variant="text" @click="emit('update:modelValue', false)">Cancelar</v-btn>
          <v-btn color="primary" type="submit" :loading="saving">Salvar</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
