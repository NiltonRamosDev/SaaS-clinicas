import api from './api'

export default {
  async patientHistory(patientId) {
    const response = await api.get(`/api/patients/${patientId}/medical-records`)
    return response.data
  },

  async patientAudits(patientId) {
    const response = await api.get(`/api/patients/${patientId}/medical-record-audits`)
    return response.data
  },

  async get(id) {
    const response = await api.get(`/api/medical-records/${id}`)
    return response.data
  },

  async create(data) {
    const response = await api.post('/api/medical-records', data)
    return response.data
  },

  async update(id, data) {
    const response = await api.put(`/api/medical-records/${id}`, data)
    return response.data
  },

  async finalize(id) {
    const response = await api.post(`/api/medical-records/${id}/finalize`)
    return response.data
  },

  async audits(id) {
    const response = await api.get(`/api/medical-records/${id}/audits`)
    return response.data
  },

  async uploadAttachment(medicalRecordId, file, category = 'outro', notes = '') {
    const formData = new FormData()
    formData.append('file', file)
    formData.append('category', category)
    if (notes) {
      formData.append('notes', notes)
    }
    const response = await api.post(`/api/medical-records/${medicalRecordId}/attachments`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    return response.data
  },

  async downloadAttachment(medicalRecordId, attachmentId, originalName) {
    const response = await api.get(
      `/api/medical-records/${medicalRecordId}/attachments/${attachmentId}/download`,
      { responseType: 'blob' }
    )
    const url = window.URL.createObjectURL(new Blob([response.data]))
    const link = document.createElement('a')
    link.href = url
    link.setAttribute('download', originalName)
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.URL.revokeObjectURL(url)
  },

  async deleteAttachment(medicalRecordId, attachmentId) {
    const response = await api.delete(
      `/api/medical-records/${medicalRecordId}/attachments/${attachmentId}`
    )
    return response.data
  },
}
