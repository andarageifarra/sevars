import client from './client'

export function getSummary() {
  return client.get('/reports/summary')
}

export function getMonthly(months = 6) {
  return client.get('/reports/monthly', { params: { months } })
}

export function getMonthDetails(month, type, page = 1) {
  return client.get('/reports/month-details', { params: { month, type, page, per_page: 20 } })
}

export function exportIncoming(params = {}) {
  return client.get('/exports/incoming-letters', { params, responseType: 'blob' })
}

export function exportOutgoing(params = {}) {
  return client.get('/exports/outgoing-letters', { params, responseType: 'blob' })
}
