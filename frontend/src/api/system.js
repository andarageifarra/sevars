import client from './client'

export function listActivityLogs(params = {}) {
  return client.get('/activity-logs', { params })
}

export function listActivityActions() {
  return client.get('/activity-logs/actions')
}

export function listBackups() {
  return client.get('/backups')
}

export function createBackup() {
  return client.post('/backups')
}

export function downloadBackup(filename) {
  return client.get(`/backups/${filename}`, { responseType: 'blob' })
}

export function deleteBackup(filename) {
  return client.delete(`/backups/${filename}`)
}
