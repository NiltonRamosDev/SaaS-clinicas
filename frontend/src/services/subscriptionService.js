import api from './api'

export default {
  // Visão da organização (tenant)
  async getCurrentSubscription() {
    const res = await api.get('/api/subscription')
    return res.data
  },

  async createCheckout(data) {
    const res = await api.post('/api/subscription/checkout', data)
    return res.data
  },

  // Painel Administrativo do Fornecedor (super_admin)
  async getPlatformOverview() {
    const res = await api.get('/api/platform/overview')
    return res.data
  },

  async listPlans() {
    const res = await api.get('/api/platform/plans')
    return res.data
  },

  async createPlan(data) {
    const res = await api.post('/api/platform/plans', data)
    return res.data
  },

  async updatePlan(id, data) {
    const res = await api.put(`/api/platform/plans/${id}`, data)
    return res.data
  },

  async listSubscriptions(params = {}) {
    const res = await api.get('/api/platform/subscriptions', { params })
    return res.data
  },

  async changeSubscriptionPlan(subscriptionId, data) {
    const res = await api.put(`/api/platform/subscriptions/${subscriptionId}/plan`, data)
    return res.data
  },

  async suspendSubscription(subscriptionId, reason = null) {
    const res = await api.post(`/api/platform/subscriptions/${subscriptionId}/suspend`, { reason })
    return res.data
  },

  async reactivateSubscription(subscriptionId) {
    const res = await api.post(`/api/platform/subscriptions/${subscriptionId}/reactivate`)
    return res.data
  },

  async createInvoice(subscriptionId, data) {
    const res = await api.post(`/api/platform/subscriptions/${subscriptionId}/invoices`, data)
    return res.data
  },

  async payInvoice(invoiceId, data = {}) {
    const res = await api.post(`/api/platform/invoices/${invoiceId}/pay`, data)
    return res.data
  },

  async generateAsaasCharge(invoiceId, billingType = 'UNDEFINED') {
    const res = await api.post(`/api/platform/invoices/${invoiceId}/asaas-charge`, {
      billing_type: billingType,
    })
    return res.data
  },

  async processOverdue(graceDays = 7) {
    const res = await api.post('/api/platform/billing/process-overdue', { grace_days: graceDays })
    return res.data
  },
}
