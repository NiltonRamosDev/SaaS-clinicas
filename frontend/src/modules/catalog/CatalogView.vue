<script setup>
import { onMounted, ref } from 'vue'
import professionalService from '@/services/professionalService'
import serviceCatalogService from '@/services/serviceCatalogService'
import specialtyService from '@/services/specialtyService'
import unitService from '@/services/unitService'
import { useAuthStore } from '@/stores/auth'
import ServiceFormDialog from './ServiceFormDialog.vue'
import SpecialtyFormDialog from './SpecialtyFormDialog.vue'

const auth = useAuthStore()
const tab = ref('services')

const specialties = ref([])
const services = ref([])
const units = ref([])
const professionals = ref([])
const loading = ref(false)
const errorMessage = ref('')
const search = ref('')

const showSpecialtyDialog = ref(false)
const selectedSpecialty = ref(null)

const showServiceDialog = ref(false)
const selectedService = ref(null)

function formatMoney(value) {
  return Number(value || 0).toLocaleString('pt-BR', {
    style: 'currency',
    currency: 'BRL',
  })
}

async function loadAll() {
  loading.value = true
  errorMessage.value = ''
  try {
    const [specRes, servRes, unitRes, profRes] = await Promise.all([
      specialtyService.list({ q: search.value || undefined, per_page: 50 }),
      serviceCatalogService.list({ q: search.value || undefined, per_page: 50 }),
      unitService.list({ per_page: 100 }).catch(() => ({ data: [] })),
      professionalService.list({ per_page: 100 }).catch(() => ({ data: [] })),
    ])
    specialties.value = specRes.data || []
    services.value = servRes.data || []
    units.value = unitRes.data || auth.units || []
    professionals.value = profRes.data || []
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Não foi possível carregar o catálogo clínico.'
  } finally {
    loading.value = false
  }
}

function openNewSpecialty() {
  selectedSpecialty.value = null
  showSpecialtyDialog.value = true
}

function openEditSpecialty(item) {
  selectedSpecialty.value = item
  showSpecialtyDialog.value = true
}

function openNewService() {
  selectedService.value = null
  showServiceDialog.value = true
}

function openEditService(item) {
  selectedService.value = item
  showServiceDialog.value = true
}

onMounted(loadAll)
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center justify-space-between mb-6 ga-3">
      <div>
        <h1 class="text-h4 font-weight-bold">Especialidades e Serviços</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Configure especialidades médicas, procedimentos, durações, valores e vínculos.
        </p>
      </div>

      <div class="d-flex ga-2">
        <v-btn
          v-if="auth.can('specialties.create')"
          variant="outlined"
          color="primary"
          prepend-icon="mdi-tag-plus-outline"
          @click="openNewSpecialty"
        >
          Nova especialidade
        </v-btn>
        <v-btn
          v-if="auth.can('services.create')"
          color="primary"
          prepend-icon="mdi-medical-bag"
          @click="openNewService"
        >
          Novo serviço
        </v-btn>
      </div>
    </div>

    <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
      {{ errorMessage }}
    </v-alert>

    <v-card rounded="lg" elevation="1">
      <v-card-text>
        <v-row align="center" class="mb-2">
          <v-col cols="12" md="5">
            <v-text-field
              v-model="search"
              label="Pesquisar no catálogo"
              placeholder="Nome ou código"
              prepend-inner-icon="mdi-magnify"
              variant="outlined"
              density="comfortable"
              hide-details
              @keyup.enter="loadAll"
            />
          </v-col>
          <v-col cols="12" md="3">
            <v-btn color="primary" variant="tonal" @click="loadAll">Buscar</v-btn>
          </v-col>
        </v-row>

        <v-tabs v-model="tab" color="primary" class="mb-4">
          <v-tab value="services">Serviços e Procedimentos ({{ services.length }})</v-tab>
          <v-tab value="specialties">Especialidades ({{ specialties.length }})</v-tab>
        </v-tabs>

        <v-window v-model="tab">
          <v-window-item value="services">
            <v-table>
              <thead>
                <tr>
                  <th>Serviço</th>
                  <th>Especialidade</th>
                  <th>Duração</th>
                  <th>Valor</th>
                  <th>Unidades</th>
                  <th>Situação</th>
                  <th class="text-right">Ações</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!loading && services.length === 0">
                  <td colspan="7" class="text-center py-6 text-medium-emphasis">
                    Nenhum serviço cadastrado.
                  </td>
                </tr>
                <tr v-for="item in services" :key="item.id">
                  <td>
                    <div class="font-weight-medium">{{ item.name }}</div>
                    <div v-if="item.code" class="text-caption text-medium-emphasis">{{ item.code }}</div>
                  </td>
                  <td>{{ item.specialty?.name || '—' }}</td>
                  <td>{{ item.duration_minutes }} min</td>
                  <td>{{ formatMoney(item.price) }}</td>
                  <td>
                    <v-chip
                      v-for="unit in item.units || []"
                      :key="unit.id"
                      size="x-small"
                      variant="tonal"
                      class="mr-1"
                    >
                      {{ unit.name }}
                    </v-chip>
                    <span v-if="!(item.units || []).length" class="text-caption text-medium-emphasis">Todas</span>
                  </td>
                  <td>
                    <v-chip :color="item.status === 'active' ? 'success' : 'default'" size="small" variant="tonal">
                      {{ item.status === 'active' ? 'Ativo' : 'Inativo' }}
                    </v-chip>
                  </td>
                  <td class="text-right">
                    <v-btn
                      v-if="auth.can('services.update')"
                      icon="mdi-pencil-outline"
                      size="small"
                      variant="text"
                      @click="openEditService(item)"
                    />
                  </td>
                </tr>
              </tbody>
            </v-table>
          </v-window-item>

          <v-window-item value="specialties">
            <v-table>
              <thead>
                <tr>
                  <th>Especialidade</th>
                  <th>Código</th>
                  <th>Serviços</th>
                  <th>Profissionais</th>
                  <th>Situação</th>
                  <th class="text-right">Ações</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!loading && specialties.length === 0">
                  <td colspan="6" class="text-center py-6 text-medium-emphasis">
                    Nenhuma especialidade cadastrada.
                  </td>
                </tr>
                <tr v-for="item in specialties" :key="item.id">
                  <td class="font-weight-medium">{{ item.name }}</td>
                  <td>{{ item.code || '—' }}</td>
                  <td>{{ item.services_count ?? 0 }}</td>
                  <td>{{ item.professionals_count ?? 0 }}</td>
                  <td>
                    <v-chip :color="item.status === 'active' ? 'success' : 'default'" size="small" variant="tonal">
                      {{ item.status === 'active' ? 'Ativa' : 'Inativa' }}
                    </v-chip>
                  </td>
                  <td class="text-right">
                    <v-btn
                      v-if="auth.can('specialties.update')"
                      icon="mdi-pencil-outline"
                      size="small"
                      variant="text"
                      @click="openEditSpecialty(item)"
                    />
                  </td>
                </tr>
              </tbody>
            </v-table>
          </v-window-item>
        </v-window>
      </v-card-text>
    </v-card>

    <SpecialtyFormDialog
      v-model="showSpecialtyDialog"
      :specialty="selectedSpecialty"
      @saved="loadAll"
    />

    <ServiceFormDialog
      v-model="showServiceDialog"
      :service="selectedService"
      :specialties="specialties"
      :units="units"
      :professionals="professionals"
      @saved="loadAll"
    />
  </div>
</template>
