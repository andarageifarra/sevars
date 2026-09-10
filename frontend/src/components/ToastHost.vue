<script setup>
import { AlertTriangle, CheckCircle2, Info, X, XCircle } from 'lucide-vue-next'
import { useToastStore } from '@/stores/toast'

const toast = useToastStore()

const icons = {
  success: CheckCircle2,
  error: XCircle,
  warning: AlertTriangle,
  info: Info,
}
</script>

<template>
  <div class="sev-toasts" aria-live="polite" aria-atomic="false">
    <div
      v-for="t in toast.toasts"
      :key="t.id"
      class="sev-toast"
      :class="`sev-toast--${t.type}`"
      role="status"
    >
      <component :is="icons[t.type] || Info" class="sev-toast__icon" aria-hidden="true" />
      <p class="sev-toast__message">{{ t.message }}</p>
      <button type="button" class="sev-toast__close" aria-label="Tutup notifikasi" @click="toast.dismiss(t.id)">
        <X aria-hidden="true" />
      </button>
    </div>
  </div>
</template>

<style scoped>
.sev-toasts {
  position: fixed; z-index: 80;
  right: var(--space-lg); bottom: var(--space-lg);
  display: flex; flex-direction: column; gap: var(--space-sm);
  max-width: min(24rem, calc(100vw - 2rem));
}
.sev-toast {
  display: flex; align-items: flex-start; gap: var(--space-sm);
  background: var(--surface);
  border: 1px solid var(--border);
  border-left: 3px solid var(--info);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-lg);
  padding: var(--space-sm) var(--space-md);
}
.sev-toast--success { border-left-color: var(--success); }
.sev-toast--error { border-left-color: var(--danger); }
.sev-toast--warning { border-left-color: var(--warning); }
.sev-toast--info { border-left-color: var(--info); }
.sev-toast__icon { width: 1.125rem; height: 1.125rem; flex-shrink: 0; margin-top: 0.125rem; }
.sev-toast--success .sev-toast__icon { color: var(--success); }
.sev-toast--error .sev-toast__icon { color: var(--danger); }
.sev-toast--warning .sev-toast__icon { color: var(--warning); }
.sev-toast--info .sev-toast__icon { color: var(--info); }
.sev-toast__message { margin: 0; font-size: var(--text-sm); color: var(--text-primary); flex: 1; min-width: 0; }
.sev-toast__close {
  display: inline-flex; border: 0; background: transparent;
  color: var(--text-muted); cursor: pointer; padding: 0.125rem; border-radius: var(--radius-sm);
}
.sev-toast__close:hover { color: var(--text-primary); }
.sev-toast__close svg { width: 1rem; height: 1rem; }
@media (max-width: 480px) {
  .sev-toasts { left: var(--space-md); right: var(--space-md); bottom: var(--space-md); max-width: none; }
}
</style>
