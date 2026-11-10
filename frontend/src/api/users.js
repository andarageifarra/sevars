import client from './client'

export function listUsers(params = {}) {
  return client.get('/users', { params })
}

export function approveUser(id) {
  return client.patch(`/users/${id}/approve`)
}

export function rejectUser(id) {
  return client.patch(`/users/${id}/reject`)
}

export function createUser(payload) {
  return client.post('/users', payload, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export function updateUser(id, payload) {
  return client.patch(`/users/${id}`, payload)
}

export function uploadProfilePhoto(id, photo) {
  const form = new FormData()
  form.append('photo', photo)
  return client.post(`/users/${id}/profile-photo`, form, { headers: { 'Content-Type': 'multipart/form-data' } })
}

export function uploadSignatureImage(id, signatureImage) {
  const form = new FormData()
  form.append('signature_image', signatureImage)
  return client.post(`/users/${id}/signature-image`, form, { headers: { 'Content-Type': 'multipart/form-data' } })
}

export function saveSignatureData(id, signatureData) {
  return client.post(`/users/${id}/signature-image`, { signature_data: signatureData })
}

export function deleteProfilePhoto(id) {
  return client.delete(`/users/${id}/profile-photo`)
}

export function deleteUser(id) {
  return client.delete(`/users/${id}`)
}

export function suspendUser(id) {
  return client.patch(`/users/${id}/suspend`)
}

export function reactivateUser(id) {
  return client.patch(`/users/${id}/reactivate`)
}

export function listRoles() {
  return client.get('/roles')
}
