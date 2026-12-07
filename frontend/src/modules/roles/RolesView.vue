<script setup>
import { onMounted, ref } from 'vue'
import roleService from '@/services/roleService'
import { useAuthStore } from '@/stores/auth'
import RoleFormDialog from './RoleFormDialog.vue'

const auth = useAuthStore()

const roles = ref([])
const loading = ref(false)
const errorMessage = ref('')
const search = ref('')
const statusFilter = ref(null)
const page = ref(1)
const perPage = ref(10)
const total = ref(0)

const showDialog = ref(false)
const selectedRoleId = ref(null)
const dialogReadonly = ref(false)

const statusOptions = [
  { title: 'Todos', value: null },
  { title: 'Ativos', value: 'active' },
  { title: 'Inativos', value: 'inactive' },
]

function openNewRole() {
  selectedRoleId.value = null
  dialogReadonly.value = false
  showDialog.value = true
}

function openRole(role, readonly = false) {
  selectedRoleId.value = role.id
  dialogReadonly.value = readonly
  showDialog.value = true
}

async function loadRoles() {
  loading.value = true
  errorMessage.value = ''

  try {
    const result = await roleService.list({
      q: search.value || undefined,
      status: statusFilter.value || undefined,
      page: page.value,
      per_page: perPage.value,
    })

    roles.value = result.data
    total.value = result.total
    page.value = result.current_page
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Não foi possível carregar os perfis.'
  } finally {
    loading.value = false
  }
}

function searchRoles() {
  page.value = 1
  loadRoles()
}

function changePage(newPage) {
  page.value = newPage
  loadRoles()
}

onMounted(() => {
  loadRoles()
})
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center justify-space-between mb-6">
      <div>
        <h1 class="text-h4 font-weight-bold">Perfis e Permissões</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Configure os perfis de acesso e permissões por módulo da organização.
        </p>
      </div>

      <v-btn
        v-if="auth.can('roles.create')"
        color="primary"
        prepend-icon="mdi-shield-plus-outline"
        @click="openNewRole"
      >
        Novo perfil
      </v-btn>
    </div>

    <v-card rounded="lg" elevation="1">
      <v-card-text>
        <v-row align="center">
          <v-col cols="12" md="4">
            <v-text-field
              v-model="search"
              label="Pesquisar perfil"
              placeholder="Nome ou identificador"
              prepend-inner-icon="mdi-magnify"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              @keyup.enter="searchRoles"
              @click:clear="searchRoles"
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
              @update:model-value="searchRoles"
            />
          </v-col>

          <v-col cols="12" md="2">
            <v-btn
              color="primary"
              variant="tonal"
              prepend-icon="mdi-magnify"
              block
              @click="searchRoles"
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
              <th>Perfil</th>
              <th>Identificador</th>
              <th>Tipo</th>
              <th>Permissões</th>
              <th>Usuários</th>
              <th>Situação</th>
              <th class="text-center">Ações</th>
            </tr>
          </thead>

          <tbody>
            <tr v-if="!loading && roles.length === 0">
              <td colspan="7" class="text-center py-8">
                Nenhum perfil encontrado.
              </td>
            </tr>

            <tr v-for="role in roles" :key="role.id">
              <td class="font-weight-medium">{{ role.name }}</td>
              <td>
                <code>{{ role.slug }}</code>
              </td>
              <td>
                <v-chip
                  :color="role.is_system ? 'info' : 'secondary'"
                  size="small"
                  variant="tonal"
                >
                  {{ role.is_system ? 'Padrão' : 'Personalizado' }}
                </v-chip>
              </td>
              <td>{{ role.permissions?.length ?? 0 }}</td>
              <td>{{ role.users_count ?? 0 }}</td>
              <td>
                <v-chip
                  :color="role.status === 'active' ? 'success' : 'default'"
                  size="small"
                  variant="tonal"
                >
                  {{ role.status === 'active' ? 'Ativo' : 'Inativo' }}
                </v-chip>
              </td>
              <td class="text-center">
                <v-tooltip text="Visualizar perfil">
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-eye-outline"
                      size="small"
                      variant="text"
                      color="primary"
                      @click="openRole(role, true)"
                    />
                  </template>
                </v-tooltip>

                <v-tooltip v-if="auth.can('roles.update')" text="Editar perfil">
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-pencil-outline"
                      size="small"
                      variant="text"
                      color="primary"
                      @click="openRole(role)"
                    />
                  </template>
                </v-tooltip>
              </td>
            </tr>
          </tbody>
        </v-table>

        <div class="d-flex flex-wrap align-center justify-space-between mt-4">
          <span class="text-body-2 text-medium-emphasis">
            Total: {{ total }} perfil(is)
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

    <RoleFormDialog
      v-model="showDialog"
      :role-id="selectedRoleId"
      :readonly="dialogReadonly"
      @saved="loadRoles"
    />
  </div>
</template>
