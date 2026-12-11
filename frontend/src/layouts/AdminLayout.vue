<script setup>
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useTheme } from 'vuetify'
import { useAuthStore } from '@/stores/auth'
import { formatUserInitials } from '@/utils/formatters'
import ClinicCrossIcon from '@/components/ClinicCrossIcon.vue'

const router = useRouter()
const theme = useTheme()
const auth = useAuthStore()

const isDarkTheme = computed(() => theme.global.name.value === 'clinicDark')

function toggleTheme() {
  const next = isDarkTheme.value ? 'clinicLight' : 'clinicDark'
  theme.global.name.value = next
  try {
    window.localStorage.setItem('clinic_theme', next)
  } catch {
    // ignora indisponibilidade de storage
  }
}

async function logout() {
  await auth.logout()
  router.replace('/login')
}

const drawer = ref(true)

const selectedUnitId = computed({
  get: () => auth.selectedUnitId,
  set: (value) => auth.setSelectedUnit(value),
})

const userInitials = computed(() => formatUserInitials(auth.user?.name))

const navigationItems = computed(() => {
  const items = [
    {
      title: 'Dashboard',
      icon: 'mdi-view-dashboard-outline',
      to: '/',
      visible: true,
      disabled: false,
    },
    {
      title: 'Agenda',
      icon: 'mdi-calendar-month-outline',
      to: '/agenda',
      visible: auth.can('appointments.view'),
      disabled: false,
    },
    {
      title: 'Prontuários',
      icon: 'mdi-clipboard-pulse-outline',
      to: '/prontuarios',
      visible: auth.can('medical_records.view'),
      disabled: false,
    },
    {
      title: 'Pacientes',
      icon: 'mdi-account-group-outline',
      to: '/pacientes',
      visible: auth.can('patients.view'),
      disabled: false,
    },
    {
      title: 'Profissionais',
      icon: 'mdi-doctor',
      to: '/profissionais',
      visible: auth.can('professionals.view'),
      disabled: false,
    },
    {
      title: 'Especialidades e Serviços',
      icon: 'mdi-medical-bag',
      to: '/catalogo-clinico',
      visible: auth.can('services.view') || auth.can('specialties.view'),
      disabled: false,
    },
    {
      title: 'Salas',
      icon: 'mdi-door-open',
      to: '/salas',
      visible: auth.can('rooms.view'),
      disabled: false,
    },
    {
      title: 'Unidades',
      icon: 'mdi-hospital-building',
      to: '/unidades',
      visible: auth.can('units.view'),
      disabled: false,
    },
    {
      title: 'Usuários',
      icon: 'mdi-account-key-outline',
      to: '/usuarios',
      visible: auth.can('users.view'),
      disabled: false,
    },
    {
      title: 'Perfis e Permissões',
      icon: 'mdi-shield-account-outline',
      to: '/perfis',
      visible: auth.can('roles.view'),
      disabled: false,
    },
    {
      title: 'Organização',
      icon: 'mdi-domain',
      to: '/organizacao',
      visible: auth.can('organization.view'),
      disabled: false,
    },
    // Parte 3 — Financeiro
    {
      title: 'Financeiro',
      icon: 'mdi-cash-multiple',
      to: '/financeiro',
      visible: auth.can('finance.view') || auth.can('finance.create') || auth.can('finance.settle'),
      disabled: false,
    },
    {
      title: 'Relatórios Financeiros',
      icon: 'mdi-chart-bar',
      to: '/relatorios-financeiros',
      visible: auth.can('finance.reports') || auth.can('finance.view'),
      disabled: false,
    },
    {
      title: 'Notificações',
      icon: 'mdi-bell-ring-outline',
      to: '/notificacoes',
      visible: auth.can('notifications.view'),
      disabled: false,
    },
    {
      title: 'Relatórios e Indicadores',
      icon: 'mdi-chart-box-outline',
      to: '/relatorios',
      visible: auth.can('reports.view'),
      disabled: false,
    },
    {
      title: 'Assinatura e Plano',
      icon: 'mdi-credit-card-check-outline',
      to: '/assinatura',
      visible: auth.can('subscription.view') || auth.can('organization.view'),
      disabled: false,
    },
    {
      title: 'Painel do Fornecedor',
      icon: 'mdi-shield-crown-outline',
      to: '/fornecedor',
      visible: Boolean(auth.user?.is_super_admin),
      disabled: false,
    },
    {
      title: 'Manual e Ajuda',
      icon: 'mdi-help-circle-outline',
      to: '/ajuda',
      visible: true,
      disabled: false,
    },
  ]

  return items.filter((item) => item.visible)
})
</script>

<template>
  <v-layout class="admin-layout">
    <v-navigation-drawer
      v-model="drawer"
      :temporary="$vuetify.display.smAndDown"
      width="264"
      class="admin-drawer"
    >
      <div class="brand-area">
        <div class="brand-icon">
          <ClinicCrossIcon :size="30" />
        </div>

        <div>
          <div class="brand-name">CliniGestão</div>
          <div class="brand-description">Gestão inteligente</div>
        </div>
      </div>

      <v-divider />

      <div class="organization-area">
        <div class="organization-label">ORGANIZAÇÃO</div>
        <div class="organization-name">
          {{ auth.organization?.name || 'Organização' }}
        </div>
      </div>

      <v-divider />

      <v-list nav density="comfortable" class="navigation-list">
        <v-list-subheader>NAVEGAÇÃO</v-list-subheader>

        <v-list-item
          v-for="item in navigationItems"
          :key="item.title"
          :to="item.to"
          :disabled="item.disabled"
          :prepend-icon="item.icon"
          :title="item.title"
          rounded="lg"
          color="primary"
          class="navigation-item"
        />
      </v-list>

      <template #append>
        <div class="drawer-footer">
          <v-chip
            :color="auth.units.length > 0 ? 'success' : 'warning'"
            variant="tonal"
            size="small"
            :prepend-icon="
              auth.units.length > 0
                ? 'mdi-check-circle-outline'
                : 'mdi-alert-outline'
            "
          >
            {{
              auth.units.length > 0
                ? `${auth.units.length} unidade(s) ativa(s)`
                : 'Sem unidade vinculada'
            }}
          </v-chip>
        </div>
      </template>
    </v-navigation-drawer>

    <v-app-bar flat class="admin-app-bar px-3">
      <v-app-bar-nav-icon
        v-if="$vuetify.display.smAndDown"
        @click="drawer = !drawer"
      />

      <div class="unit-selector">
        <v-icon
          icon="mdi-map-marker-outline"
          color="primary"
          size="20"
        />

        <v-select
          v-if="auth.units.length > 0"
          v-model="selectedUnitId"
          :items="auth.units"
          item-title="name"
          item-value="id"
          label="Unidade"
          variant="outlined"
          density="compact"
          hide-details
          max-width="220"
        />

        <v-chip
          v-else
          color="warning"
          variant="tonal"
          size="small"
        >
          Sem unidade vinculada
        </v-chip>
      </div>

      <v-spacer />

      <div class="d-flex align-center">
        <v-btn
          :icon="isDarkTheme ? 'mdi-weather-sunny' : 'mdi-weather-night'"
          :color="isDarkTheme ? 'warning' : 'secondary'"
          variant="text"
          :title="isDarkTheme ? 'Mudar para tema claro' : 'Mudar para tema escuro'"
          @click="toggleTheme"
        />

        <v-btn
          icon="mdi-bell-outline"
          color="secondary"
          variant="text"
          title="Notificações"
          :to="auth.can('notifications.view') ? '/notificacoes' : undefined"
        />

        <v-divider vertical class="mx-3 my-3" />

        <v-avatar color="primary" size="38">
          <span class="text-white font-weight-bold">{{ userInitials }}</span>
        </v-avatar>

        <div class="user-information ml-3 mr-3 d-none d-sm-block">
          <div class="user-name">{{ auth.user?.name }}</div>
          <div class="user-role">{{ auth.user?.role_label || 'Usuário' }}</div>
        </div>

        <v-btn
          icon="mdi-logout"
          variant="text"
          color="secondary"
          title="Sair"
          @click="logout"
        />
      </div>
    </v-app-bar>

    <v-main>
      <div class="admin-content">
        <router-view />
      </div>
    </v-main>
  </v-layout>
</template>
