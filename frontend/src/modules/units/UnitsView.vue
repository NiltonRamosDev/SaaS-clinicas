<script setup>
import { onMounted, ref } from 'vue'
import unitService from '@/services/unitService'
import { useAuthStore } from '@/stores/auth'
import UnitFormDialog from './UnitFormDialog.vue'

const auth = useAuthStore()

const units = ref([])
const loading = ref(false)
const errorMessage = ref('')
const search = ref('')
const statusFilter = ref(null)
const page = ref(1)
const perPage = ref(10)
const total = ref(0)

const showDialog = ref(false)
const selectedUnitId = ref(null)
const dialogReadonly = ref(false)

const statusOptions = [
  { title: 'Todas', value: null },
  { title: 'Ativas', value: 'active' },
  { title: 'Inativas', value: 'inactive' },
]

function openNewUnit() {
  selectedUnitId.value = null
  dialogReadonly.value = false
  showDialog.value = true
}

function openUnit(unit, readonly = false) {
  selectedUnitId.value = unit.id
  dialogReadonly.value = readonly
  showDialog.value = true
}

async function loadUnits() {
  loading.value = true
  errorMessage.value = ''

  try {
    const result = await unitService.list({
      q: search.value || undefined,
      status: statusFilter.value || undefined,
      page: page.value,
      per_page: perPage.value,
    })

    units.value = result.data
    total.value = result.total
    page.value = result.current_page
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Não foi possível carregar as unidades.'
  } finally {
    loading.value = false
  }
}

function searchUnits() {
  page.value = 1
  loadUnits()
}

function changePage(newPage) {
  page.value = newPage
  loadUnits()
}

onMounted(() => {
  loadUnits()
})
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center justify-space-between mb-6">
      <div>
        <h1 class="text-h4 font-weight-bold">Unidades</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Gerencie as unidades de atendimento da organização.
        </p>
      </div>

      <v-btn
        v-if="auth.can('units.create')"
        color="primary"
        prepend-icon="mdi-hospital-building"
        @click="openNewUnit"
      >
        Nova unidade
      </v-btn>
    </div>

    <v-card rounded="lg" elevation="1">
      <v-card-text>
        <v-row align="center">
          <v-col cols="12" md="4">
            <v-text-field
              v-model="search"
              label="Pesquisar unidade"
              placeholder="Nome ou código"
              prepend-inner-icon="mdi-magnify"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              @keyup.enter="searchUnits"
              @click:clear="searchUnits"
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
              @update:model-value="searchUnits"
            />
          </v-col>

          <v-col cols="12" md="2">
            <v-btn
              color="primary"
              variant="tonal"
              prepend-icon="mdi-magnify"
              block
              @click="searchUnits"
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
              <th>Código</th>
              <th>Telefone</th>
              <th>E-mail</th>
              <th>Usuários</th>
              <th>Situação</th>
              <th class="text-center">Ações</th>
            </tr>
          </thead>

          <tbody>
            <tr v-if="!loading && units.length === 0">
              <td colspan="7" class="text-center py-8">
                Nenhuma unidade encontrada.
              </td>
            </tr>

            <tr v-for="unit in units" :key="unit.id">
              <td class="font-weight-medium">{{ unit.name }}</td>
              <td>{{ unit.code || '-' }}</td>
              <td>{{ unit.phone || '-' }}</td>
              <td>{{ unit.email || '-' }}</td>
              <td>{{ unit.users_count ?? 0 }}</td>
              <td>
                <v-chip
                  :color="unit.status === 'active' ? 'success' : 'default'"
                  size="small"
                  variant="tonal"
                >
                  {{ unit.status === 'active' ? 'Ativa' : 'Inativa' }}
                </v-chip>
              </td>
              <td class="text-center">
                <v-tooltip text="Visualizar unidade">
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-eye-outline"
                      size="small"
                      variant="text"
                      color="primary"
                      @click="openUnit(unit, true)"
                    />
                  </template>
                </v-tooltip>

                <v-tooltip v-if="auth.can('units.update')" text="Editar unidade">
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-pencil-outline"
                      size="small"
                      variant="text"
                      color="primary"
                      @click="openUnit(unit)"
                    />
                  </template>
                </v-tooltip>
              </td>
            </tr>
          </tbody>
        </v-table>

        <div class="d-flex flex-wrap align-center justify-space-between mt-4">
          <span class="text-body-2 text-medium-emphasis">
            Total: {{ total }} unidade(s)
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

    <UnitFormDialog
      v-model="showDialog"
      :unit-id="selectedUnitId"
      :readonly="dialogReadonly"
      @saved="loadUnits"
    />
  </div>
</template>
