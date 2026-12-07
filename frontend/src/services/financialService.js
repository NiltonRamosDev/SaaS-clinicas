import api from './api'

export default {
  // ── Formas de Pagamento ──────────────────────────────────────────────────
  async listPaymentMethods(params = {}) {
    const res = await api.get('/api/payment-methods', { params })
    return res.data
  },

  async createPaymentMethod(data) {
    const res = await api.post('/api/payment-methods', data)
    return res.data
  },

  async updatePaymentMethod(id, data) {
    const res = await api.put(`/api/payment-methods/${id}`, data)
    return res.data
  },

  // ── Contas Financeiras (a receber / a pagar) ─────────────────────────────
  async listAccounts(params = {}) {
    const res = await api.get('/api/financial-accounts', { params })
    return res.data
  },

  async getAccount(id) {
    const res = await api.get(`/api/financial-accounts/${id}`)
    return res.data
  },

  async createAccount(data) {
    const res = await api.post('/api/financial-accounts', data)
    return res.data
  },

  async updateAccount(id, data) {
    const res = await api.put(`/api/financial-accounts/${id}`, data)
    return res.data
  },

  async cancelAccount(id, reason = null) {
    const res = await api.post(`/api/financial-accounts/${id}/cancel`, { reason })
    return res.data
  },

  async settleAccount(id, data) {
    const res = await api.post(`/api/financial-accounts/${id}/settle`, data)
    return res.data
  },

  // ── Relatórios Financeiros ───────────────────────────────────────────────
  async summary(params = {}) {
    const res = await api.get('/api/financial-reports/summary', { params })
    return res.data
  },

  async listTransactions(params = {}) {
    const res = await api.get('/api/financial-reports/transactions', { params })
    return res.data
  },
}
