import axios from 'axios'

const TOKEN_KEY = 'sevars_token'

export function getToken() {
  try {
    return localStorage.getItem(TOKEN_KEY)
  } catch {
    return null
  }
}

export function setToken(token) {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token)
    else localStorage.removeItem(TOKEN_KEY)
  } catch {
    /* storage unavailable — session-only */
  }
}

const FALLBACK_BASE_URL = 'http://localhost:8000/api/v1'

if (!import.meta.env.VITE_API_BASE_URL) {
  console.warn('[SEVARS] VITE_API_BASE_URL missing, falling back to localhost.')
}

const client = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL ?? FALLBACK_BASE_URL,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
  timeout: 15000,
})

client.interceptors.request.use((config) => {
  const token = getToken()
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

let onUnauthorized = null

export function setUnauthorizedHandler(handler) {
  onUnauthorized = handler
}

client.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401 && typeof onUnauthorized === 'function') {
      onUnauthorized()
    }
    return Promise.reject(error)
  },
)

/**
 * Normalize API errors into a readable message + field map.
 */
export function toApiError(error) {
  const data = error?.response?.data
  return {
    status: error?.response?.status ?? 0,
    message: data?.message ?? 'Terjadi kesalahan. Silakan coba lagi.',
    errors: data?.errors ?? {},
    data: data?.data ?? null,
  }
}

export default client
