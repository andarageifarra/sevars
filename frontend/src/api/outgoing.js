import client from './client'

export function listTemplates(params = {}) {
  return client.get('/letter-templates', { params })
}

export function getTemplate(id) {
  return client.get(`/letter-templates/${id}`)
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

export function getOutgoingLetter(id) {
  return client.get(`/outgoing-letters/${id}`)
}

export function createOutgoingLetter(payload) {
  return client.post('/outgoing-letters', payload)
}

export function updateOutgoingLetter(id, payload) {
  return client.patch(`/outgoing-letters/${id}`, payload)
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

export function approveOutgoingLetter(id, payload = {}) {
  return client.post(`/outgoing-letters/${id}/approve`, payload)
}

export function rejectOutgoingLetter(id, payload) {
  return client.post(`/outgoing-letters/${id}/reject`, payload)
}

export function issueOutgoingLetter(id, payload) {
  return client.post(`/outgoing-letters/${id}/issue`, payload)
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
