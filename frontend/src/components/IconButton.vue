<script setup>
defineProps({
  label: { type: String, required: true },
  variant: { type: String, default: 'ghost' },
  size: { type: String, default: 'md' },
  disabled: { type: Boolean, default: false },
  active: { type: Boolean, default: false },
})
</script>

<template>
  <button
    type="button"
    class="sev-icon-btn"
    :class="[`sev-icon-btn--${variant}`, `sev-icon-btn--${size}`, { 'is-active': active }]"
    :aria-label="label"
    :title="label"
    :disabled="disabled"
  >
    <slot />
  </button>
</template>

<style scoped>
.sev-icon-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 1px solid transparent;
  border-radius: var(--radius-md);
  cursor: pointer;
  flex-shrink: 0;
  transition: background var(--transition-fast), color var(--transition-fast),
    border-color var(--transition-fast);
}
.sev-icon-btn--md { width: 2.5rem; height: 2.5rem; }
.sev-icon-btn--sm { width: 2rem; height: 2rem; border-radius: var(--radius-sm); }
.sev-icon-btn :slotted(svg) { width: 1.125rem; height: 1.125rem; }
.sev-icon-btn--sm :slotted(svg) { width: 1rem; height: 1rem; }

.sev-icon-btn--ghost { background: transparent; color: var(--text-secondary); }
.sev-icon-btn--ghost:hover:not(:disabled) { background: var(--surface-muted); color: var(--text-primary); }
.sev-icon-btn--ghost.is-active { background: var(--primary-soft); color: var(--primary); }

.sev-icon-btn--outline { background: var(--surface); border-color: var(--border); color: var(--text-secondary); }
.sev-icon-btn--outline:hover:not(:disabled) { border-color: var(--text-muted); color: var(--text-primary); }

.sev-icon-btn:disabled { opacity: 0.5; cursor: not-allowed; }
</style>
