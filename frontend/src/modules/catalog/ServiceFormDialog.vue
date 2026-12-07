<script setup>
import { computed, ref, watch } from 'vue'
import serviceCatalogService from '@/services/serviceCatalogService'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  service: { type: Object, default: null },
  specialties: { type: Array, default: () => [] },
  units: { type: Array, default: () => [] },
  professionals: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const saving = ref(false)
const errorMessage = ref('')
const form = ref({
  specialty_id: null,
  name: '',
  code: '',
  description: '',
  duration_minutes: 30,
  price: 0,
  status: 'active',
  unit_ids: [],
  professional_ids: [],
})

const isEdit = computed(() => Boolean(props.service?.id))

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    errorMessage.value = ''
    if (props.service) {
      form.value = {
        specialty_id: props.service.specialty_id || null,
        name: props.service.name || '',
        code: props.service.code || '',
        description: props.service.description || '',
        duration_minutes: props.service.duration_minutes ?? 30,
        price: Number(props.service.price ?? 0),
        status: props.service.status || 'active',
        unit_ids: (props.service.units || []).map((u) => u.id),
        professional_ids: (props.service.professionals || []).map((p) => p.id),
      }
    } else {
      form.value = {
        specialty_id: null,
        name: '',
        code: '',
        description: '',
        duration_minutes: 30,
        price: 0,
        status: 'active',
        unit_ids: [],
        professional_ids: [],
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
      duration_minutes: Number(form.value.duration_minutes),
      price: Number(form.value.price),
    }
    if (isEdit.value) {
      await serviceCatalogService.update(props.service.id, payload)
    } else {
      await serviceCatalogService.create(payload)
    }
    emit('saved')
    emit('update:modelValue', false)
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao salvar serviço.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="680"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card rounded="lg">
      <v-card-title class="pa-5 pb-3 font-weight-bold">
        {{ isEdit ? 'Editar serviço / procedimento' : 'Novo serviço / procedimento' }}
      </v-card-title>
      <v-divider />
      <v-form @submit.prevent="submit">
        <v-card-text class="pa-5">
          <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
            {{ errorMessage }}
          </v-alert>

          <v-row>
            <v-col cols="12" md="8">
              <v-text-field
                v-model="form.name"
                label="Nome do serviço / procedimento *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="12" md="4">
              <v-text-field
                v-model="form.code"
                label="Código"
                variant="outlined"
                density="comfortable"
              />
            </v-col>
            <v-col cols="12" md="6">
              <v-select
                v-model="form.specialty_id"
                :items="specialties"
                item-title="name"
                item-value="id"
                label="Especialidade"
                variant="outlined"
                density="comfortable"
                clearable
              />
            </v-col>
            <v-col cols="6" md="3">
              <v-text-field
                v-model.number="form.duration_minutes"
                type="number"
                min="5"
                max="480"
                label="Duração (min) *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="6" md="3">
              <v-text-field
                v-model.number="form.price"
                type="number"
                step="0.01"
                min="0"
                prefix="R$"
                label="Valor *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="12">
              <v-select
                v-model="form.unit_ids"
                :items="units"
                item-title="name"
                item-value="id"
                label="Unidades onde é ofertado"
                variant="outlined"
                density="comfortable"
                multiple
                chips
                closable-chips
              />
            </v-col>
            <v-col cols="12">
              <v-select
                v-model="form.professional_ids"
                :items="professionals"
                item-title="name"
                item-value="id"
                label="Profissionais habilitados"
                variant="outlined"
                density="comfortable"
                multiple
                chips
                closable-chips
              />
            </v-col>
            <v-col cols="12" md="8">
              <v-textarea
                v-model="form.description"
                label="Descrição"
                variant="outlined"
                density="comfortable"
                rows="2"
              />
            </v-col>
            <v-col cols="12" md="4">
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
