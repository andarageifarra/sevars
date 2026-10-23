<script setup>
import { computed } from 'vue'

const props = defineProps({
  tone: { type: String, default: 'neutral' },
  label: { type: String, default: '' },
  dot: { type: Boolean, default: false },
})

const toneClass = computed(() => {
  const allowed = ['neutral', 'success', 'warning', 'danger', 'info', 'primary']
  return `sev-badge--${allowed.includes(props.tone) ? props.tone : 'neutral'}`
})
</script>

<template>
  <span class="sev-badge" :class="toneClass">
    <span v-if="dot" class="sev-badge__dot" aria-hidden="true" />
    <slot>{{ label }}</slot>
  </span>
</template>

<style scoped>
.sev-badge {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  font-size: 0.625rem;
  font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra);
  text-transform: uppercase;
  line-height: 1;
  padding: 0.375rem 0.625rem;
  border-radius: var(--radius-doc);
  border: 1px solid transparent;
  border-left-width: 3px;
  white-space: nowrap;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
}
.sev-badge__dot { width: 0.375rem; height: 0.375rem; border-radius: 50%; background: currentColor; }
.sev-badge--neutral { background: var(--surface-muted); color: var(--text-secondary); border-color: var(--border); border-left-color: var(--rule-strong); }
.sev-badge--primary { background: var(--primary-soft); color: var(--primary-active); border-color: var(--primary-border); border-left-color: var(--primary); }
.sev-badge--success { background: var(--success-soft); color: var(--success); border-color: var(--success-border); border-left-color: var(--success); }
.sev-badge--warning { background: var(--warning-soft); color: var(--warning); border-color: var(--warning-border); border-left-color: var(--warning); }
.sev-badge--danger { background: var(--danger-soft); color: var(--danger); border-color: var(--danger-border); border-left-color: var(--danger); }
.sev-badge--info { background: var(--info-soft); color: var(--info); border-color: var(--info-border); border-left-color: var(--info); }
</style>
