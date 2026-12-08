<script setup>
import { computed } from 'vue'
import { isApiLoading as apiLoading } from '@/api/client'
import LoadingOverlay from '@/components/LoadingOverlay.vue'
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
      <LoadingOverlay v-if="isApiLoading" />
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
  padding: 1rem clamp(1rem, 2.4vw, 2rem) 1.5rem;
}
.sev-shell__inner {
  width: 100%;
  max-width: var(--content-wide-width);
  margin: 0 auto;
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
@media (max-width: 767px) {
  .sev-shell__content {
    padding: 0.75rem 0.75rem calc(1rem + env(safe-area-inset-bottom));
  }
}
</style>
