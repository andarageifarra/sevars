<script setup>
import { Inbox } from 'lucide-vue-next'

defineProps({
  title: { type: String, default: 'Belum ada data' },
  description: { type: String, default: '' },
})
</script>

<template>
  <div class="sev-empty">
    <div class="sev-empty__icon" aria-hidden="true">
      <slot name="icon"><Inbox /></slot>
    </div>
    <h3 class="sev-empty__title">{{ title }}</h3>
    <p v-if="description" class="sev-empty__desc">{{ description }}</p>
    <div v-if="$slots.action" class="sev-empty__action">
      <slot name="action" />
    </div>
  </div>
</template>

<style scoped>
.sev-empty {
  display: flex; flex-direction: column; align-items: center;
  text-align: center; gap: var(--space-sm);
  padding: var(--space-2xl) var(--space-lg);
}
.sev-empty__icon {
  display: inline-flex; align-items: center; justify-content: center;
  width: 3.5rem; height: 3.5rem;
  border-radius: var(--radius-xl);
  background: var(--surface-muted);
  color: var(--text-muted);
  border: 1px solid var(--border);
}
.sev-empty__icon :slotted(svg) { width: 1.5rem; height: 1.5rem; }
.sev-empty__title { margin: 0; font-size: var(--text-base); font-weight: var(--font-semibold); color: var(--text-primary); }
.sev-empty__desc { margin: 0; font-size: var(--text-sm); color: var(--text-muted); max-width: 28rem; }
.sev-empty__action { margin-top: var(--space-sm); }
</style>
