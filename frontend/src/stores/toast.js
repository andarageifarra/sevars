import { defineStore } from 'pinia'
import { ref } from 'vue'

let nextId = 1

export const useToastStore = defineStore('toast', () => {
  const toasts = ref([])

  function push(message, type = 'info', duration = 4000) {
    const id = nextId++
    toasts.value.push({ id, message, type })
    if (duration > 0) {
      setTimeout(() => dismiss(id), duration)
    }
    return id
  }

  function dismiss(id) {
    toasts.value = toasts.value.filter((t) => t.id !== id)
  }

  const success = (message, duration) => push(message, 'success', duration)
  const error = (message, duration) => push(message, 'error', duration)
  const warning = (message, duration) => push(message, 'warning', duration)
  const info = (message, duration) => push(message, 'info', duration)

  return { toasts, push, dismiss, success, error, warning, info }
})
