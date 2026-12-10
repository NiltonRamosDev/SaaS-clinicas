import { createRouter, createWebHistory } from 'vue-router'

import AdminLayout from '@/layouts/AdminLayout.vue'
import { useAuthStore } from '@/stores/auth'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),

  routes: [
    {
      path: '/inicio',
      name: 'landing',
      component: () => import('@/modules/public/LandingView.vue'),
    },
    {
      path: '/cadastro',
      name: 'register',
      component: () => import('@/modules/public/RegisterView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/modules/auth/LoginView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/',
      component: AdminLayout,
      meta: { requiresAuth: true },
      children: [
        {
          path: '',
          name: 'dashboard',
          component: () => import('@/modules/dashboard/DashboardView.vue'),
        },
        {
          path: 'pacientes',
          name: 'patients',
          component: () => import('@/modules/patients/PatientsView.vue'),
          meta: { permission: 'patients.view' },
        },
        {
          path: 'pacientes/:patientId/prontuario',
          name: 'patient-medical-record',
          component: () =>
            import('@/modules/medical-records/MedicalRecordView.vue'),
          meta: { permission: 'medical_records.view' },
        },
        {
          path: 'prontuarios',
          name: 'medical-records',
          component: () =>
            import('@/modules/medical-records/MedicalRecordView.vue'),
          meta: { permission: 'medical_records.view' },
        },
        {
          path: 'profissionais',
          name: 'professionals',
          component: () =>
            import('@/modules/professionals/ProfessionalsView.vue'),
          meta: { permission: 'professionals.view' },
        },
        {
          path: 'catalogo-clinico',
          name: 'catalog',
          component: () => import('@/modules/catalog/CatalogView.vue'),
          meta: { permission: 'services.view' },
        },
        {
          path: 'salas',
          name: 'rooms',
          component: () => import('@/modules/rooms/RoomsView.vue'),
          meta: { permission: 'rooms.view' },
        },
        {
          path: 'agenda',
          name: 'appointments',
          component: () =>
            import('@/modules/appointments/AppointmentsView.vue'),
          meta: { permission: 'appointments.view' },
        },
        {
          path: 'unidades',
          name: 'units',
          component: () => import('@/modules/units/UnitsView.vue'),
          meta: { permission: 'units.view' },
        },
        {
          path: 'usuarios',
          name: 'users',
          component: () => import('@/modules/users/UsersView.vue'),
          meta: { permission: 'users.view' },
        },
        {
          path: 'perfis',
          name: 'roles',
          component: () => import('@/modules/roles/RolesView.vue'),
          meta: { permission: 'roles.view' },
        },
        {
          path: 'organizacao',
          name: 'organization',
          component: () =>
            import('@/modules/organization/OrganizationView.vue'),
          meta: { permission: 'organization.view' },
        },
        // Parte 3 — Financeiro
        {
          path: 'financeiro',
          name: 'finance',
          component: () => import('@/modules/finance/FinancialView.vue'),
          meta: { permission: 'finance.view' },
        },
        {
          path: 'relatorios-financeiros',
          name: 'financial-reports',
          component: () => import('@/modules/finance/FinancialReportView.vue'),
          meta: { permission: 'finance.reports' },
        },
        {
          path: 'notificacoes',
          name: 'notifications',
          component: () =>
            import('@/modules/notifications/NotificationsView.vue'),
          meta: { permission: 'notifications.view' },
        },
        {
          path: 'relatorios',
          name: 'reports',
          component: () => import('@/modules/reports/ReportsView.vue'),
          meta: { permission: 'reports.view' },
        },
        {
          path: 'assinatura',
          name: 'subscription',
          component: () => import('@/modules/subscription/SubscriptionView.vue'),
          meta: { permission: 'subscription.view' },
        },
        {
          path: 'fornecedor',
          name: 'platform-admin',
          component: () => import('@/modules/platform/PlatformAdminView.vue'),
          meta: { requiresSuperAdmin: true },
        },
        {
          path: 'ajuda',
          name: 'help-manual',
          component: () => import('@/modules/help/HelpManualView.vue'),
        },
      ],
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  await auth.initialize()

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login' }
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    return { name: 'dashboard' }
  }

  if (to.meta.requiresSuperAdmin && !auth.user?.is_super_admin) {
    return { name: 'dashboard' }
  }

  if (to.meta.permission && !auth.can(to.meta.permission)) {
    return { name: 'dashboard' }
  }
})

export default router
