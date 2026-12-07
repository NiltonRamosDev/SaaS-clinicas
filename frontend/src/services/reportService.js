import api from './api'

export default {
  async overview(params = {}) {
    const res = await api.get('/api/reports/overview', { params })
    return res.data
  },

  async occupancy(params = {}) {
    const res = await api.get('/api/reports/occupancy', { params })
    return res.data
  },

  async units(params = {}) {
    const res = await api.get('/api/reports/units', { params })
    return res.data
  },
}
