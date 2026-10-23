<script setup>
import AppSkeleton from './AppSkeleton.vue'

defineProps({
  label: { type: String, required: true },
  value: { type: [String, Number], default: '—' },
  hint: { type: String, default: '' },
  tone: { type: String, default: 'primary' },
  loading: { type: Boolean, default: false },
})
</script>

<template>
  <div class="sev-stat sev-card">
    <div class="sev-stat__icon" :class="`sev-stat__icon--${tone}`" aria-hidden="true">
      <slot name="icon" />
    </div>
    <div class="sev-stat__body">
      <p class="sev-stat__label">{{ label }}</p>
      <AppSkeleton v-if="loading" height="1.75rem" width="60%" />
      <p v-else class="sev-stat__value">{{ value }}</p>
      <p v-if="hint && !loading" class="sev-stat__hint">{{ hint }}</p>
    </div>
  </div>
</template>

<style scoped>
.sev-stat { display: flex; gap: var(--space-md); padding: var(--space-lg); align-items: flex-start; min-width: 0; box-shadow: var(--shadow-sm); }
.sev-stat__icon {
  display: inline-flex; align-items: center; justify-content: center;
  width: 2.75rem; height: 2.75rem; border-radius: var(--radius-lg); flex-shrink: 0;
}
.sev-stat__icon :slotted(svg) { width: 1.375rem; height: 1.375rem; }
.sev-stat__icon--primary { background: var(--primary-soft); color: var(--primary); }
.sev-stat__icon--success { background: var(--success-soft); color: var(--success); }
.sev-stat__icon--warning { background: var(--warning-soft); color: var(--warning); }
.sev-stat__icon--danger { background: var(--danger-soft); color: var(--danger); }
.sev-stat__icon--info { background: var(--info-soft); color: var(--info); }
.sev-stat__body { min-width: 0; flex: 1; }
.sev-stat__label { margin: 0; font-size: var(--text-sm); color: var(--text-secondary); }
.sev-stat__value { margin: 0.125rem 0 0; font-size: var(--text-2xl); font-weight: var(--font-bold); color: var(--text-primary); overflow-wrap: anywhere; }
.sev-stat__hint { margin: 0.25rem 0 0; font-size: var(--text-xs); color: var(--text-muted); }
</style>
