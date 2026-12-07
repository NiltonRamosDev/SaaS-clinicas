import axios from 'axios'

let unitIdProvider = () => null

export function setUnitHeaderProvider(provider) {
  unitIdProvider = provider
}

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://localhost:8000',
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
})

api.interceptors.request.use((config) => {
  const unitId = unitIdProvider()

  if (unitId) {
    config.headers['X-Unit-Id'] = String(unitId)
  } else if (config.headers && 'X-Unit-Id' in config.headers) {
    delete config.headers['X-Unit-Id']
  }

  return config
})

export default api
