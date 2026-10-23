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
  border-radius: var(--radius-doc);
  cursor: pointer;
  flex-shrink: 0;
  transition: background var(--transition-fast), color var(--transition-fast),
    border-color var(--transition-fast);
}
.sev-icon-btn--md { width: 2.5rem; height: 2.5rem; }
.sev-icon-btn--sm { width: 2rem; height: 2rem; }
.sev-icon-btn :slotted(svg) { width: 1.125rem; height: 1.125rem; }
.sev-icon-btn--sm :slotted(svg) { width: 1rem; height: 1rem; }

.sev-icon-btn--ghost { background: transparent; color: var(--text-secondary); }
.sev-icon-btn--ghost:hover:not(:disabled) { background: var(--surface-muted); color: var(--ink); border-color: var(--border); }
.sev-icon-btn--ghost.is-active { background: var(--ink); color: var(--accent-tick); }

.sev-icon-btn--outline { background: var(--surface); border-color: var(--rule-strong); color: var(--text-secondary); }
.sev-icon-btn--outline:hover:not(:disabled) { border-color: var(--ink); color: var(--ink); }

.sev-icon-btn:disabled { opacity: 0.5; cursor: not-allowed; }
</style>
