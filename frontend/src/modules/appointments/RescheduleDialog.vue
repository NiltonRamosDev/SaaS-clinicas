<script setup>
import { ref, watch } from 'vue'
import appointmentService from '@/services/appointmentService'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  appointment: { type: Object, default: null },
  rooms: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const saving = ref(false)
const errorMessage = ref('')
const date = ref('')
const time = ref('08:00')
const roomId = ref(null)
const notes = ref('')

watch(
  () => props.modelValue,
  (open) => {
    if (!open || !props.appointment) return
    errorMessage.value = ''
    const dt = String(props.appointment.starts_at || '')
    date.value = dt.slice(0, 10) || new Date().toISOString().slice(0, 10)
    time.value = dt.slice(11, 16) || '08:00'
    roomId.value = props.appointment.room_id || null
    notes.value = props.appointment.notes || ''
  }
)

async function submit() {
  if (!props.appointment) return
  saving.value = true
  errorMessage.value = ''
  try {
    await appointmentService.reschedule(props.appointment.id, {
      starts_at: `${date.value} ${time.value}:00`,
      room_id: roomId.value || null,
      notes: notes.value || null,
    })
    emit('saved')
    emit('update:modelValue', false)
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao remarcar agendamento.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="480"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card rounded="lg">
      <v-card-title class="pa-5 pb-3 font-weight-bold">Remarcar Agendamento</v-card-title>
      <v-divider />
      <v-form @submit.prevent="submit">
        <v-card-text class="pa-5">
          <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
            {{ errorMessage }}
          </v-alert>
          <div class="text-body-2 mb-4">
            Paciente: <strong>{{ appointment?.patient?.name }}</strong>
          </div>
          <v-row>
            <v-col cols="7">
              <v-text-field v-model="date" type="date" label="Nova data *" variant="outlined" density="comfortable" required />
            </v-col>
            <v-col cols="5">
              <v-text-field v-model="time" type="time" label="Novo horário *" variant="outlined" density="comfortable" required />
            </v-col>
            <v-col cols="12">
              <v-select
                v-model="roomId"
                :items="rooms"
                item-title="name"
                item-value="id"
                label="Sala"
                variant="outlined"
                density="comfortable"
                clearable
              />
            </v-col>
            <v-col cols="12">
              <v-textarea v-model="notes" label="Observações" variant="outlined" density="comfortable" rows="2" />
            </v-col>
          </v-row>
        </v-card-text>
        <v-divider />
        <v-card-actions class="pa-4 justify-end">
          <v-btn variant="text" @click="emit('update:modelValue', false)">Fechar</v-btn>
          <v-btn color="primary" type="submit" :loading="saving">Confirmar remarcação</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
