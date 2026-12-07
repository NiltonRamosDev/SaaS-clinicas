import api from './api'

export default {
  async list(params = {}) {
    const res = await api.get('/api/notifications', { params })
    return res.data
  },

  async retry(id) {
    const res = await api.post(`/api/notifications/${id}/retry`)
    return res.data
  },
}
