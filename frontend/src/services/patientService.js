import api from './api'

export default {
  async list(params = {}) {
    const response = await api.get('/api/patients', { params })
    return response.data
  },

  async get(id) {
    const response = await api.get(`/api/patients/${id}`)
    return response.data
  },

  async create(data) {
    const response = await api.post('/api/patients', data)
    return response.data
  },

  async update(id, data) {
    const response = await api.put(`/api/patients/${id}`, data)
    return response.data
  },
}
