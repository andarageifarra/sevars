<script setup>
defineProps({
  title: { type: String, default: '' },
  fields: { type: Array, default: () => [] },
})

defineEmits(['action'])
</script>

<template>
  <article class="sev-mcard sev-card">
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
.sev-mcard { padding: var(--space-md); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-mcard__title { margin: 0; font-size: var(--text-sm); font-weight: var(--font-semibold); color: var(--text-primary); }
.sev-mcard__list { margin: 0; display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-mcard__row { display: flex; justify-content: space-between; align-items: flex-start; gap: var(--space-md); }
.sev-mcard__label { font-size: var(--text-xs); color: var(--text-muted); flex-shrink: 0; max-width: 40%; }
.sev-mcard__value { margin: 0; font-size: var(--text-sm); color: var(--text-primary); text-align: right; min-width: 0; overflow-wrap: anywhere; }
.sev-mcard__actions {
  display: flex; gap: var(--space-sm); justify-content: flex-end; flex-wrap: wrap;
  padding-top: var(--space-sm); border-top: 1px solid var(--divider);
}
</style>
