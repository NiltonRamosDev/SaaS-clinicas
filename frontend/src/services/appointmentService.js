import api from './api'

export default {
  async list(params = {}) {
    const response = await api.get('/api/appointments', { params })
    return response.data
  },

  async availability(params) {
    const response = await api.get('/api/appointments/availability', { params })
    return response.data
  },

  async get(id) {
    const response = await api.get(`/api/appointments/${id}`)
    return response.data
  },

  async create(data) {
    const response = await api.post('/api/appointments', data)
    return response.data
  },

  async update(id, data) {
    const response = await api.put(`/api/appointments/${id}`, data)
    return response.data
  },

  async reschedule(id, data) {
    const response = await api.post(`/api/appointments/${id}/reschedule`, data)
    return response.data
  },

  async confirm(id) {
    const response = await api.post(`/api/appointments/${id}/confirm`)
    return response.data
  },

  async checkIn(id) {
    const response = await api.post(`/api/appointments/${id}/check-in`)
    return response.data
  },

  async cancel(id, cancellationReason = '') {
    const response = await api.post(`/api/appointments/${id}/cancel`, {
      cancellation_reason: cancellationReason || undefined,
    })
    return response.data
  },

  async noShow(id) {
    const response = await api.post(`/api/appointments/${id}/no-show`)
    return response.data
  },

  async startAttendance(id) {
    const response = await api.post(`/api/appointments/${id}/start-attendance`)
    return response.data
  },

  async complete(id) {
    const response = await api.post(`/api/appointments/${id}/complete`)
    return response.data
  },
}
