<script setup>
defineProps({
  modelValue: { type: [String, Number], required: true },
  tabs: { type: Array, default: () => [] },
  label: { type: String, default: 'Navigasi tab' },
})

defineEmits(['update:modelValue'])
</script>

<template>
  <div class="sev-tabs" role="tablist" :aria-label="label">
    <button
      v-for="tab in tabs"
      :key="tab.value"
      type="button"
      role="tab"
      class="sev-tab"
      :class="{ 'is-active': tab.value === modelValue }"
      :aria-selected="tab.value === modelValue"
      @click="$emit('update:modelValue', tab.value)"
    >
      {{ tab.label }}
      <span v-if="tab.count !== undefined" class="sev-tab__count">{{ tab.count }}</span>
    </button>
  </div>
</template>

<style scoped>
.sev-tabs {
  display: flex; gap: var(--space-xs);
  border-bottom: 1px solid var(--border);
  overflow-x: auto;
}
.sev-tab {
  font-family: var(--font-sans);
  font-size: var(--text-sm);
  font-weight: var(--font-medium);
  color: var(--text-secondary);
  background: transparent;
  border: 0;
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
  padding: 0.625rem 0.875rem;
  cursor: pointer;
  white-space: nowrap;
  display: inline-flex; align-items: center; gap: var(--space-xs);
  min-height: 2.75rem;
}
.sev-tab:hover { color: var(--text-primary); }
.sev-tab.is-active { color: var(--primary); border-bottom-color: var(--primary); }
.sev-tab__count {
  font-size: var(--text-xs);
  background: var(--surface-muted);
  border: 1px solid var(--border);
  border-radius: var(--radius-pill);
  padding: 0.0625rem 0.5rem;
  color: var(--text-secondary);
}
.sev-tab.is-active .sev-tab__count { background: var(--primary-soft); border-color: var(--primary-border); color: var(--primary-active); }
</style>
