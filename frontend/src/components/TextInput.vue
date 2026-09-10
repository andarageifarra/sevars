<script setup>
import { computed, useId } from 'vue'

const props = defineProps({
  modelValue: { type: [String, Number], default: '' },
  label: { type: String, default: '' },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  type: { type: String, default: 'text' },
  placeholder: { type: String, default: '' },
  required: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  autocomplete: { type: String, default: undefined },
})

defineEmits(['update:modelValue', 'blur'])

const fieldId = useId()
const describedBy = computed(() => {
  const ids = []
  if (props.hint) ids.push(`${fieldId}-hint`)
  if (props.error) ids.push(`${fieldId}-error`)
  return ids.join(' ') || undefined
})
</script>

<template>
  <div class="sev-field">
    <label v-if="label" :for="fieldId" class="sev-field__label">
      {{ label }}
      <span v-if="required" class="sev-field__required" aria-hidden="true">*</span>
    </label>
    <input
      :id="fieldId"
      :value="modelValue"
      :type="type"
      :placeholder="placeholder"
      :required="required"
      :disabled="disabled"
      :autocomplete="autocomplete"
      :aria-invalid="error ? 'true' : undefined"
      :aria-describedby="describedBy"
      class="sev-field__control"
      :class="{ 'has-error': error }"
      @input="$emit('update:modelValue', $event.target.value)"
      @blur="$emit('blur', $event)"
    />
    <p v-if="error" :id="`${fieldId}-error`" class="sev-field__error" role="alert">{{ error }}</p>
    <p v-else-if="hint" :id="`${fieldId}-hint`" class="sev-field__hint">{{ hint }}</p>
  </div>
</template>

<style scoped>
.sev-field { display: flex; flex-direction: column; gap: 0.375rem; min-width: 0; }
.sev-field__label { font-size: var(--text-sm); font-weight: var(--font-medium); color: var(--text-primary); }
.sev-field__required { color: var(--danger); }
.sev-field__control {
  font-family: var(--font-sans);
  font-size: var(--text-sm);
  color: var(--text-primary);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: 0.5625rem 0.75rem;
  min-height: 2.5rem;
  width: 100%;
  transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
}
.sev-field__control::placeholder { color: var(--text-muted); }
.sev-field__control:hover:not(:disabled) { border-color: var(--text-muted); }
.sev-field__control:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-soft); }
.sev-field__control:disabled { background: var(--surface-muted); color: var(--text-muted); cursor: not-allowed; }
.sev-field__control.has-error { border-color: var(--danger); }
.sev-field__control.has-error:focus { box-shadow: 0 0 0 3px var(--danger-soft); }
.sev-field__hint { margin: 0; font-size: var(--text-xs); color: var(--text-muted); }
.sev-field__error { margin: 0; font-size: var(--text-xs); color: var(--danger); font-weight: var(--font-medium); }
@media (max-width: 480px) {
  .sev-field__control { min-height: 2.75rem; font-size: var(--text-base); }
}
</style>
