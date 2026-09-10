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
