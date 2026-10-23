import client from './client'

export function listNotifications(params = {}) {
  return client.get('/notifications', { params })
}

export function markNotificationRead(id) {
  return client.patch(`/notifications/${id}/read`)
}

export function markAllNotificationsRead() {
  return client.post('/notifications/read-all')
}
