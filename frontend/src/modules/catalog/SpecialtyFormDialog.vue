<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import specialtyService from '@/services/specialtyService'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  specialty: { type: Object, default: null },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const saving = ref(false)
const errorMessage = ref('')
const form = ref({
  name: '',
  code: '',
  description: '',
  status: 'active',
})

const isEdit = computed(() => Boolean(props.specialty?.id))

function resetForm() {
  errorMessage.value = ''
  if (props.specialty) {
    form.value = {
      name: props.specialty.name || '',
      code: props.specialty.code || '',
      description: props.specialty.description || '',
      status: props.specialty.status || 'active',
    }
  } else {
    form.value = { name: '', code: '', description: '', status: 'active' }
  }
}

watch(
  () => props.modelValue,
  (open) => {
    if (open) resetForm()
  }
)

onMounted(() => {
  if (props.modelValue) resetForm()
})

async function submit() {
  saving.value = true
  errorMessage.value = ''
  try {
    if (isEdit.value) {
      await specialtyService.update(props.specialty.id, form.value)
    } else {
      await specialtyService.create(form.value)
    }
    emit('saved')
    emit('update:modelValue', false)
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao salvar especialidade.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="520"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card rounded="lg">
      <v-card-title class="pa-5 pb-3 font-weight-bold">
        {{ isEdit ? 'Editar especialidade' : 'Nova especialidade' }}
      </v-card-title>
      <v-divider />
      <v-form @submit.prevent="submit">
        <v-card-text class="pa-5">
          <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
            {{ errorMessage }}
          </v-alert>

          <v-text-field
            v-model="form.name"
            label="Nome da especialidade *"
            variant="outlined"
            density="comfortable"
            class="mb-3"
            required
          />
          <v-text-field
            v-model="form.code"
            label="Código (ex: CARDIO)"
            variant="outlined"
            density="comfortable"
            class="mb-3"
          />
          <v-textarea
            v-model="form.description"
            label="Descrição"
            variant="outlined"
            density="comfortable"
            rows="2"
            class="mb-3"
          />
          <v-select
            v-model="form.status"
            :items="[
              { title: 'Ativa', value: 'active' },
              { title: 'Inativa', value: 'inactive' },
            ]"
            label="Situação"
            variant="outlined"
            density="comfortable"
          />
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
