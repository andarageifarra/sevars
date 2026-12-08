import client from './client'

export function listTemplates(params = {}, config = {}) {
  return client.get('/letter-templates', { ...config, params })
}

export function getTemplate(id, config = {}) {
  return client.get(`/letter-templates/${id}`, { ...config, skipGlobalLoading: true })
}

export function createTemplate(payload) {
  return client.post('/letter-templates', payload, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export function updateTemplate(id, payload) {
  payload.append('_method', 'PATCH')
  return client.post(`/letter-templates/${id}`, payload, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export function deleteTemplate(id) {
  return client.delete(`/letter-templates/${id}`)
}

export function listOutgoingLetters(params = {}) {
  return client.get('/outgoing-letters', { params })
}

export function getNextOutgoingNumbers(classificationCodeId, securityClassification = 'B', categoryId, signal) {
  return client.get('/outgoing-letters/next-numbers', {
    params: {
      classification_code_id: classificationCodeId,
      category_id: categoryId,
      security_classification: securityClassification,
    },
    skipGlobalLoading: true,
    signal,
  })
}

export function getOutgoingLetter(id, config = {}) {
  return client.get(`/outgoing-letters/${id}`, config)
}

export function createOutgoingLetter(payload) {
  return client.post('/outgoing-letters', payload, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export function updateOutgoingLetter(id, payload) {
  payload.append('_method', 'PATCH')
  return client.post(`/outgoing-letters/${id}`, payload, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export function deleteOutgoingLetter(id) {
  return client.delete(`/outgoing-letters/${id}`)
}

export function submitOutgoingLetter(id) {
  return client.post(`/outgoing-letters/${id}/submit`)
}

export function reviewOutgoingLetter(id, payload) {
  return client.post(`/outgoing-letters/${id}/review`, payload)
}

export function tteOutgoingLetter(id, payload) {
  return client.post(`/outgoing-letters/${id}/tte`, payload)
}

export function rejectOutgoingLetter(id, payload) {
  return client.post(`/outgoing-letters/${id}/reject`, payload)
}

export function issueOutgoingLetter(id, payload) {
  return client.post(`/outgoing-letters/${id}/issue`, payload)
}

export function uploadSignedDocument(id, formData) {
  return client.post(`/outgoing-letters/${id}/signed-document`, formData, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export function downloadSignedDocument(id) {
  return client.get(`/outgoing-letters/${id}/signed-file`, { responseType: 'blob' })
}

export function getFinalOutgoingDocument(id, download = false) {
  return client.get(`/outgoing-letters/${id}/final-document`, {
    params: download ? { download: 1 } : undefined,
    responseType: 'blob',
  })
}

export function getFinalOutgoingWordDocument(id) {
  return client.get(`/outgoing-letters/${id}/final-document/docx`, { responseType: 'blob' })
}

export function getOutgoingWordPreview(payload) {
  return client.post('/outgoing-letters/word-preview', payload, {
    responseType: 'blob',
    skipGlobalLoading: true,
  })
}

export function initiateSigning(id, payload) {
  return client.post(`/outgoing-letters/${id}/signing`, payload)
}

export function getLetterQr(id) {
  return client.get(`/outgoing-letters/${id}/qr`)
}

export function listMySignatures(params = {}) {
  return client.get('/my-signatures', { params })
}

export function signSignature(id) {
  return client.post(`/signatures/${id}/sign`)
}
