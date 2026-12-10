import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useAuthStore } from '@/stores/auth'

vi.mock('@/layouts/AdminLayout.vue', () => ({
  default: { template: '<div><router-view /></div>' },
}))
vi.mock('@/modules/auth/LoginView.vue', () => ({
  default: { template: '<div>Login</div>' },
}))
vi.mock('@/modules/public/LandingView.vue', () => ({
  default: { template: '<div>Landing</div>' },
}))
vi.mock('@/modules/public/RegisterView.vue', () => ({
  default: { template: '<div>Register</div>' },
}))
vi.mock('@/modules/dashboard/DashboardView.vue', () => ({
  default: { template: '<div>Dashboard</div>' },
}))
vi.mock('@/modules/patients/PatientsView.vue', () => ({
  default: { template: '<div>Patients</div>' },
}))
vi.mock('@/modules/finance/FinancialView.vue', () => ({
  default: { template: '<div>Finance</div>' },
}))
vi.mock('@/modules/reports/ReportsView.vue', () => ({
  default: { template: '<div>Reports</div>' },
}))
vi.mock('@/modules/notifications/NotificationsView.vue', () => ({
  default: { template: '<div>Notifications</div>' },
}))
vi.mock('@/modules/subscription/SubscriptionView.vue', () => ({
  default: { template: '<div>Subscription</div>' },
}))
vi.mock('@/modules/platform/PlatformAdminView.vue', () => ({
  default: { template: '<div>PlatformAdmin</div>' },
}))
vi.mock('@/modules/help/HelpManualView.vue', () => ({
  default: { template: '<div>HelpManual</div>' },
}))

import router from '../index'

describe('router guards', () => {
  beforeEach(async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.initialized = true
    auth.user = null
    await router.push('/login')
  })

  it('redirects unauthenticated user to login and enforces route permissions', async () => {
    const auth = useAuthStore()
    auth.initialized = true
    auth.user = null

    await router.push('/pacientes')
    expect(router.currentRoute.value.name).toBe('login')

    // Rotas públicas /inicio e /cadastro acessíveis sem login
    await router.push('/inicio')
    expect(router.currentRoute.value.name).toBe('landing')

    await router.push('/cadastro')
    expect(router.currentRoute.value.name).toBe('register')

    // Usuário sem permissão de usuários tenta acessar /usuarios -> redirecionado ao dashboard
    auth.user = {
      id: 2,
      name: 'Recepção',
      permissions: ['dashboard.view', 'patients.view'],
      units: [{ id: 1, name: 'Unidade 1' }],
    }

    await router.push('/usuarios')
    expect(router.currentRoute.value.name).toBe('dashboard')

    // Acesso permitido a /pacientes
    await router.push('/pacientes')
    expect(router.currentRoute.value.name).toBe('patients')

    // Sem permissão de relatórios -> redirecionado ao dashboard
    await router.push('/relatorios')
    expect(router.currentRoute.value.name).toBe('dashboard')

    // Com permissão reports.view e finance.view -> acesso liberado
    auth.user = {
      id: 3,
      name: 'Admin',
      permissions: ['dashboard.view', 'finance.view', 'reports.view'],
      units: [{ id: 1, name: 'Unidade 1' }],
    }

    await router.push('/financeiro')
    expect(router.currentRoute.value.name).toBe('finance')

    await router.push('/relatorios')
    expect(router.currentRoute.value.name).toBe('reports')

    // Notificações exigem permissão específica
    await router.push('/notificacoes')
    expect(router.currentRoute.value.name).toBe('dashboard')

    auth.user = { ...auth.user, permissions: [...auth.user.permissions, 'notifications.view'] }
    await router.push('/notificacoes')
    expect(router.currentRoute.value.name).toBe('notifications')

    // Painel do fornecedor bloqueado para usuário comum e liberado para super_admin
    await router.push('/fornecedor')
    expect(router.currentRoute.value.name).toBe('dashboard')

    auth.user = { ...auth.user, is_super_admin: true, permissions: [...auth.user.permissions, 'subscription.view'] }
    await router.push('/assinatura')
    expect(router.currentRoute.value.name).toBe('subscription')

    await router.push('/fornecedor')
    expect(router.currentRoute.value.name).toBe('platform-admin')

    await router.push('/ajuda')
    expect(router.currentRoute.value.name).toBe('help-manual')
  })
})
