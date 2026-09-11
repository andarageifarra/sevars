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
  return client.post('/users', payload)
}

export function updateUser(id, payload) {
  return client.patch(`/users/${id}`, payload)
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
