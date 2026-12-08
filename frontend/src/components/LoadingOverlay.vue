<script setup>
import { ref } from 'vue'

defineProps({
  message: { type: String, default: 'Tunggu sebentar yahhh' },
})

const videoFailed = ref(false)
</script>

<template>
  <div
    class="sev-api-loading"
    :class="{ 'sev-api-loading--fallback': videoFailed }"
    role="status"
    aria-live="polite"
  >
    <div class="sev-api-loading__panel">
      <video
        v-if="!videoFailed"
        class="sev-api-loading__animation"
        autoplay
        loop
        muted
        playsinline
        preload="auto"
        aria-hidden="true"
        @error="videoFailed = true"
      >
        <source src="/data-loading.webm" type="video/webm" />
      </video>
      <span class="sev-api-loading__spinner" aria-hidden="true" />
      <span class="sev-api-loading__label">{{ message }}</span>
    </div>
  </div>
</template>

<style scoped>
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
  min-width: 0;
  flex-direction: row;
  align-items: center;
  gap: 0.75rem;
  padding: 0.875rem 1.25rem;
  border: 1px solid var(--border);
  border-radius: var(--radius-doc);
  background: var(--surface);
  box-shadow: var(--shadow-lg);
  color: var(--text-secondary);
  font-size: var(--text-base);
}
.sev-api-loading__animation {
  display: block;
  width: 4rem;
  height: 4rem;
  object-fit: contain;
}
.sev-api-loading__label { white-space: nowrap; }
.sev-api-loading__spinner {
  display: none;
  width: 1.75rem;
  height: 1.75rem;
  border: 3px solid var(--border);
  border-top-color: var(--primary);
  border-radius: 50%;
  animation: sev-api-spin 0.8s linear infinite;
}
.sev-api-loading--fallback .sev-api-loading__spinner { display: block; }
@keyframes sev-api-spin {
  to { transform: rotate(360deg); }
}
@media (prefers-reduced-motion: reduce) {
  .sev-api-loading__animation { display: none; }
  .sev-api-loading__spinner {
    display: block;
    animation: none;
  }
}
</style>
