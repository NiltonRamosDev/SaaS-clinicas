import api from './api'

export default {
  async listPermissions() {
    const response = await api.get('/api/permissions')
    return response.data
  },

  async list(params = {}) {
    const response = await api.get('/api/roles', { params })
    return response.data
  },

  async get(id) {
    const response = await api.get(`/api/roles/${id}`)
    return response.data
  },

  async create(data) {
    const response = await api.post('/api/roles', data)
    return response.data
  },

  async update(id, data) {
    const response = await api.put(`/api/roles/${id}`, data)
    return response.data
  },
}
