<script setup>
import { onMounted, ref } from 'vue'
import roleService from '@/services/roleService'
import userService from '@/services/userService'
import { useAuthStore } from '@/stores/auth'
import UserFormDialog from './UserFormDialog.vue'

const auth = useAuthStore()

const users = ref([])
const roles = ref([])
const loading = ref(false)
const errorMessage = ref('')
const search = ref('')
const statusFilter = ref(null)
const roleFilter = ref(null)
const page = ref(1)
const perPage = ref(10)
const total = ref(0)

const showDialog = ref(false)
const selectedUserId = ref(null)
const dialogReadonly = ref(false)

const statusOptions = [
  { title: 'Todos', value: null },
  { title: 'Ativos', value: 'active' },
  { title: 'Inativos', value: 'inactive' },
]

function openNewUser() {
  selectedUserId.value = null
  dialogReadonly.value = false
  showDialog.value = true
}

function openUser(user, readonly = false) {
  selectedUserId.value = user.id
  dialogReadonly.value = readonly
  showDialog.value = true
}

async function loadRolesFilter() {
  try {
    const result = await roleService.list({ all: 1 })
    roles.value = result.data || []
  } catch {
    roles.value = []
  }
}

async function loadUsers() {
  loading.value = true
  errorMessage.value = ''

  try {
    const result = await userService.list({
      q: search.value || undefined,
      status: statusFilter.value || undefined,
      role_id: roleFilter.value || undefined,
      page: page.value,
      per_page: perPage.value,
    })

    users.value = result.data
    total.value = result.total
    page.value = result.current_page
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Não foi possível carregar os usuários.'
  } finally {
    loading.value = false
  }
}

function searchUsers() {
  page.value = 1
  loadUsers()
}

function changePage(newPage) {
  page.value = newPage
  loadUsers()
}

onMounted(() => {
  loadRolesFilter()
  loadUsers()
})
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center justify-space-between mb-6">
      <div>
        <h1 class="text-h4 font-weight-bold">Usuários</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Gerencie usuários, perfis de acesso e vínculo com as unidades.
        </p>
      </div>

      <v-btn
        v-if="auth.can('users.create')"
        color="primary"
        prepend-icon="mdi-account-plus-outline"
        @click="openNewUser"
      >
        Novo usuário
      </v-btn>
    </div>

    <v-card rounded="lg" elevation="1">
      <v-card-text>
        <v-row align="center">
          <v-col cols="12" md="4">
            <v-text-field
              v-model="search"
              label="Pesquisar usuário"
              placeholder="Nome ou e-mail"
              prepend-inner-icon="mdi-magnify"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              @keyup.enter="searchUsers"
              @click:clear="searchUsers"
            />
          </v-col>

          <v-col cols="12" md="3">
            <v-select
              v-model="roleFilter"
              :items="roles"
              item-title="name"
              item-value="id"
              label="Perfil"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              @update:model-value="searchUsers"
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
              @update:model-value="searchUsers"
            />
          </v-col>

          <v-col cols="12" md="2">
            <v-btn
              color="primary"
              variant="tonal"
              prepend-icon="mdi-magnify"
              block
              @click="searchUsers"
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
              <th>E-mail</th>
              <th>Perfil</th>
              <th>Unidades</th>
              <th>Situação</th>
              <th class="text-center">Ações</th>
            </tr>
          </thead>

          <tbody>
            <tr v-if="!loading && users.length === 0">
              <td colspan="6" class="text-center py-8">
                Nenhum usuário encontrado.
              </td>
            </tr>

            <tr v-for="user in users" :key="user.id">
              <td class="font-weight-medium">{{ user.name }}</td>
              <td>{{ user.email }}</td>
              <td>
                <v-chip size="small" variant="tonal" color="primary">
                  {{ user.role_relation?.name || user.role }}
                </v-chip>
              </td>
              <td>
                <div class="d-flex flex-wrap ga-1">
                  <v-chip
                    v-for="unit in user.units || []"
                    :key="unit.id"
                    size="x-small"
                    variant="outlined"
                  >
                    {{ unit.name }}
                  </v-chip>
                  <span
                    v-if="!user.units || user.units.length === 0"
                    class="text-caption text-medium-emphasis"
                  >
                    Nenhuma
                  </span>
                </div>
              </td>
              <td>
                <v-chip
                  :color="user.status === 'active' ? 'success' : 'default'"
                  size="small"
                  variant="tonal"
                >
                  {{ user.status === 'active' ? 'Ativo' : 'Inativo' }}
                </v-chip>
              </td>
              <td class="text-center">
                <v-tooltip text="Visualizar usuário">
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-eye-outline"
                      size="small"
                      variant="text"
                      color="primary"
                      @click="openUser(user, true)"
                    />
                  </template>
                </v-tooltip>

                <v-tooltip v-if="auth.can('users.update')" text="Editar usuário">
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-pencil-outline"
                      size="small"
                      variant="text"
                      color="primary"
                      @click="openUser(user)"
                    />
                  </template>
                </v-tooltip>
              </td>
            </tr>
          </tbody>
        </v-table>

        <div class="d-flex flex-wrap align-center justify-space-between mt-4">
          <span class="text-body-2 text-medium-emphasis">
            Total: {{ total }} usuário(s)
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

    <UserFormDialog
      v-model="showDialog"
      :user-id="selectedUserId"
      :readonly="dialogReadonly"
      @saved="loadUsers"
    />
  </div>
</template>
