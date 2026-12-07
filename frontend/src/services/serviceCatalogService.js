import api from './api'

export default {
  async list(params = {}) {
    const response = await api.get('/api/services', { params })
    return response.data
  },

  async get(id) {
    const response = await api.get(`/api/services/${id}`)
    return response.data
  },

  async create(data) {
    const response = await api.post('/api/services', data)
    return response.data
  },

  async update(id, data) {
    const response = await api.put(`/api/services/${id}`, data)
    return response.data
  },
}
