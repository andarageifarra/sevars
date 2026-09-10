<script setup>
defineProps({
  text: { type: String, required: true },
  position: { type: String, default: 'top' },
})
</script>

<template>
  <span class="sev-tooltip" :data-tooltip="text" :data-position="position" tabindex="0">
    <slot />
  </span>
</template>

<style scoped>
.sev-tooltip { position: relative; display: inline-flex; }
.sev-tooltip::after {
  content: attr(data-tooltip);
  position: absolute;
  z-index: 70;
  font-size: var(--text-xs);
  font-weight: var(--font-medium);
  color: #fff;
  background: var(--sidebar);
  border-radius: var(--radius-sm);
  padding: 0.375rem 0.625rem;
  white-space: nowrap;
  max-width: 16rem;
  white-space: normal;
  width: max-content;
  opacity: 0;
  pointer-events: none;
  transition: opacity var(--transition-fast);
}
.sev-tooltip:hover::after,
.sev-tooltip:focus-visible::after { opacity: 1; }
.sev-tooltip[data-position='top']::after {
  bottom: calc(100% + 0.375rem); left: 50%; transform: translateX(-50%);
}
.sev-tooltip[data-position='bottom']::after {
  top: calc(100% + 0.375rem); left: 50%; transform: translateX(-50%);
}
</style>
