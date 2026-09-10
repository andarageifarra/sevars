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
    } catch {
      clearSession()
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
    setUnauthorizedHandler(() => clearSession())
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
