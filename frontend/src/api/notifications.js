import client from './client'

export function listNotifications(params = {}, config = {}) {
  return client.get('/notifications', { ...config, params })
}

export function markNotificationRead(id) {
  return client.patch(`/notifications/${id}/read`)
}

export function markAllNotificationsRead() {
  return client.post('/notifications/read-all')
}
