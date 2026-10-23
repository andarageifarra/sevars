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
      <span class="sev-tab__tick" aria-hidden="true" />
      {{ tab.label }}
      <span v-if="tab.count !== undefined" class="sev-tab__count">{{ tab.count }}</span>
    </button>
  </div>
</template>

<style scoped>
.sev-tabs {
  display: flex; gap: 0.125rem;
  border: 1px solid var(--border);
  border-left: 3px solid var(--ink);
  border-radius: var(--radius-doc);
  background: var(--surface);
  padding: 0.25rem;
  overflow-x: auto;
}
.sev-tab {
  position: relative;
  font-family: var(--font-sans);
  font-size: var(--text-sm);
  font-weight: var(--font-semibold);
  color: var(--text-secondary);
  background: transparent;
  border: 0;
  border-radius: var(--radius-doc);
  padding: 0.5625rem 0.875rem;
  cursor: pointer;
  white-space: nowrap;
  display: inline-flex; align-items: center; gap: var(--space-xs);
  min-height: 2.5rem;
}
.sev-tab:hover { color: var(--text-primary); background: var(--surface-muted); }
.sev-tab.is-active {
  color: #fff;
  background: var(--ink);
  border-top: 2px solid var(--accent-tick);
  padding-top: calc(0.5625rem - 2px);
}
.sev-tab__count {
  font-size: var(--text-xs);
  font-weight: var(--font-bold);
  background: rgb(255 255 255 / 0.14);
  border: 1px solid rgb(255 255 255 / 0.2);
  border-radius: var(--radius-pill);
  padding: 0.0625rem 0.5rem;
  color: inherit;
}
.sev-tab:not(.is-active) .sev-tab__count {
  background: var(--surface-muted);
  border-color: var(--border);
  color: var(--text-secondary);
}
</style>
