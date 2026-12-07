<script setup>
import { computed, ref, watch } from 'vue'
import appointmentService from '@/services/appointmentService'
import { useAuthStore } from '@/stores/auth'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  patients: { type: Array, default: () => [] },
  professionals: { type: Array, default: () => [] },
  services: { type: Array, default: () => [] },
  rooms: { type: Array, default: () => [] },
  units: { type: Array, default: () => [] },
  defaultDate: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue', 'saved'])
const auth = useAuthStore()

const saving = ref(false)
const loadingSlots = ref(false)
const errorMessage = ref('')
const slots = ref([])

const form = ref({
  unit_id: null,
  patient_id: null,
  professional_id: null,
  service_id: null,
  room_id: null,
  date: '',
  time: '08:00',
  duration_minutes: 30,
  notes: '',
})

const filteredRooms = computed(() =>
  props.rooms.filter((r) => !form.value.unit_id || Number(r.unit_id) === Number(form.value.unit_id))
)

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    errorMessage.value = ''
    slots.value = []
    form.value = {
      unit_id: auth.selectedUnitId || props.units[0]?.id || null,
      patient_id: null,
      professional_id: null,
      service_id: null,
      room_id: null,
      date: props.defaultDate || new Date().toISOString().slice(0, 10),
      time: '08:00',
      duration_minutes: 30,
      notes: '',
    }
  }
)

watch(
  () => form.value.service_id,
  (serviceId) => {
    const svc = props.services.find((s) => Number(s.id) === Number(serviceId))
    if (svc?.duration_minutes) {
      form.value.duration_minutes = svc.duration_minutes
    }
  }
)

async function loadAvailability() {
  if (!form.value.unit_id || !form.value.professional_id || !form.value.date) {
    slots.value = []
    return
  }
  loadingSlots.value = true
  try {
    const res = await appointmentService.availability({
      unit_id: form.value.unit_id,
      professional_id: form.value.professional_id,
      date: form.value.date,
      service_id: form.value.service_id || undefined,
      room_id: form.value.room_id || undefined,
    })
    slots.value = res.data?.slots || []
    const firstAvailable = slots.value.find((s) => s.available)
    if (firstAvailable) {
      form.value.time = firstAvailable.label
    }
  } catch {
    slots.value = []
  } finally {
    loadingSlots.value = false
  }
}

watch(
  () => [form.value.unit_id, form.value.professional_id, form.value.date, form.value.service_id, form.value.room_id],
  () => {
    if (props.modelValue) loadAvailability()
  }
)

async function submit() {
  saving.value = true
  errorMessage.value = ''
  try {
    await appointmentService.create({
      unit_id: form.value.unit_id,
      patient_id: form.value.patient_id,
      professional_id: form.value.professional_id,
      service_id: form.value.service_id,
      room_id: form.value.room_id || null,
      starts_at: `${form.value.date} ${form.value.time}:00`,
      duration_minutes: Number(form.value.duration_minutes),
      notes: form.value.notes || null,
    })
    emit('saved')
    emit('update:modelValue', false)
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Não foi possível criar o agendamento.'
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
      <v-card-title class="pa-5 pb-3 font-weight-bold">Novo Agendamento</v-card-title>
      <v-divider />
      <v-form @submit.prevent="submit">
        <v-card-text class="pa-5">
          <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
            {{ errorMessage }}
          </v-alert>

          <v-row>
            <v-col cols="12" md="6">
              <v-select
                v-model="form.unit_id"
                :items="units"
                item-title="name"
                item-value="id"
                label="Unidade *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="12" md="6">
              <v-autocomplete
                v-model="form.patient_id"
                :items="patients"
                item-title="name"
                item-value="id"
                label="Paciente *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="12" md="6">
              <v-autocomplete
                v-model="form.professional_id"
                :items="professionals"
                item-title="name"
                item-value="id"
                label="Profissional *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="12" md="6">
              <v-select
                v-model="form.service_id"
                :items="services"
                item-title="name"
                item-value="id"
                label="Serviço / Procedimento *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="12" md="4">
              <v-select
                v-model="form.room_id"
                :items="filteredRooms"
                item-title="name"
                item-value="id"
                label="Sala (opcional)"
                variant="outlined"
                density="comfortable"
                clearable
              />
            </v-col>
            <v-col cols="6" md="4">
              <v-text-field
                v-model="form.date"
                type="date"
                label="Data *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="6" md="2">
              <v-text-field
                v-model="form.time"
                type="time"
                label="Horário *"
                variant="outlined"
                density="comfortable"
                required
              />
            </v-col>
            <v-col cols="12" md="2">
              <v-text-field
                v-model.number="form.duration_minutes"
                type="number"
                min="5"
                label="Min"
                variant="outlined"
                density="comfortable"
              />
            </v-col>

            <v-col v-if="loadingSlots || slots.length > 0" cols="12">
              <div class="text-caption font-weight-bold mb-2">Disponibilidade do profissional</div>
              <v-progress-linear v-if="loadingSlots" indeterminate class="mb-2" />
              <div class="d-flex flex-wrap ga-1">
                <v-chip
                  v-for="slot in slots"
                  :key="slot.label"
                  size="small"
                  :color="form.time === slot.label ? 'primary' : slot.available ? 'success' : 'error'"
                  :variant="form.time === slot.label ? 'flat' : 'tonal'"
                  :disabled="!slot.available"
                  @click="slot.available && (form.time = slot.label)"
                >
                  {{ slot.label }}
                </v-chip>
              </div>
            </v-col>

            <v-col cols="12">
              <v-textarea
                v-model="form.notes"
                label="Observações"
                variant="outlined"
                density="comfortable"
                rows="2"
              />
            </v-col>
          </v-row>
        </v-card-text>
        <v-divider />
        <v-card-actions class="pa-4 justify-end">
          <v-btn variant="text" @click="emit('update:modelValue', false)">Cancelar</v-btn>
          <v-btn color="primary" type="submit" :loading="saving">Agendar</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
