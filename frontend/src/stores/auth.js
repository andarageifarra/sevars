import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { fetchMe, login as apiLogin, logout as apiLogout } from '@/api/auth'
import { getToken, setToken, setUnauthorizedHandler, toApiError } from '@/api/client'

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null)
  const token = ref(getToken())
  const loading = ref(false)
  const initialized = ref(false)

  const isAuthenticated = computed(() => user.value !== null && token.value !== null)
  const roleSlug = computed(() => user.value?.role?.slug ?? null)

  function hasRole(...slugs) {
    return slugs.includes(roleSlug.value)
  }

  function clearSession() {
    user.value = null
    token.value = null
    setToken(null)
  }

  async function login(email, password) {
    loading.value = true
    try {
      const { data } = await apiLogin({ email, password })
      token.value = data.data.token
      setToken(token.value)
      user.value = data.data.user
      return { ok: true }
    } catch (error) {
      return { ok: false, ...toApiError(error) }
    } finally {
      loading.value = false
    }
  }

  async function fetchUser() {
    if (!token.value) {
      user.value = null
      return null
    }
    try {
      const { data } = await fetchMe()
      user.value = data.data
      return user.value
    } catch (error) {
      // Only clear the session on auth errors; transient 500/network keeps the token.
      if ([401, 403].includes(toApiError(error).status)) clearSession()
      else user.value = null
      return null
    }
  }

  async function logout() {
    try {
      await apiLogout()
    } catch {
      /* token already invalid — still clear locally */
    }
    clearSession()
  }

  async function init() {
    if (initialized.value) return
    setUnauthorizedHandler(() => {
      clearSession()
      // Avoid staying on a protected page with stale data after 401.
      import('@/router').then(({ default: router }) => {
        if (router.currentRoute.value.meta?.requiresAuth) {
          router.push({ path: '/login', query: { next: router.currentRoute.value.fullPath } })
        }
      })
    })
    await fetchUser()
    initialized.value = true
  }

  return {
    user,
    token,
    loading,
    initialized,
    isAuthenticated,
    roleSlug,
    hasRole,
    login,
    logout,
    fetchUser,
    init,
    clearSession,
  }
})
