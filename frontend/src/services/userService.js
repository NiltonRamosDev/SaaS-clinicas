import api from './api'

export default {
  async list(params = {}) {
    const response = await api.get('/api/users', { params })
    return response.data
  },

  async get(id) {
    const response = await api.get(`/api/users/${id}`)
    return response.data
  },

  async create(data) {
    const response = await api.post('/api/users', data)
    return response.data
  },

  async update(id, data) {
    const response = await api.put(`/api/users/${id}`, data)
    return response.data
  },

  async syncUnits(id, unitIds) {
    const response = await api.put(`/api/users/${id}/units`, {
      unit_ids: unitIds,
    })
    return response.data
  },
}
