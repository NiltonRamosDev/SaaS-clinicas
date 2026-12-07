import api from './api'

export default {
  async list(params = {}) {
    const response = await api.get('/api/specialties', { params })
    return response.data
  },

  async create(data) {
    const response = await api.post('/api/specialties', data)
    return response.data
  },

  async update(id, data) {
    const response = await api.put(`/api/specialties/${id}`, data)
    return response.data
  },
}
