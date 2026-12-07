<script setup>
import { ref, watch } from 'vue'
import professionalService from '@/services/professionalService'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  professional: { type: Object, default: null },
  units: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const loading = ref(false)
const saving = ref(false)
const errorMessage = ref('')
const schedules = ref([])

const weekDays = [
  { title: 'Domingo', value: 0 },
  { title: 'Segunda-feira', value: 1 },
  { title: 'Terça-feira', value: 2 },
  { title: 'Quarta-feira', value: 3 },
  { title: 'Quinta-feira', value: 4 },
  { title: 'Sexta-feira', value: 5 },
  { title: 'Sábado', value: 6 },
]

watch(
  () => props.modelValue,
  async (open) => {
    if (!open || !props.professional?.id) return
    loading.value = true
    errorMessage.value = ''
    try {
      const response = await professionalService.getSchedules(props.professional.id)
      schedules.value = (response.data || []).map((item) => ({
        unit_id: item.unit_id,
        day_of_week: item.day_of_week,
        start_time: item.start_time,
        end_time: item.end_time,
        status: item.status || 'active',
      }))
    } catch (error) {
      errorMessage.value = error.response?.data?.message || 'Erro ao carregar horários.'
    } finally {
      loading.value = false
    }
  }
)

function addSlot() {
  const defaultUnitId = props.professional?.units?.[0]?.id || props.units[0]?.id || null
  schedules.value.push({
    unit_id: defaultUnitId,
    day_of_week: 1,
    start_time: '08:00',
    end_time: '12:00',
    status: 'active',
  })
}

function removeSlot(index) {
  schedules.value.splice(index, 1)
}

async function submit() {
  if (!props.professional?.id) return
  saving.value = true
  errorMessage.value = ''
  try {
    await professionalService.syncSchedules(props.professional.id, schedules.value)
    emit('saved')
    emit('update:modelValue', false)
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao salvar grade de horários.'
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
        Grade de horários — {{ professional?.name }}
      </v-card-title>
      <v-divider />
      <v-card-text class="pa-5">
        <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
          {{ errorMessage }}
        </v-alert>

        <div class="d-flex justify-space-between align-center mb-4">
          <span class="text-body-2 text-medium-emphasis">
            Defina os dias e horários de atendimento por unidade.
          </span>
          <v-btn size="small" color="primary" variant="tonal" prepend-icon="mdi-plus" @click="addSlot">
            Adicionar horário
          </v-btn>
        </div>

        <v-progress-linear v-if="loading" indeterminate class="mb-4" />

        <div v-if="!loading && schedules.length === 0" class="text-center py-6 text-medium-emphasis">
          Nenhum horário configurado (agenda livre para a unidade).
        </div>

        <v-row v-for="(slot, idx) in schedules" :key="idx" align="center" class="mb-2">
          <v-col cols="12" md="4">
            <v-select
              v-model="slot.unit_id"
              :items="professional?.units?.length ? professional.units : units"
              item-title="name"
              item-value="id"
              label="Unidade"
              variant="outlined"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="12" md="3">
            <v-select
              v-model="slot.day_of_week"
              :items="weekDays"
              label="Dia"
              variant="outlined"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="5" md="2">
            <v-text-field
              v-model="slot.start_time"
              type="time"
              label="Início"
              variant="outlined"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="5" md="2">
            <v-text-field
              v-model="slot.end_time"
              type="time"
              label="Fim"
              variant="outlined"
              density="compact"
              hide-details
            />
          </v-col>
          <v-col cols="2" md="1" class="text-right">
            <v-btn icon="mdi-delete-outline" size="small" color="error" variant="text" @click="removeSlot(idx)" />
          </v-col>
        </v-row>
      </v-card-text>
      <v-divider />
      <v-card-actions class="pa-4 justify-end">
        <v-btn variant="text" @click="emit('update:modelValue', false)">Cancelar</v-btn>
        <v-btn color="primary" :loading="saving" @click="submit">Salvar grade</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
