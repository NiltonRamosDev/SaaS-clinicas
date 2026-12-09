import { defineStore } from 'pinia'
import api, { setUnitHeaderProvider } from '@/services/api'

const UNIT_STORAGE_KEY = 'clinic_selected_unit_id'

function readStoredUnitId() {
  try {
    const raw = window.localStorage.getItem(UNIT_STORAGE_KEY)
    const parsed = raw ? Number(raw) : null
    return Number.isInteger(parsed) && parsed > 0 ? parsed : null
  } catch {
    return null
  }
}

function writeStoredUnitId(unitId) {
  try {
    if (unitId) {
      window.localStorage.setItem(UNIT_STORAGE_KEY, String(unitId))
    } else {
      window.localStorage.removeItem(UNIT_STORAGE_KEY)
    }
  } catch {
    // Ignora indisponibilidade de storage em ambientes de teste
  }
}

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: null,
    initialized: false,
    selectedUnitId: readStoredUnitId(),
  }),

  getters: {
    isAuthenticated: (state) => !!state.user,
    organization: (state) => state.user?.organization || null,
    units: (state) => state.user?.units || [],
    selectedUnit: (state) => {
      const units = state.user?.units || []
      return units.find((unit) => unit.id === state.selectedUnitId) || null
    },
    permissions: (state) => state.user?.permissions || [],
    can: (state) => (permission) => {
      if (!permission) return true
      return state.user?.permissions?.includes(permission) ?? false
    },
    canAny: (state) => (permissionList) => {
      if (!permissionList || permissionList.length === 0) return true
      const owned = state.user?.permissions || []
      return permissionList.some((permission) => owned.includes(permission))
    },
  },

  actions: {
    registerUnitHeader() {
      setUnitHeaderProvider(() => this.selectedUnitId)
    },

    syncSelectedUnit() {
      const availableUnits = this.user?.units || []

      if (availableUnits.length === 0) {
        this.selectedUnitId = null
        writeStoredUnitId(null)
        return
      }

      const stillValid = availableUnits.some(
        (unit) => unit.id === this.selectedUnitId,
      )

      if (!stillValid) {
        this.selectedUnitId = availableUnits[0].id
        writeStoredUnitId(this.selectedUnitId)
      }
    },

    setSelectedUnit(unitId) {
      const normalized = unitId ? Number(unitId) : null
      const availableUnits = this.user?.units || []
      const exists = availableUnits.some((unit) => unit.id === normalized)

      this.selectedUnitId = exists
        ? normalized
        : (availableUnits[0]?.id ?? null)
      writeStoredUnitId(this.selectedUnitId)
    },

    async initialize() {
      this.registerUnitHeader()

      if (this.initialized) return

      try {
        const response = await api.get('/api/user')
        this.user = response.data
        this.syncSelectedUnit()
      } catch {
        this.user = null
        this.selectedUnitId = null
      } finally {
        this.initialized = true
      }
    },

    async refreshUser() {
      this.registerUnitHeader()

      const response = await api.get('/api/user')
      this.user = response.data
      this.syncSelectedUnit()
      this.initialized = true
    },

    async login(credentials) {
      this.registerUnitHeader()
      await api.get('/sanctum/csrf-cookie')

      const response = await api.post('/login', credentials)

      this.user = response.data.user
      this.syncSelectedUnit()
      this.initialized = true
    },

    async register(payload) {
      this.registerUnitHeader()
      await api.get('/sanctum/csrf-cookie')

      const response = await api.post('/register', payload)

      this.user = response.data.user
      this.syncSelectedUnit()
      this.initialized = true
      return response.data
    },

    async logout() {
      try {
        await api.post('/logout')
      } finally {
        this.user = null
        this.selectedUnitId = null
        writeStoredUnitId(null)
        this.initialized = true
      }
    },
  },
})
