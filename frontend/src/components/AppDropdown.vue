<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'

defineProps({
  align: { type: String, default: 'right' },
  label: { type: String, default: 'Menu' },
})

const open = ref(false)
const root = ref(null)

function toggle() {
  open.value = !open.value
}

function close() {
  open.value = false
}

function onDocumentClick(event) {
  if (root.value && !root.value.contains(event.target)) close()
}

function onKeydown(event) {
  if (event.key === 'Escape') close()
}

function bind() {
  document.addEventListener('click', onDocumentClick)
  document.addEventListener('keydown', onKeydown)
}

function unbind() {
  document.removeEventListener('click', onDocumentClick)
  document.removeEventListener('keydown', onKeydown)
}

watch(open, (value) => (value ? bind() : unbind()))
onBeforeUnmount(unbind)

defineExpose({ close })
</script>

<template>
  <div ref="root" class="sev-dropdown">
    <slot name="trigger" :open="open" :toggle="toggle" :close="close">
      <button type="button" class="sev-dropdown__fallback" :aria-expanded="open" @click="toggle">
        {{ label }}
      </button>
    </slot>
    <div
      v-if="open"
      class="sev-dropdown__menu"
      :class="`sev-dropdown__menu--${align}`"
      role="menu"
    >
      <slot :close="close" />
    </div>
  </div>
</template>

<style scoped>
.sev-dropdown { position: relative; display: inline-flex; }
.sev-dropdown__fallback {
  font: inherit; background: var(--surface); border: 1px solid var(--border);
  border-radius: var(--radius-md); padding: 0.5rem 0.75rem; cursor: pointer;
  color: var(--text-primary);
}
.sev-dropdown__menu {
  position: absolute; top: calc(100% + 0.375rem); z-index: 50;
  min-width: 12rem; max-width: calc(100vw - 2rem);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-lg);
  padding: var(--space-xs);
  display: flex; flex-direction: column;
}
.sev-dropdown__menu--right { right: 0; }
.sev-dropdown__menu--left { left: 0; }
.sev-dropdown__menu :slotted(button),
.sev-dropdown__menu :slotted(a) {
  display: flex; align-items: center; gap: var(--space-sm);
  width: 100%; text-align: left;
  font-size: var(--text-sm); color: var(--text-primary);
  background: transparent; border: 0; border-radius: var(--radius-sm);
  padding: 0.5625rem 0.75rem; cursor: pointer; text-decoration: none;
  min-height: 2.5rem;
}
.sev-dropdown__menu :slotted(button:hover),
.sev-dropdown__menu :slotted(a:hover) { background: var(--surface-muted); }
.sev-dropdown__menu :slotted(svg) { width: 1rem; height: 1rem; color: var(--text-muted); }
</style>
