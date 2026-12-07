import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useAuthStore } from '../auth'
import api from '@/services/api'

vi.mock('@/services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
  },
  setUnitHeaderProvider: vi.fn(),
}))

describe('useAuthStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    window.localStorage.clear()
    vi.clearAllMocks()
  })

  it('initializes user context, checks permissions and syncs unit selection', async () => {
    api.get.mockResolvedValueOnce({
      data: {
        id: 1,
        name: 'Gestor Teste',
        role: 'owner',
        permissions: ['patients.view', 'units.view'],
        organization: { id: 1, name: 'Clínica Teste' },
        units: [
          { id: 10, name: 'Unidade Centro' },
          { id: 20, name: 'Unidade Sul' },
        ],
      },
    })

    const auth = useAuthStore()
    await auth.initialize()

    expect(auth.isAuthenticated).toBe(true)
    expect(auth.can('patients.view')).toBe(true)
    expect(auth.can('users.create')).toBe(false)
    expect(auth.canAny(['users.create', 'units.view'])).toBe(true)
    expect(auth.selectedUnitId).toBe(10)

    auth.setSelectedUnit(20)
    expect(auth.selectedUnitId).toBe(20)
    expect(window.localStorage.getItem('clinic_selected_unit_id')).toBe('20')

    // Ignora unidade inexistente
    auth.setSelectedUnit(999)
    expect(auth.selectedUnitId).toBe(10)

    api.post.mockResolvedValueOnce({})
    await auth.logout()
    expect(auth.isAuthenticated).toBe(false)
    expect(auth.selectedUnitId).toBeNull()
  })
})
