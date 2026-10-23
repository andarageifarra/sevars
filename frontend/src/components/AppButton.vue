<script setup>
import { computed } from 'vue'
import { Loader2 } from 'lucide-vue-next'

const props = defineProps({
  variant: { type: String, default: 'primary' },
  size: { type: String, default: 'md' },
  loading: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  block: { type: Boolean, default: false },
  type: { type: String, default: 'button' },
  to: { type: [String, Object], default: null },
})

const tag = computed(() => (props.to ? 'router-link' : 'button'))
</script>

<template>
  <component
    :is="tag"
    :to="to"
    :type="to ? undefined : type"
    class="sev-btn"
    :class="[`sev-btn--${variant}`, `sev-btn--${size}`, { 'sev-btn--block': block }]"
    :disabled="!to && (disabled || loading)"
    :aria-busy="loading || undefined"
  >
    <Loader2 v-if="loading" class="sev-btn__spinner" aria-hidden="true" />
    <slot />
  </component>
</template>

<style scoped>
.sev-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: var(--space-sm);
  font-family: var(--font-sans);
  font-weight: var(--font-bold);
  font-size: var(--text-sm);
  letter-spacing: 0.01em;
  border: 1px solid transparent;
  border-radius: var(--radius-doc);
  cursor: pointer;
  transition: background var(--transition-fast), border-color var(--transition-fast),
    color var(--transition-fast), box-shadow var(--transition-fast), transform var(--transition-fast);
  white-space: nowrap;
  position: relative;
}

.sev-btn--sm { font-size: var(--text-xs); font-weight: var(--font-bold); letter-spacing: 0.04em; text-transform: uppercase; padding: 0.4375rem 0.75rem; min-height: 2rem; }
.sev-btn--md { font-size: var(--text-sm); padding: 0.5rem 1rem; min-height: 2.375rem; }
.sev-btn--lg { font-size: var(--text-base); padding: 0.625rem 1.5rem; min-height: 2.625rem; }

.sev-btn--primary {
  background: var(--ink);
  color: #fff;
  border-top: 2px solid var(--accent-tick);
}
.sev-btn--primary:hover:not(:disabled) { background: var(--primary-active); border-top-color: var(--accent-tick); }
.sev-btn--primary:active:not(:disabled) { background: var(--navy-soft); transform: translateY(1px); }

.sev-btn--secondary {
  background: var(--surface);
  color: var(--text-primary);
  border-color: var(--rule-strong);
}
.sev-btn--secondary:hover:not(:disabled) { background: var(--surface-muted); border-color: var(--ink); }

.sev-btn--ghost {
  background: transparent;
  color: var(--primary-active);
  border-color: transparent;
  font-weight: var(--font-semibold);
}
.sev-btn--ghost:hover:not(:disabled) { background: var(--primary-soft); border-color: var(--primary-border); }

.sev-btn--danger { background: var(--danger); color: #fff; }
.sev-btn--danger:hover:not(:disabled) { filter: brightness(0.93); }

.sev-btn:disabled { opacity: 0.55; cursor: not-allowed; }
.sev-btn--block { width: 100%; }

.sev-btn__spinner { width: 1em; height: 1em; animation: sev-spin 1s linear infinite; }
@keyframes sev-spin { to { transform: rotate(360deg); } }

/* router-link should not look like a link */
a.sev-btn { text-decoration: none; }
a.sev-btn:hover { text-decoration: none; }

@media (max-width: 480px) {
  .sev-btn--md { min-height: 2.75rem; }
}
</style>
