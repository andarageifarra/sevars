<script setup>
import { X } from 'lucide-vue-next'
import { onBeforeUnmount, watch } from 'vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  size: { type: String, default: 'md' },
  persistent: { type: Boolean, default: false },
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
          <h2 class="sev-card-title"><slot name="title">{{ title }}</slot></h2>
          <button type="button" class="sev-modal__close" aria-label="Tutup dialog" @click="$emit('close')">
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
  background: rgb(15 23 42 / 0.5);
  display: flex; align-items: center; justify-content: center;
  padding: var(--space-md);
}
.sev-modal {
  background: var(--surface);
  border-radius: var(--radius-xl);
  box-shadow: var(--shadow-lg);
  width: 100%;
  max-height: calc(100svh - 2rem);
  display: flex; flex-direction: column;
  overflow: hidden;
}
.sev-modal--sm { max-width: 26rem; }
.sev-modal--md { max-width: 36rem; }
.sev-modal--lg { max-width: 52rem; }
.sev-modal__header {
  display: flex; align-items: center; justify-content: space-between;
  gap: var(--space-md);
  padding: var(--space-lg);
  border-bottom: 1px solid var(--divider);
}
.sev-modal__close {
  display: inline-flex; align-items: center; justify-content: center;
  width: 2.25rem; height: 2.25rem; flex-shrink: 0;
  border: 0; border-radius: var(--radius-md);
  background: transparent; color: var(--text-secondary); cursor: pointer;
}
.sev-modal__close:hover { background: var(--surface-muted); color: var(--text-primary); }
.sev-modal__close svg { width: 1.125rem; height: 1.125rem; }
.sev-modal__body { padding: var(--space-lg); overflow-y: auto; }
.sev-modal__footer {
  display: flex; justify-content: flex-end; gap: var(--space-sm); flex-wrap: wrap;
  padding: var(--space-md) var(--space-lg);
  border-top: 1px solid var(--divider);
  background: var(--surface-muted);
}

@media (max-width: 480px) {
  .sev-modal-backdrop { padding: 0; align-items: stretch; }
  .sev-modal--md, .sev-modal--lg { border-radius: 0; max-height: 100svh; }
  .sev-modal__footer > * { flex: 1 1 100%; }
}
</style>
