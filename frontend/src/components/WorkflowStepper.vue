<script setup>
import { Check } from 'lucide-vue-next'

defineProps({
  steps: { type: Array, default: () => [] },
  active: { type: Number, default: 0 },
})
</script>

<template>
  <ol class="sev-steps" :aria-label="`Alur kerja, tahap ${active + 1} dari ${steps.length}`">
    <li
      v-for="(step, i) in steps"
      :key="i"
      class="sev-step"
      :class="{
        'is-done': i < active,
        'is-current': i === active,
      }"
      :aria-current="i === active ? 'step' : undefined"
    >
      <span class="sev-step__marker" aria-hidden="true">
        <Check v-if="i < active" />
        <span v-else>{{ i + 1 }}</span>
      </span>
      <span class="sev-step__text">
        <span class="sev-step__label">{{ step.label }}</span>
        <span v-if="step.description" class="sev-step__desc">{{ step.description }}</span>
      </span>
    </li>
  </ol>
</template>

<style scoped>
.sev-steps {
  list-style: none; margin: 0; padding: 0;
  display: flex; gap: 0;
  overflow-x: auto;
}
.sev-step {
  display: flex; flex-direction: column; gap: var(--space-xs); align-items: flex-start;
  flex: 1 1 0; min-width: 8rem;
  padding: var(--space-sm) var(--space-md) var(--space-sm) 0;
  position: relative;
}
.sev-step:not(:last-child)::after {
  content: '';
  position: absolute;
  top: calc(var(--space-sm) + 0.875rem); left: 2.25rem; right: 0.25rem;
  border-top: 2px solid var(--border);
}
.sev-step.is-done:not(:last-child)::after { border-top-color: var(--success); }
.sev-step__marker {
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.75rem; height: 1.75rem; flex-shrink: 0;
  border-radius: 50%;
  font-size: var(--text-xs); font-weight: var(--font-semibold);
  background: var(--surface-muted);
  color: var(--text-muted);
  border: 1px solid var(--border);
  position: relative; z-index: 1;
}
.sev-step__marker svg { width: 0.875rem; height: 0.875rem; }
.sev-step.is-done .sev-step__marker { background: var(--success); border-color: var(--success); color: #fff; }
.sev-step.is-current .sev-step__marker { background: var(--primary); border-color: var(--primary); color: #fff; }
.sev-step__text { display: flex; flex-direction: column; min-width: 0; }
.sev-step__label { font-size: var(--text-sm); font-weight: var(--font-medium); color: var(--text-primary); }
.sev-step.is-current .sev-step__label { color: var(--primary-active); font-weight: var(--font-semibold); }
.sev-step__desc { font-size: var(--text-xs); color: var(--text-muted); }
@media (max-width: 768px) {
  .sev-step { min-width: 5.5rem; }
  .sev-step__desc { display: none; }
}
@media (max-width: 480px) {
  .sev-steps { flex-wrap: wrap; overflow-x: visible; }
  .sev-step { min-width: 45%; flex: 1 1 45%; }
  .sev-step:not(:last-child)::after { display: none; }
}
</style>
