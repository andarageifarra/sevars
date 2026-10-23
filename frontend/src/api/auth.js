import client from './client'

export function login(payload) {
  return client.post('/login', payload)
}

export function register(payload) {
  return client.post('/register', payload, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export function fetchMe() {
  return client.get('/me')
}

export function logout() {
  return client.post('/logout')
}
