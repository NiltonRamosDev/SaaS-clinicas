<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import appointmentService from '@/services/appointmentService'
import medicalRecordService from '@/services/medicalRecordService'
import patientService from '@/services/patientService'
import professionalService from '@/services/professionalService'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const patients = ref([])
const professionals = ref([])
const selectedPatientId = ref(route.params.patientId ? Number(route.params.patientId) : null)
const appointmentId = ref(route.query.appointmentId ? Number(route.query.appointmentId) : null)

const patient = ref(null)
const appointmentContext = ref(null)
const history = ref([])
const activeRecord = ref(null)
const audits = ref([])

const loading = ref(false)
const saving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const activeTab = ref('clinical')

const newPrescription = ref({ medication: '', dosage: '', instructions: '' })
const newExam = ref({ name: '', notes: '' })
const uploadFile = ref(null)
const uploadCategory = ref('exame')
const uploadNotes = ref('')

const form = ref(createEmptyForm())

function createEmptyForm() {
  return {
    professional_id: null,
    chief_complaint: '',
    anamnesis: '',
    vital_signs: {
      blood_pressure: '',
      heart_rate: '',
      temperature: '',
      weight: '',
      height: '',
      spo2: '',
    },
    clinical_evolution: '',
    diagnosis: '',
    icd_code: '',
    prescriptions: [],
    exam_requests: [],
    conduct_notes: '',
  }
}

const isFinalized = computed(() => activeRecord.value?.status === 'finalized')
const canEdit = computed(() => {
  if (!activeRecord.value) return auth.can('medical_records.create')
  return !isFinalized.value && auth.can('medical_records.update')
})

function populateForm(record) {
  if (!record) {
    form.value = createEmptyForm()
    if (appointmentContext.value?.professional_id) {
      form.value.professional_id = appointmentContext.value.professional_id
    }
    return
  }
  form.value = {
    professional_id: record.professional_id,
    chief_complaint: record.chief_complaint || '',
    anamnesis: record.anamnesis || '',
    vital_signs: {
      blood_pressure: record.vital_signs?.blood_pressure || '',
      heart_rate: record.vital_signs?.heart_rate || '',
      temperature: record.vital_signs?.temperature || '',
      weight: record.vital_signs?.weight || '',
      height: record.vital_signs?.height || '',
      spo2: record.vital_signs?.spo2 || '',
    },
    clinical_evolution: record.clinical_evolution || '',
    diagnosis: record.diagnosis || '',
    icd_code: record.icd_code || '',
    prescriptions: Array.isArray(record.prescriptions) ? [...record.prescriptions] : [],
    exam_requests: Array.isArray(record.exam_requests) ? [...record.exam_requests] : [],
    conduct_notes: record.conduct_notes || '',
  }
}

async function loadInitialLists() {
  const [patRes, profRes] = await Promise.all([
    patientService.list({ per_page: 100 }).catch(() => ({ data: [] })),
    professionalService.list({ status: 'active', per_page: 100 }).catch(() => ({ data: [] })),
  ])
  patients.value = patRes.data || []
  professionals.value = profRes.data || []
}

async function loadPatientContext() {
  if (!selectedPatientId.value) return
  loading.value = true
  errorMessage.value = ''
  try {
    if (appointmentId.value) {
      const apptRes = await appointmentService.get(appointmentId.value).catch(() => null)
      appointmentContext.value = apptRes?.data || null
    } else {
      appointmentContext.value = null
    }

    const res = await medicalRecordService.patientHistory(selectedPatientId.value)
    patient.value = res.patient
    history.value = res.data || []

    if (appointmentId.value) {
      const linked = history.value.find((r) => Number(r.appointment_id) === appointmentId.value)
      if (linked) {
        await selectRecord(linked.id)
      } else {
        activeRecord.value = null
        populateForm(null)
      }
    } else if (history.value.length > 0) {
      await selectRecord(history.value[0].id)
    } else {
      activeRecord.value = null
      populateForm(null)
    }
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao carregar histórico do paciente.'
  } finally {
    loading.value = false
  }
}

async function selectRecord(recordId) {
  errorMessage.value = ''
  try {
    const res = await medicalRecordService.get(recordId)
    activeRecord.value = res.data
    populateForm(res.data)
    if (auth.can('medical_records.audit')) {
      const auditRes = await medicalRecordService.audits(recordId)
      audits.value = auditRes.data || []
    }
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao carregar registro.'
  }
}

function startNewRecord() {
  activeRecord.value = null
  audits.value = []
  populateForm(null)
  successMessage.value = ''
}

function addPrescription() {
  if (!newPrescription.value.medication) return
  form.value.prescriptions.push({ ...newPrescription.value })
  newPrescription.value = { medication: '', dosage: '', instructions: '' }
}

function removePrescription(idx) {
  form.value.prescriptions.splice(idx, 1)
}

function addExam() {
  if (!newExam.value.name) return
  form.value.exam_requests.push({ ...newExam.value })
  newExam.value = { name: '', notes: '' }
}

function removeExam(idx) {
  form.value.exam_requests.splice(idx, 1)
}

async function saveDraft() {
  saving.value = true
  errorMessage.value = ''
  successMessage.value = ''
  try {
    if (!activeRecord.value) {
      const res = await medicalRecordService.create({
        appointment_id: appointmentId.value || undefined,
        unit_id: appointmentContext.value?.unit_id || auth.selectedUnitId || undefined,
        patient_id: selectedPatientId.value,
        professional_id: form.value.professional_id,
        ...form.value,
      })
      activeRecord.value = res.data
      successMessage.value = 'Atendimento iniciado e salvo em rascunho.'
    } else {
      const res = await medicalRecordService.update(activeRecord.value.id, form.value)
      activeRecord.value = res.data
      successMessage.value = 'Evolução salva em rascunho.'
    }
    await refreshHistoryOnly()
    if (auth.can('medical_records.audit') && activeRecord.value?.id) {
      const auditRes = await medicalRecordService.audits(activeRecord.value.id)
      audits.value = auditRes.data || []
    }
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao salvar prontuário.'
  } finally {
    saving.value = false
  }
}

async function finalizeRecord() {
  if (!activeRecord.value) {
    await saveDraft()
    if (!activeRecord.value) return
  }
  if (!window.confirm('Ao finalizar, o prontuário se tornará imutável conforme normas médico-legais. Deseja continuar?')) {
    return
  }
  saving.value = true
  errorMessage.value = ''
  successMessage.value = ''
  try {
    await medicalRecordService.update(activeRecord.value.id, form.value)
    const res = await medicalRecordService.finalize(activeRecord.value.id)
    activeRecord.value = res.data
    populateForm(res.data)
    successMessage.value = 'Prontuário finalizado e assinado com sucesso.'
    await refreshHistoryOnly()
    if (auth.can('medical_records.audit')) {
      const auditRes = await medicalRecordService.audits(activeRecord.value.id)
      audits.value = auditRes.data || []
    }
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao finalizar prontuário.'
  } finally {
    saving.value = false
  }
}

async function refreshHistoryOnly() {
  if (!selectedPatientId.value) return
  const res = await medicalRecordService.patientHistory(selectedPatientId.value)
  history.value = res.data || []
}

async function handleUpload() {
  if (!activeRecord.value?.id || !uploadFile.value) return
  const file = Array.isArray(uploadFile.value) ? uploadFile.value[0] : uploadFile.value
  if (!file) return
  saving.value = true
  errorMessage.value = ''
  try {
    await medicalRecordService.uploadAttachment(
      activeRecord.value.id,
      file,
      uploadCategory.value,
      uploadNotes.value
    )
    uploadFile.value = null
    uploadNotes.value = ''
    await selectRecord(activeRecord.value.id)
    successMessage.value = 'Anexo enviado com sucesso.'
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao enviar anexo.'
  } finally {
    saving.value = false
  }
}

async function handleDownload(att) {
  try {
    await medicalRecordService.downloadAttachment(activeRecord.value.id, att.id, att.original_name)
  } catch {
    errorMessage.value = 'Não foi possível baixar o anexo.'
  }
}

async function handleDeleteAttachment(att) {
  if (!window.confirm(`Remover o anexo "${att.original_name}"?`)) return
  try {
    await medicalRecordService.deleteAttachment(activeRecord.value.id, att.id)
    await selectRecord(activeRecord.value.id)
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao remover anexo.'
  }
}

function formatDateTime(iso) {
  if (!iso) return ''
  return new Date(iso).toLocaleString('pt-BR')
}

watch(selectedPatientId, (newId) => {
  if (newId && Number(route.params.patientId) !== Number(newId)) {
    router.replace({ name: 'patient-medical-record', params: { patientId: newId } })
  }
  loadPatientContext()
})

onMounted(async () => {
  await loadInitialLists()
  if (selectedPatientId.value) {
    await loadPatientContext()
  }
})
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center justify-space-between mb-6 ga-3">
      <div>
        <h1 class="text-h4 font-weight-bold">Atendimento e Prontuário</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Histórico clínico, anamnese, evolução, prescrições, exames, anexos e auditoria LGPD.
        </p>
      </div>

      <div class="d-flex align-center ga-3" style="min-width: 300px">
        <v-autocomplete
          v-model="selectedPatientId"
          :items="patients"
          item-title="name"
          item-value="id"
          label="Selecionar paciente"
          variant="outlined"
          density="compact"
          hide-details
        />
        <v-btn
          v-if="selectedPatientId && auth.can('medical_records.create')"
          color="primary"
          prepend-icon="mdi-plus"
          @click="startNewRecord"
        >
          Novo atendimento
        </v-btn>
      </div>
    </div>

    <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">{{ errorMessage }}</v-alert>
    <v-alert v-if="successMessage" type="success" variant="tonal" class="mb-4">{{ successMessage }}</v-alert>

    <v-card v-if="!selectedPatientId" rounded="lg" elevation="1">
      <v-card-text class="text-center py-10 text-medium-emphasis">
        Selecione um paciente acima ou acesse pela Agenda / Pacientes para visualizar ou registrar o prontuário.
      </v-card-text>
    </v-card>

    <v-row v-else>
      <v-col cols="12" md="4">
        <v-card rounded="lg" elevation="1" class="mb-4">
          <v-card-title class="text-subtitle-1 font-weight-bold">Paciente</v-card-title>
          <v-divider />
          <v-card-text>
            <div class="font-weight-bold text-body-1">{{ patient?.name }}</div>
            <div v-if="patient?.social_name" class="text-caption">Nome social: {{ patient.social_name }}</div>
            <div class="text-caption text-medium-emphasis mt-1">
              CPF: {{ patient?.cpf || '—' }} | Tel: {{ patient?.phone || '—' }}
            </div>
          </v-card-text>
        </v-card>

        <v-card rounded="lg" elevation="1">
          <v-card-title class="text-subtitle-1 font-weight-bold">
            Histórico de Atendimentos ({{ history.length }})
          </v-card-title>
          <v-divider />
          <v-list density="compact">
            <v-list-item
              v-for="item in history"
              :key="item.id"
              :active="activeRecord?.id === item.id"
              color="primary"
              @click="selectRecord(item.id)"
            >
              <template #title>
                {{ formatDateTime(item.recorded_at) }}
              </template>
              <template #subtitle>
                {{ item.professional?.name }} • {{ item.unit?.name }}
              </template>
              <template #append>
                <v-chip
                  :color="item.status === 'finalized' ? 'success' : 'warning'"
                  size="x-small"
                  variant="tonal"
                >
                  {{ item.status === 'finalized' ? 'Finalizado' : 'Rascunho' }}
                </v-chip>
              </template>
            </v-list-item>
            <v-list-item v-if="history.length === 0">
              <v-list-item-title class="text-medium-emphasis">Sem atendimentos anteriores</v-list-item-title>
            </v-list-item>
          </v-list>
        </v-card>
      </v-col>

      <v-col cols="12" md="8">
        <v-card rounded="lg" elevation="1">
          <v-card-title class="d-flex align-center justify-space-between pa-4">
            <div>
              <span class="font-weight-bold">
                {{ activeRecord ? `Prontuário #${activeRecord.id}` : 'Novo Atendimento Clínico' }}
              </span>
              <v-chip
                v-if="activeRecord"
                :color="isFinalized ? 'success' : 'warning'"
                size="small"
                variant="tonal"
                class="ml-2"
              >
                {{ isFinalized ? 'Finalizado (Imutável)' : 'Rascunho' }}
              </v-chip>
            </div>

            <div class="d-flex ga-2">
              <v-btn
                v-if="canEdit"
                color="primary"
                variant="tonal"
                :loading="saving"
                @click="saveDraft"
              >
                Salvar rascunho
              </v-btn>
              <v-btn
                v-if="!isFinalized && auth.can('medical_records.finalize')"
                color="success"
                :loading="saving"
                @click="finalizeRecord"
              >
                Finalizar prontuário
              </v-btn>
            </div>
          </v-card-title>
          <v-divider />

          <v-tabs v-model="activeTab" color="primary">
            <v-tab value="clinical">Atendimento</v-tab>
            <v-tab value="prescriptions">Prescrições & Exames</v-tab>
            <v-tab value="attachments" :disabled="!activeRecord">Anexos ({{ activeRecord?.attachments?.length || 0 }})</v-tab>
            <v-tab v-if="auth.can('medical_records.audit')" value="audits" :disabled="!activeRecord">
              Auditoria ({{ audits.length }})
            </v-tab>
          </v-tabs>

          <v-card-text class="pa-5">
            <v-window v-model="activeTab">
              <v-window-item value="clinical">
                <v-row>
                  <v-col v-if="!activeRecord" cols="12">
                    <v-select
                      v-model="form.professional_id"
                      :items="professionals"
                      item-title="name"
                      item-value="id"
                      label="Profissional responsável *"
                      variant="outlined"
                      density="comfortable"
                      :disabled="Boolean(appointmentContext)"
                    />
                  </v-col>
                  <v-col cols="12">
                    <v-text-field
                      v-model="form.chief_complaint"
                      label="Queixa principal"
                      variant="outlined"
                      density="comfortable"
                      :readonly="!canEdit"
                    />
                  </v-col>
                  <v-col cols="12">
                    <v-textarea
                      v-model="form.anamnesis"
                      label="Anamnese"
                      variant="outlined"
                      rows="3"
                      :readonly="!canEdit"
                    />
                  </v-col>
                  <v-col cols="4" md="2">
                    <v-text-field v-model="form.vital_signs.blood_pressure" label="PA" placeholder="120/80" variant="outlined" density="compact" :readonly="!canEdit" />
                  </v-col>
                  <v-col cols="4" md="2">
                    <v-text-field v-model="form.vital_signs.heart_rate" label="FC (bpm)" variant="outlined" density="compact" :readonly="!canEdit" />
                  </v-col>
                  <v-col cols="4" md="2">
                    <v-text-field v-model="form.vital_signs.temperature" label="Temp (°C)" variant="outlined" density="compact" :readonly="!canEdit" />
                  </v-col>
                  <v-col cols="4" md="2">
                    <v-text-field v-model="form.vital_signs.weight" label="Peso (kg)" variant="outlined" density="compact" :readonly="!canEdit" />
                  </v-col>
                  <v-col cols="4" md="2">
                    <v-text-field v-model="form.vital_signs.height" label="Alt (cm)" variant="outlined" density="compact" :readonly="!canEdit" />
                  </v-col>
                  <v-col cols="4" md="2">
                    <v-text-field v-model="form.vital_signs.spo2" label="SpO2 (%)" variant="outlined" density="compact" :readonly="!canEdit" />
                  </v-col>
                  <v-col cols="12">
                    <v-textarea
                      v-model="form.clinical_evolution"
                      label="Evolução clínica"
                      variant="outlined"
                      rows="4"
                      :readonly="!canEdit"
                    />
                  </v-col>
                  <v-col cols="12" md="9">
                    <v-textarea
                      v-model="form.diagnosis"
                      label="Diagnóstico"
                      variant="outlined"
                      rows="2"
                      :readonly="!canEdit"
                    />
                  </v-col>
                  <v-col cols="12" md="3">
                    <v-text-field
                      v-model="form.icd_code"
                      label="CID-10"
                      variant="outlined"
                      density="comfortable"
                      :readonly="!canEdit"
                    />
                  </v-col>
                  <v-col cols="12">
                    <v-textarea
                      v-model="form.conduct_notes"
                      label="Conduta e orientações"
                      variant="outlined"
                      rows="2"
                      :readonly="!canEdit"
                    />
                  </v-col>
                </v-row>
              </v-window-item>

              <v-window-item value="prescriptions">
                <div class="text-subtitle-1 font-weight-bold mb-2">Prescrições</div>
                <v-row v-if="canEdit" class="mb-2" align="center">
                  <v-col cols="12" md="4">
                    <v-text-field v-model="newPrescription.medication" label="Medicamento" variant="outlined" density="compact" hide-details />
                  </v-col>
                  <v-col cols="12" md="3">
                    <v-text-field v-model="newPrescription.dosage" label="Posologia" variant="outlined" density="compact" hide-details />
                  </v-col>
                  <v-col cols="12" md="4">
                    <v-text-field v-model="newPrescription.instructions" label="Instruções" variant="outlined" density="compact" hide-details />
                  </v-col>
                  <v-col cols="12" md="1">
                    <v-btn icon="mdi-plus" size="small" color="primary" @click="addPrescription" />
                  </v-col>
                </v-row>
                <v-list density="compact" class="mb-6">
                  <v-list-item v-for="(item, idx) in form.prescriptions" :key="idx">
                    <template #title>{{ item.medication }} — {{ item.dosage }}</template>
                    <template #subtitle>{{ item.instructions }}</template>
                    <template v-if="canEdit" #append>
                      <v-btn icon="mdi-delete-outline" size="small" variant="text" color="error" @click="removePrescription(idx)" />
                    </template>
                  </v-list-item>
                  <v-list-item v-if="form.prescriptions.length === 0">
                    <v-list-item-title class="text-medium-emphasis">Nenhuma prescrição registrada.</v-list-item-title>
                  </v-list-item>
                </v-list>

                <div class="text-subtitle-1 font-weight-bold mb-2">Solicitações de Exames</div>
                <v-row v-if="canEdit" class="mb-2" align="center">
                  <v-col cols="12" md="5">
                    <v-text-field v-model="newExam.name" label="Exame solicitado" variant="outlined" density="compact" hide-details />
                  </v-col>
                  <v-col cols="12" md="6">
                    <v-text-field v-model="newExam.notes" label="Indicação clínica" variant="outlined" density="compact" hide-details />
                  </v-col>
                  <v-col cols="12" md="1">
                    <v-btn icon="mdi-plus" size="small" color="primary" @click="addExam" />
                  </v-col>
                </v-row>
                <v-list density="compact">
                  <v-list-item v-for="(exam, idx) in form.exam_requests" :key="idx">
                    <template #title>{{ exam.name }}</template>
                    <template #subtitle>{{ exam.notes }}</template>
                    <template v-if="canEdit" #append>
                      <v-btn icon="mdi-delete-outline" size="small" variant="text" color="error" @click="removeExam(idx)" />
                    </template>
                  </v-list-item>
                  <v-list-item v-if="form.exam_requests.length === 0">
                    <v-list-item-title class="text-medium-emphasis">Nenhum exame solicitado.</v-list-item-title>
                  </v-list-item>
                </v-list>
              </v-window-item>

              <v-window-item value="attachments">
                <v-row v-if="!isFinalized && auth.can('medical_records.attachments')" align="center" class="mb-4">
                  <v-col cols="12" md="5">
                    <v-file-input
                      v-model="uploadFile"
                      label="Selecionar arquivo (PDF, imagem, DOC)"
                      variant="outlined"
                      density="compact"
                      hide-details
                    />
                  </v-col>
                  <v-col cols="12" md="3">
                    <v-select
                      v-model="uploadCategory"
                      :items="['exame', 'receita', 'laudo', 'imagem', 'termo', 'outro']"
                      label="Categoria"
                      variant="outlined"
                      density="compact"
                      hide-details
                    />
                  </v-col>
                  <v-col cols="12" md="2">
                    <v-text-field v-model="uploadNotes" label="Obs." variant="outlined" density="compact" hide-details />
                  </v-col>
                  <v-col cols="12" md="2">
                    <v-btn color="primary" block :loading="saving" @click="handleUpload">Enviar</v-btn>
                  </v-col>
                </v-row>

                <v-table>
                  <thead>
                    <tr>
                      <th>Arquivo</th>
                      <th>Categoria</th>
                      <th>Tamanho</th>
                      <th class="text-right">Ações</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="att in activeRecord?.attachments || []" :key="att.id">
                      <td>{{ att.original_name }}</td>
                      <td class="text-capitalize">{{ att.category }}</td>
                      <td>{{ Math.round((att.size_bytes || 0) / 1024) }} KB</td>
                      <td class="text-right">
                        <v-btn
                          v-if="auth.can('medical_records.attachments')"
                          icon="mdi-download"
                          size="small"
                          variant="text"
                          @click="handleDownload(att)"
                        />
                        <v-btn
                          v-if="!isFinalized && auth.can('medical_records.attachments')"
                          icon="mdi-delete-outline"
                          size="small"
                          color="error"
                          variant="text"
                          @click="handleDeleteAttachment(att)"
                        />
                      </td>
                    </tr>
                    <tr v-if="!(activeRecord?.attachments || []).length">
                      <td colspan="4" class="text-center py-4 text-medium-emphasis">Nenhum anexo enviado.</td>
                    </tr>
                  </tbody>
                </v-table>
              </v-window-item>

              <v-window-item value="audits">
                <v-table density="compact">
                  <thead>
                    <tr>
                      <th>Data/Hora</th>
                      <th>Usuário</th>
                      <th>Evento</th>
                      <th>IP</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="log in audits" :key="log.id">
                      <td>{{ formatDateTime(log.created_at) }}</td>
                      <td>{{ log.user?.name || 'Sistema' }}</td>
                      <td>{{ log.action }}</td>
                      <td>{{ log.ip_address || '—' }}</td>
                    </tr>
                  </tbody>
                </v-table>
              </v-window-item>
            </v-window>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>
