import api from './api'

export default {
  async list(params = {}) {
    const response = await api.get('/api/professionals', { params })
    return response.data
  },

  async get(id) {
    const response = await api.get(`/api/professionals/${id}`)
    return response.data
  },

  async create(data) {
    const response = await api.post('/api/professionals', data)
    return response.data
  },

  async update(id, data) {
    const response = await api.put(`/api/professionals/${id}`, data)
    return response.data
  },

  async getSchedules(id) {
    const response = await api.get(`/api/professionals/${id}/schedules`)
    return response.data
  },

  async syncSchedules(id, schedules) {
    const response = await api.put(`/api/professionals/${id}/schedules`, { schedules })
    return response.data
  },
}
