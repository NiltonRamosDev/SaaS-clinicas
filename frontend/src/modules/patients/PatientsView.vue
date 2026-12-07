<script setup>
import { onMounted, ref } from 'vue'
import patientService from '@/services/patientService'
import { useAuthStore } from '@/stores/auth'
import { formatCpf } from '@/utils/formatters'
import PatientFormDialog from './PatientFormDialog.vue'

const auth = useAuthStore()

const patients = ref([])
const loading = ref(false)
const errorMessage = ref('')
const search = ref('')
const statusFilter = ref(null)
const page = ref(1)
const perPage = ref(10)
const total = ref(0)
const showPatientDialog = ref(false)

const selectedPatientId = ref(null)
const dialogReadonly = ref(false)

const statusOptions = [
  { title: 'Todos', value: null },
  { title: 'Ativos', value: 'active' },
  { title: 'Inativos', value: 'inactive' },
]

function openNewPatient() {
  selectedPatientId.value = null
  dialogReadonly.value = false
  showPatientDialog.value = true
}

function openPatient(patient, readonly = false) {
  selectedPatientId.value = patient.id
  dialogReadonly.value = readonly
  showPatientDialog.value = true
}

async function loadPatients() {
  loading.value = true
  errorMessage.value = ''

  try {
    const result = await patientService.list({
      q: search.value || undefined,
      status: statusFilter.value || undefined,
      page: page.value,
      per_page: perPage.value,
    })

    patients.value = result.data
    total.value = result.total
    page.value = result.current_page
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message ||
      'Não foi possível carregar os pacientes.'
  } finally {
    loading.value = false
  }
}

function searchPatients() {
  page.value = 1
  loadPatients()
}

function changePage(newPage) {
  page.value = newPage
  loadPatients()
}

onMounted(() => {
  loadPatients()
})
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center justify-space-between mb-6">
      <div>
        <h1 class="text-h4 font-weight-bold">Pacientes</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Gerencie os pacientes cadastrados na clínica.
        </p>
      </div>

      <v-btn
        v-if="auth.can('patients.create')"
        color="primary"
        prepend-icon="mdi-account-plus-outline"
        @click="openNewPatient"
      >
        Novo paciente
      </v-btn>
    </div>

    <v-alert
      v-if="auth.units.length === 0"
      type="warning"
      variant="tonal"
      class="mb-4"
    >
      Seu usuário não possui nenhuma unidade ativa vinculada. Associe uma unidade para operar o cadastro de pacientes.
    </v-alert>

    <v-card rounded="lg" elevation="1">
      <v-card-text>
        <v-row align="center">
          <v-col cols="12" md="4">
            <v-text-field
              v-model="search"
              label="Pesquisar paciente"
              placeholder="Nome, nome social ou CPF"
              prepend-inner-icon="mdi-magnify"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              @keyup.enter="searchPatients"
              @click:clear="searchPatients"
            />
          </v-col>

          <v-col cols="12" md="3">
            <v-select
              v-model="statusFilter"
              :items="statusOptions"
              label="Situação"
              variant="outlined"
              density="comfortable"
              hide-details
              @update:model-value="searchPatients"
            />
          </v-col>

          <v-col cols="12" md="2">
            <v-btn
              color="primary"
              variant="tonal"
              prepend-icon="mdi-magnify"
              block
              @click="searchPatients"
            >
              Pesquisar
            </v-btn>
          </v-col>
        </v-row>

        <v-alert
          v-if="errorMessage"
          type="error"
          variant="tonal"
          class="mt-4"
        >
          {{ errorMessage }}
        </v-alert>

        <v-table class="mt-4">
          <thead>
            <tr>
              <th>Nome</th>
              <th>CPF</th>
              <th>Telefone</th>
              <th>E-mail</th>
              <th>Situação</th>
              <th class="text-center">Ações</th>
            </tr>
          </thead>

          <tbody>
            <tr v-if="!loading && patients.length === 0">
              <td colspan="6" class="text-center py-8">
                Nenhum paciente encontrado.
              </td>
            </tr>

            <tr v-for="patient in patients" :key="patient.id">
              <td>{{ patient.name }}</td>
              <td>{{ formatCpf(patient.cpf) || '-' }}</td>
              <td>{{ patient.phone || '-' }}</td>
              <td>{{ patient.email || '-' }}</td>
              <td>
                <v-chip
                  :color="patient.status === 'active' ? 'success' : 'default'"
                  size="small"
                  variant="tonal"
                >
                  {{ patient.status === 'active' ? 'Ativo' : 'Inativo' }}
                </v-chip>
              </td>
              <td class="text-center">
                <v-tooltip text="Visualizar paciente">
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-eye-outline"
                      size="small"
                      variant="text"
                      color="primary"
                      @click="openPatient(patient, true)"
                    />
                  </template>
                </v-tooltip>

                <v-tooltip
                  v-if="auth.can('medical_records.view')"
                  text="Prontuário eletrônico"
                >
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-clipboard-pulse-outline"
                      size="small"
                      variant="text"
                      color="secondary"
                      :to="{ name: 'patient-medical-record', params: { patientId: patient.id } }"
                    />
                  </template>
                </v-tooltip>

                <v-tooltip
                  v-if="auth.can('patients.update')"
                  text="Editar paciente"
                >
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-pencil-outline"
                      size="small"
                      variant="text"
                      color="primary"
                      @click="openPatient(patient)"
                    />
                  </template>
                </v-tooltip>
              </td>
            </tr>
          </tbody>
        </v-table>

        <div class="d-flex flex-wrap align-center justify-space-between mt-4">
          <span class="text-body-2 text-medium-emphasis">
            Total: {{ total }} paciente(s)
          </span>

          <v-pagination
            v-if="total > perPage"
            :model-value="page"
            :length="Math.ceil(total / perPage)"
            :disabled="loading"
            density="comfortable"
            @update:model-value="changePage"
          />
        </div>

        <v-overlay
          :model-value="loading"
          contained
          class="align-center justify-center"
        >
          <v-progress-circular indeterminate color="primary" />
        </v-overlay>
      </v-card-text>
    </v-card>

    <PatientFormDialog
      v-model="showPatientDialog"
      :patient-id="selectedPatientId"
      :readonly="dialogReadonly"
      @saved="loadPatients"
    />
  </div>
</template>
