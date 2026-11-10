import client from './client'

export function listLetters(params = {}) {
  return client.get('/incoming-letters', { params })
}

export function getNextIncomingAgenda() {
  return client.get('/incoming-letters/next-agenda')
}

export function getLetter(id) {
  return client.get(`/incoming-letters/${id}`)
}

export function verifyIncomingLetter(id) {
  return client.post(`/incoming-letters/${id}/verify`)
}

export function createLetter(formData) {
  return client.post('/incoming-letters', formData, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export function updateLetter(id, formData) {
  // Laravel: spoof PATCH for multipart requests.
  formData.append('_method', 'PATCH')
  return client.post(`/incoming-letters/${id}`, formData, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export function deleteLetter(id) {
  return client.delete(`/incoming-letters/${id}`)
}

export function downloadLetterFile(id) {
  return client.get(`/incoming-letters/${id}/file`, { responseType: 'blob' })
}

export function listDispositions(letterId) {
  return client.get(`/incoming-letters/${letterId}/dispositions`)
}

export function getDisposition(id) {
  return client.get(`/dispositions/${id}`)
}

export function listAssignedDispositions() {
  return client.get('/dispositions/assigned')
}

export function listDispositionsForForwarding() {
  return client.get('/dispositions/for-forwarding')
}

export function createDisposition(letterId, payload) {
  return client.post(`/incoming-letters/${letterId}/dispositions`, payload)
}

export function updateDisposition(id, payload) {
  return client.patch(`/dispositions/${id}`, payload)
}

export function respondDisposition(id, payload) {
  return client.patch(`/dispositions/${id}/respond`, payload)
}

export function forwardDisposition(id) {
  return client.post(`/dispositions/${id}/forward`)
}

export function deleteDisposition(id) {
  return client.delete(`/dispositions/${id}`)
}

export function listRecipients() {
  return client.get('/recipients')
}
