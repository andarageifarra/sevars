<script setup>
import { Inbox } from 'lucide-vue-next'

defineProps({
  title: { type: String, default: 'Belum ada data' },
  description: { type: String, default: '' },
})
</script>

<template>
  <div class="sev-empty">
    <div class="sev-empty__rule" aria-hidden="true" />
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
  text-align: center; gap: var(--space-xs);
  padding: var(--space-lg) var(--space-md);
}
.sev-empty__rule {
  width: 2.5rem;
  border-top: 3px solid var(--accent-tick);
}
.sev-empty__icon {
  display: inline-flex; align-items: center; justify-content: center;
  width: 2.5rem; height: 2.5rem;
  border-radius: var(--radius-doc);
  background: var(--ink);
  color: var(--accent-tick);
  border: 1px solid var(--ink);
  margin-top: var(--space-xs);
}
.sev-empty__icon :slotted(svg) { width: 1.25rem; height: 1.25rem; }
.sev-empty__title {
  margin: var(--space-xs) 0 0;
  font-size: var(--text-base); font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-tight);
  color: var(--text-primary);
}
.sev-empty__desc { margin: 0; font-size: var(--text-sm); color: var(--text-secondary); max-width: 28rem; line-height: var(--leading-normal); }
.sev-empty__action { margin-top: var(--space-xs); }
</style>
