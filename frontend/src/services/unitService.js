import api from './api'

export default {
  async list(params = {}) {
    const response = await api.get('/api/units', { params })
    return response.data
  },

  async get(id) {
    const response = await api.get(`/api/units/${id}`)
    return response.data
  },

  async create(data) {
    const response = await api.post('/api/units', data)
    return response.data
  },

  async update(id, data) {
    const response = await api.put(`/api/units/${id}`, data)
    return response.data
  },
}
