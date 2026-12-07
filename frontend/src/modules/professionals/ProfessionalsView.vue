<script setup>
import { onMounted, ref } from 'vue'
import professionalService from '@/services/professionalService'
import serviceCatalogService from '@/services/serviceCatalogService'
import specialtyService from '@/services/specialtyService'
import unitService from '@/services/unitService'
import userService from '@/services/userService'
import { useAuthStore } from '@/stores/auth'
import ProfessionalFormDialog from './ProfessionalFormDialog.vue'
import ProfessionalScheduleDialog from './ProfessionalScheduleDialog.vue'

const auth = useAuthStore()
const professionals = ref([])
const specialties = ref([])
const services = ref([])
const units = ref([])
const users = ref([])

const loading = ref(false)
const errorMessage = ref('')
const search = ref('')
const statusFilter = ref(null)

const showFormDialog = ref(false)
const showScheduleDialog = ref(false)
const selectedProfessional = ref(null)

async function loadData() {
  loading.value = true
  errorMessage.value = ''
  try {
    const [profRes, specRes, servRes, unitRes, userRes] = await Promise.all([
      professionalService.list({
        q: search.value || undefined,
        status: statusFilter.value || undefined,
        per_page: 50,
      }),
      specialtyService.list({ per_page: 100 }).catch(() => ({ data: [] })),
      serviceCatalogService.list({ per_page: 100 }).catch(() => ({ data: [] })),
      unitService.list({ per_page: 100 }).catch(() => ({ data: auth.units || [] })),
      auth.can('users.view') ? userService.list({ per_page: 100 }).catch(() => ({ data: [] })) : Promise.resolve({ data: [] }),
    ])

    professionals.value = profRes.data || []
    specialties.value = specRes.data || []
    services.value = servRes.data || []
    units.value = unitRes.data || auth.units || []
    users.value = userRes.data || []
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao carregar profissionais.'
  } finally {
    loading.value = false
  }
}

function openNew() {
  selectedProfessional.value = null
  showFormDialog.value = true
}

function openEdit(prof) {
  selectedProfessional.value = prof
  showFormDialog.value = true
}

function openSchedules(prof) {
  selectedProfessional.value = prof
  showScheduleDialog.value = true
}

onMounted(loadData)
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center justify-space-between mb-6 ga-3">
      <div>
        <h1 class="text-h4 font-weight-bold">Profissionais de Saúde</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Cadastro, registro em conselho, especialidades, unidades e grade de horários.
        </p>
      </div>

      <v-btn
        v-if="auth.can('professionals.create')"
        color="primary"
        prepend-icon="mdi-doctor"
        @click="openNew"
      >
        Novo profissional
      </v-btn>
    </div>

    <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
      {{ errorMessage }}
    </v-alert>

    <v-card rounded="lg" elevation="1">
      <v-card-text>
        <v-row align="center" class="mb-4">
          <v-col cols="12" md="5">
            <v-text-field
              v-model="search"
              label="Pesquisar profissional"
              placeholder="Nome, registro ou CPF"
              prepend-inner-icon="mdi-magnify"
              variant="outlined"
              density="comfortable"
              hide-details
              @keyup.enter="loadData"
            />
          </v-col>
          <v-col cols="12" md="3">
            <v-select
              v-model="statusFilter"
              :items="[
                { title: 'Ativos', value: 'active' },
                { title: 'Inativos', value: 'inactive' },
              ]"
              label="Situação"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              @update:model-value="loadData"
            />
          </v-col>
          <v-col cols="12" md="2">
            <v-btn color="primary" variant="tonal" block @click="loadData">Buscar</v-btn>
          </v-col>
        </v-row>

        <v-table>
          <thead>
            <tr>
              <th>Profissional</th>
              <th>Registro</th>
              <th>Especialidades</th>
              <th>Unidades</th>
              <th>Situação</th>
              <th class="text-right">Ações</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!loading && professionals.length === 0">
              <td colspan="6" class="text-center py-6 text-medium-emphasis">
                Nenhum profissional encontrado.
              </td>
            </tr>
            <tr v-for="prof in professionals" :key="prof.id">
              <td>
                <div class="font-weight-medium">{{ prof.name }}</div>
                <div v-if="prof.email" class="text-caption text-medium-emphasis">{{ prof.email }}</div>
              </td>
              <td>{{ prof.council_type }} {{ prof.council_number }}/{{ prof.council_state }}</td>
              <td>
                <v-chip
                  v-for="spec in prof.specialties || []"
                  :key="spec.id"
                  size="x-small"
                  color="primary"
                  variant="tonal"
                  class="mr-1"
                >
                  {{ spec.name }}
                </v-chip>
                <span v-if="!(prof.specialties || []).length" class="text-caption text-medium-emphasis">—</span>
              </td>
              <td>
                <v-chip
                  v-for="unit in prof.units || []"
                  :key="unit.id"
                  size="x-small"
                  variant="tonal"
                  class="mr-1"
                >
                  {{ unit.name }}
                </v-chip>
              </td>
              <td>
                <v-chip :color="prof.status === 'active' ? 'success' : 'default'" size="small" variant="tonal">
                  {{ prof.status === 'active' ? 'Ativo' : 'Inativo' }}
                </v-chip>
              </td>
              <td class="text-right">
                <v-btn
                  v-if="auth.can('professionals.update')"
                  icon="mdi-clock-outline"
                  size="small"
                  variant="text"
                  title="Grade de horários"
                  @click="openSchedules(prof)"
                />
                <v-btn
                  v-if="auth.can('professionals.update')"
                  icon="mdi-pencil-outline"
                  size="small"
                  variant="text"
                  title="Editar"
                  @click="openEdit(prof)"
                />
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <ProfessionalFormDialog
      v-model="showFormDialog"
      :professional="selectedProfessional"
      :specialties="specialties"
      :services="services"
      :units="units"
      :users="users"
      @saved="loadData"
    />

    <ProfessionalScheduleDialog
      v-model="showScheduleDialog"
      :professional="selectedProfessional"
      :units="units"
      @saved="loadData"
    />
  </div>
</template>
