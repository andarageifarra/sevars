import client from './client'

export function listCategories(params = {}) {
  return client.get('/categories', { params })
}

export function createCategory(payload) {
  return client.post('/categories', payload)
}

export function updateCategory(id, payload) {
  return client.patch(`/categories/${id}`, payload)
}

export function deleteCategory(id) {
  return client.delete(`/categories/${id}`)
}

export function listClassifications(params = {}) {
  return client.get('/classification-codes', { params })
}

export async function listAllClassifications(params = {}) {
  const classifications = []
  let page = 1
  let lastPage = 1

  do {
    const { data } = await listClassifications({ ...params, page, per_page: 100 })
    classifications.push(...(data.data ?? []))
    lastPage = data.meta?.last_page ?? 1
    page += 1
  } while (page <= lastPage)

  return classifications
}

export function createClassification(payload) {
  return client.post('/classification-codes', payload)
}

export function updateClassification(id, payload) {
  return client.patch(`/classification-codes/${id}`, payload)
}

export function deleteClassification(id) {
  return client.delete(`/classification-codes/${id}`)
}

export function listRetentions(params = {}) {
  return client.get('/retentions', { params })
}

export function createRetention(payload) {
  return client.post('/retentions', payload)
}

export function updateRetention(id, payload) {
  return client.patch(`/retentions/${id}`, payload)
}

export function deleteRetention(id) {
  return client.delete(`/retentions/${id}`)
}

export function listArchives(params = {}) {
  return client.get('/archives', { params })
}

export function getArchive(id) {
  return client.get(`/archives/${id}`)
}

export function archiveIncomingLetter(id, payload = {}) {
  return client.post(`/incoming-letters/${id}/archive`, payload)
}

export function archiveOutgoingLetter(id, payload = {}) {
  return client.post(`/outgoing-letters/${id}/archive`, payload)
}
