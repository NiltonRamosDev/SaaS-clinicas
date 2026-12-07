<script setup>
import { onMounted, ref } from 'vue'
import roomService from '@/services/roomService'
import unitService from '@/services/unitService'
import { useAuthStore } from '@/stores/auth'
import RoomFormDialog from './RoomFormDialog.vue'

const auth = useAuthStore()
const rooms = ref([])
const units = ref([])
const loading = ref(false)
const errorMessage = ref('')
const search = ref('')
const unitFilter = ref(null)
const statusFilter = ref(null)

const showDialog = ref(false)
const selectedRoom = ref(null)

const statusLabel = {
  active: { text: 'Ativa', color: 'success' },
  maintenance: { text: 'Manutenção', color: 'warning' },
  inactive: { text: 'Inativa', color: 'default' },
}

async function loadData() {
  loading.value = true
  errorMessage.value = ''
  try {
    const [roomRes, unitRes] = await Promise.all([
      roomService.list({
        q: search.value || undefined,
        unit_id: unitFilter.value || undefined,
        status: statusFilter.value || undefined,
        per_page: 50,
      }),
      unitService.list({ per_page: 100 }).catch(() => ({ data: auth.units || [] })),
    ])
    rooms.value = roomRes.data || []
    units.value = unitRes.data || auth.units || []
  } catch (error) {
    errorMessage.value = error.response?.data?.message || 'Erro ao carregar salas.'
  } finally {
    loading.value = false
  }
}

function openNew() {
  selectedRoom.value = null
  showDialog.value = true
}

function openEdit(room) {
  selectedRoom.value = room
  showDialog.value = true
}

onMounted(loadData)
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center justify-space-between mb-6 ga-3">
      <div>
        <h1 class="text-h4 font-weight-bold">Salas e Consultórios</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Gerencie salas por unidade, capacidade, recursos disponíveis e situação.
        </p>
      </div>

      <v-btn
        v-if="auth.can('rooms.create')"
        color="primary"
        prepend-icon="mdi-door-open"
        @click="openNew"
      >
        Nova sala
      </v-btn>
    </div>

    <v-alert v-if="errorMessage" type="error" variant="tonal" class="mb-4">
      {{ errorMessage }}
    </v-alert>

    <v-card rounded="lg" elevation="1">
      <v-card-text>
        <v-row align="center" class="mb-4">
          <v-col cols="12" md="4">
            <v-text-field
              v-model="search"
              label="Pesquisar sala"
              placeholder="Nome ou código"
              prepend-inner-icon="mdi-magnify"
              variant="outlined"
              density="comfortable"
              hide-details
              @keyup.enter="loadData"
            />
          </v-col>
          <v-col cols="12" md="3">
            <v-select
              v-model="unitFilter"
              :items="units"
              item-title="name"
              item-value="id"
              label="Unidade"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              @update:model-value="loadData"
            />
          </v-col>
          <v-col cols="12" md="3">
            <v-select
              v-model="statusFilter"
              :items="[
                { title: 'Ativa', value: 'active' },
                { title: 'Manutenção', value: 'maintenance' },
                { title: 'Inativa', value: 'inactive' },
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
            <v-btn color="primary" variant="tonal" block @click="loadData">Filtrar</v-btn>
          </v-col>
        </v-row>

        <v-table>
          <thead>
            <tr>
              <th>Sala</th>
              <th>Unidade</th>
              <th>Tipo</th>
              <th>Capacidade</th>
              <th>Recursos</th>
              <th>Situação</th>
              <th class="text-right">Ações</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!loading && rooms.length === 0">
              <td colspan="7" class="text-center py-6 text-medium-emphasis">
                Nenhuma sala encontrada.
              </td>
            </tr>
            <tr v-for="room in rooms" :key="room.id">
              <td>
                <div class="font-weight-medium">{{ room.name }}</div>
                <div v-if="room.code" class="text-caption text-medium-emphasis">{{ room.code }}</div>
              </td>
              <td>{{ room.unit?.name || '—' }}</td>
              <td class="text-capitalize">{{ room.type }}</td>
              <td>{{ room.capacity }}</td>
              <td>
                <v-chip
                  v-for="res in room.resources || []"
                  :key="res"
                  size="x-small"
                  variant="tonal"
                  class="mr-1"
                >
                  {{ res }}
                </v-chip>
                <span v-if="!(room.resources || []).length" class="text-caption text-medium-emphasis">—</span>
              </td>
              <td>
                <v-chip :color="statusLabel[room.status]?.color || 'default'" size="small" variant="tonal">
                  {{ statusLabel[room.status]?.text || room.status }}
                </v-chip>
              </td>
              <td class="text-right">
                <v-btn
                  v-if="auth.can('rooms.update')"
                  icon="mdi-pencil-outline"
                  size="small"
                  variant="text"
                  @click="openEdit(room)"
                />
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <RoomFormDialog
      v-model="showDialog"
      :room="selectedRoom"
      :units="units"
      @saved="loadData"
    />
  </div>
</template>
