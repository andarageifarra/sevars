<script setup>
import { computed } from 'vue'
import { isApiLoading as apiLoading } from '@/api/client'
import { RouterView } from 'vue-router'
import SignaturePadModal from '@/components/SignaturePadModal.vue'
import { useAuthStore } from '@/stores/auth'
import AppTopbar from './AppTopbar.vue'

const isApiLoading = computed(() => apiLoading.value)
const auth = useAuthStore()
const signatureRequired = computed(() => auth.isAuthenticated
  && auth.hasRole('kepala_sekolah')
  && !auth.user?.signature_image_url)
</script>

<template>
  <div class="sev-shell">
    <AppTopbar />
    <SignaturePadModal :open="signatureRequired" required />
    <Transition name="sev-api-loading">
      <div v-if="isApiLoading" class="sev-api-loading" role="status" aria-live="polite">
        <div class="sev-api-loading__panel">
          <span class="sev-api-loading__spinner" aria-hidden="true" />
          <span>Memuat data...</span>
        </div>
      </div>
    </Transition>
    <main class="sev-shell__content" id="main-content">
      <div class="sev-shell__inner">
        <RouterView />
      </div>
    </main>
  </div>
</template>

<style scoped>
.sev-shell {
  min-height: 100svh;
  background: var(--workspace-background);
}
.sev-shell__content {
  width: 100%;
  min-width: 0;
  padding: 1.5rem clamp(1rem, 2.4vw, 2rem) 2.5rem;
}
.sev-shell__inner {
  width: 100%;
  max-width: var(--content-wide-width);
  margin: 0 auto;
}
.sev-api-loading {
  position: fixed;
  inset: 0;
  z-index: 80;
  display: grid;
  place-items: center;
  background: rgb(18 32 54 / 0.08);
  pointer-events: none;
}
.sev-api-loading__panel {
  display: flex;
  min-width: 10rem;
  flex-direction: column;
  align-items: center;
  gap: 0.75rem;
  padding: 1.25rem 1.5rem;
  border: 1px solid var(--border);
  border-radius: var(--radius-doc);
  background: var(--surface);
  box-shadow: var(--shadow-lg);
  color: var(--text-secondary);
  font-size: var(--text-base);
}
.sev-api-loading__spinner {
  width: 1.75rem;
  height: 1.75rem;
  border: 3px solid var(--border);
  border-top-color: var(--primary);
  border-radius: 50%;
  animation: sev-api-spin 0.8s linear infinite;
}
.sev-api-loading-enter-active,
.sev-api-loading-leave-active {
  transition: opacity 0.16s ease, transform 0.16s ease;
}
.sev-api-loading-enter-from,
.sev-api-loading-leave-to {
  opacity: 0;
  transform: translateY(0.25rem);
}
@keyframes sev-api-spin {
  to { transform: rotate(360deg); }
}
@media (max-width: 767px) {
  .sev-shell__content {
    padding: 1rem 0.75rem calc(1.5rem + env(safe-area-inset-bottom));
  }
}
@media (prefers-reduced-motion: reduce) {
  .sev-api-loading__spinner {
    animation-duration: 0.8s !important;
  }
}
</style>
