import api from './api'

export default {
  async getCurrent() {
    const response = await api.get('/api/organization')
    return response.data
  },

  async updateCurrent(data) {
    const response = await api.put('/api/organization', data)
    return response.data
  },
}
