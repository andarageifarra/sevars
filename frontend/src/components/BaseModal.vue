<script setup>
import { X } from 'lucide-vue-next'
import { onBeforeUnmount, watch } from 'vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  size: { type: String, default: 'md' },
  persistent: { type: Boolean, default: false },
  showClose: { type: Boolean, default: true },
})

const emit = defineEmits(['close'])

function onKeydown(event) {
  if (event.key === 'Escape' && props.open && !props.persistent) emit('close')
}

function onBackdrop() {
  if (!props.persistent) emit('close')
}

watch(
  () => props.open,
  (value) => {
    if (value) {
      document.addEventListener('keydown', onKeydown)
      document.body.style.overflow = 'hidden'
    } else {
      document.removeEventListener('keydown', onKeydown)
      document.body.style.overflow = ''
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  document.removeEventListener('keydown', onKeydown)
  document.body.style.overflow = ''
})
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="sev-modal-backdrop" @mousedown.self="onBackdrop">
      <div
        class="sev-modal"
        :class="`sev-modal--${size}`"
        role="dialog"
        aria-modal="true"
        :aria-label="title || 'Dialog'"
      >
        <div class="sev-modal__header">
          <div class="sev-modal__head-text">
            <p class="sev-modal__kicker">SEVARS · Dokumen</p>
            <h2 class="sev-modal__title"><slot name="title">{{ title }}</slot></h2>
          </div>
          <button v-if="showClose" type="button" class="sev-modal__close" aria-label="Tutup dialog" @click="$emit('close')">
            <X aria-hidden="true" />
          </button>
        </div>
        <div class="sev-modal__body">
          <slot />
        </div>
        <div v-if="$slots.footer" class="sev-modal__footer">
          <slot name="footer" />
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.sev-modal-backdrop {
  position: fixed; inset: 0; z-index: 60;
  background: rgb(7 15 29 / 0.62);
  display: flex; align-items: center; justify-content: center;
  padding: var(--space-md);
}
.sev-modal {
  background: var(--surface);
  border: 1px solid var(--border);
  border-top: 3px solid var(--ink);
  border-radius: var(--radius-doc);
  box-shadow: var(--shadow-lg);
  width: 100%;
  max-height: calc(100svh - 2rem);
  display: flex; flex-direction: column;
  overflow: hidden;
}
.sev-modal--sm { max-width: 26rem; }
.sev-modal--md { max-width: 38rem; }
.sev-modal--lg { max-width: 54rem; }
.sev-modal__header {
  display: flex; align-items: flex-start; justify-content: space-between;
  gap: var(--space-sm);
  padding: var(--space-sm) var(--space-md);
  border-bottom: 2px solid var(--ink);
  background: var(--paper-muted);
}
.sev-modal__kicker {
  margin: 0;
  font-size: 0.625rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--accent-strong);
}
.sev-modal__title {
  margin: 0;
  font-size: var(--text-base); font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-tight);
  color: var(--text-primary);
}
.sev-modal__close {
  display: inline-flex; align-items: center; justify-content: center;
  width: 2rem; height: 2rem; flex-shrink: 0;
  border: 1px solid var(--border); border-radius: var(--radius-doc);
  background: var(--surface); color: var(--text-secondary); cursor: pointer;
}
.sev-modal__close:hover { border-color: var(--ink); color: var(--ink); }
.sev-modal__close svg { width: 1rem; height: 1rem; }
.sev-modal__body { padding: var(--space-md); overflow-y: auto; }
.sev-modal__footer {
  display: flex; justify-content: flex-end; gap: 0.375rem; flex-wrap: wrap;
  padding: var(--space-sm) var(--space-md);
  border-top: 1px solid var(--divider);
  background: var(--surface-muted);
}

@media (max-width: 480px) {
  .sev-modal-backdrop { padding: 0; align-items: stretch; }
  .sev-modal { min-height: 100svh; max-height: 100svh; padding-bottom: env(safe-area-inset-bottom); }
  .sev-modal--md, .sev-modal--lg { border-radius: 0; }
  .sev-modal__footer { justify-content: stretch; }
  .sev-modal__footer > * { flex: 1 1 0; min-width: 0; }
}
</style>
