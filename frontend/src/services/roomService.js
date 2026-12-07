import api from './api'

export default {
  async list(params = {}) {
    const response = await api.get('/api/rooms', { params })
    return response.data
  },

  async get(id) {
    const response = await api.get(`/api/rooms/${id}`)
    return response.data
  },

  async create(data) {
    const response = await api.post('/api/rooms', data)
    return response.data
  },

  async update(id, data) {
    const response = await api.put(`/api/rooms/${id}`, data)
    return response.data
  },
}
