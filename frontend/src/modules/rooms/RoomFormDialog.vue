<script setup>
import { computed, ref, watch } from 'vue'
import roomService from '@/services/roomService'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  room: { type: Object, default: null },
  units: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const saving = ref(false)
const errorMessage = ref('')
const resourcesInput = ref('')
const form = ref({
  unit_id: null,
  name: '',
  code: '',
  type: 'consultorio',
  capacity: 1,
  notes: '',
  status: 'active',
})

const roomTypes = [
  { title: 'Consultório', value: 'consultorio' },
  { title: 'Exame', value: 'exame' },
  { title: 'Procedimento', value: 'procedimento' },
  { title: 'Triagem', value: 'triagem' },
  { title: 'Cirurgia', value: 'cirurgia' },
  { title: 'Telemedicina', value: 'telemedicina' },
  { title: 'Outro', value: 'outro' },
]

const isEdit = computed(() => Boolean(props.room?.id))

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    errorMessage.value = ''
    if (props.room) {
      form.value = {
        unit_id: props.room.unit_id,
        name: props.room.name || '',
        code: props.room.code || '',
        type: props.room.type || 'consultorio',
        capacity: props.room.capacity ?? 1,
        notes: props.room.notes || '',
        status: props.room.status || 'active',
      }
      resourcesInput.value = (props.room.resources || []).join(', ')
    } else {
      form.value = {
        unit_id: props.units[0]?.id || null,
        name: '',
        code: '',
        type: 'consultorio',
        capacity: 1,
        notes: '',
        status: 'active',
      }
      resourcesInput.value = ''
    }
  }
)

async function submit() {
  saving.value = true
  errorMessage.value = ''
  try {
    const resources = resourcesInput.value
      .split(',')
      .map((item) => item.trim())
      .filter(Boolean)

    const payload = {
      ...form.value,
      capacity: Number(form.value.capacity),
      resources,
    }

    if (isEdit.value) {
      await roomService.update(props.room.id, payload)
    } else {
      await roomService.create(payload)
    }
    emit('saved')
    emit('update:modelValue', false)
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao salvar sala.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="580"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card rounded="lg">
      <v-card-title class="pa-5 pb-3 font-weight-bold">
        {{ isEdit ? 'Editar sala' : 'Nova sala' }}
      </v-card-title>
      <v-divider />
      <v-form @submit.prevent="submit">
        <v-card-text class="pa-5">
          <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
            {{ errorMessage }}
          </v-alert>

          <v-row>
            <v-col cols="12">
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
            <v-col cols="12" md="8">
              <v-text-field
                v-model="form.name"
                label="Nome da sala *"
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
            <v-col cols="12" md="5">
              <v-select
                v-model="form.type"
                :items="roomTypes"
                label="Tipo *"
                variant="outlined"
                density="comfortable"
              />
            </v-col>
            <v-col cols="6" md="3">
              <v-text-field
                v-model.number="form.capacity"
                type="number"
                min="1"
                label="Capacidade *"
                variant="outlined"
                density="comfortable"
              />
            </v-col>
            <v-col cols="6" md="4">
              <v-select
                v-model="form.status"
                :items="[
                  { title: 'Ativa', value: 'active' },
                  { title: 'Manutenção', value: 'maintenance' },
                  { title: 'Inativa', value: 'inactive' },
                ]"
                label="Situação"
                variant="outlined"
                density="comfortable"
              />
            </v-col>
            <v-col cols="12">
              <v-text-field
                v-model="resourcesInput"
                label="Recursos disponíveis (separados por vírgula)"
                placeholder="Ex: Maca elétrica, Otoscópio, Ultrassom"
                variant="outlined"
                density="comfortable"
              />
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
          <v-btn color="primary" type="submit" :loading="saving">Salvar</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
