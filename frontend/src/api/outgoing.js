import client from './client'

export function listTemplates(params = {}) {
  return client.get('/letter-templates', { params })
}

export function getTemplate(id, config = {}) {
  return client.get(`/letter-templates/${id}`, config)
}

export function createTemplate(payload) {
  return client.post('/letter-templates', payload)
}

export function updateTemplate(id, payload) {
  return client.patch(`/letter-templates/${id}`, payload)
}

export function deleteTemplate(id) {
  return client.delete(`/letter-templates/${id}`)
}

export function listOutgoingLetters(params = {}) {
  return client.get('/outgoing-letters', { params })
}

export function getNextOutgoingNumbers(classificationCodeId, securityClassification = 'B') {
  return client.get('/outgoing-letters/next-numbers', { params: { classification_code_id: classificationCodeId, security_classification: securityClassification } })
}

export function getOutgoingLetter(id) {
  return client.get(`/outgoing-letters/${id}`)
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
  return client.post('/outgoing-letters/word-preview', payload, { responseType: 'blob' })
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
