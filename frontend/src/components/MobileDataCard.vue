<script setup>
defineProps({
  title: { type: String, default: '' },
  fields: { type: Array, default: () => [] },
})

defineEmits(['action'])
</script>

<template>
  <article class="sev-mcard">
    <p class="sev-mcard__kicker">Dokumen</p>
    <h3 v-if="title" class="sev-mcard__title">{{ title }}</h3>
    <dl class="sev-mcard__list">
      <div v-for="(field, i) in fields" :key="i" class="sev-mcard__row">
        <dt class="sev-mcard__label">{{ field.label }}</dt>
        <dd class="sev-mcard__value">
          <slot :name="`value-${field.key}`" :field="field">{{ field.value }}</slot>
        </dd>
      </div>
    </dl>
    <div v-if="$slots.actions" class="sev-mcard__actions">
      <slot name="actions" />
    </div>
  </article>
</template>

<style scoped>
.sev-mcard {
  padding: var(--space-sm) var(--space-md);
  display: flex; flex-direction: column; gap: 0.375rem;
  background: var(--surface);
  border: 1px solid var(--border);
  border-left: 3px solid var(--ink);
  border-radius: var(--radius-doc);
  box-shadow: var(--shadow-sm);
}
.sev-mcard__kicker {
  margin: 0;
  font-size: 0.625rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--accent-strong);
}
.sev-mcard__title {
  margin: 0;
  font-size: var(--text-sm); font-weight: var(--font-bold);
  font-family: var(--font-mono); letter-spacing: -0.01em;
  color: var(--text-primary); overflow-wrap: anywhere;
}
.sev-mcard__list { margin: 0; display: flex; flex-direction: column; border-top: 1px solid var(--divider); }
.sev-mcard__row {
  display: flex; justify-content: space-between; align-items: flex-start; gap: var(--space-md);
  padding: 0.375rem 0;
  border-bottom: 1px solid var(--divider);
}
.sev-mcard__row:last-child { border-bottom: 0; }
.sev-mcard__label {
  font-size: 0.625rem; font-weight: var(--font-bold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--text-muted); flex-shrink: 0; max-width: 40%; padding-top: 0.125rem;
}
.sev-mcard__value { margin: 0; font-size: var(--text-sm); font-weight: var(--font-medium); color: var(--text-primary); text-align: right; min-width: 0; overflow-wrap: anywhere; }
.sev-mcard__actions {
  display: flex; gap: var(--space-xs); justify-content: flex-end; flex-wrap: wrap;
  padding-top: 0.375rem; border-top: 2px solid var(--ink);
}
@media (max-width: 480px) {
  .sev-mcard { padding: 0.625rem 0.75rem; gap: 0.25rem; }
  .sev-mcard__row { gap: 0.5rem; }
  .sev-mcard__label { max-width: 34%; }
  .sev-mcard__value { flex: 1; }
  .sev-mcard__actions { justify-content: stretch; }
  .sev-mcard__actions > * { flex: 1 1 0; min-width: 0; }
}
</style>
