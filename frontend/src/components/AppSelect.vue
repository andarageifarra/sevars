<script setup>
import { useId } from 'vue'

defineProps({
  modelValue: { type: [String, Number], default: '' },
  options: { type: Array, default: () => [] },
  label: { type: String, default: '' },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  required: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  placeholder: { type: String, default: 'Pilih…' },
  hideLabel: { type: Boolean, default: false },
  /** When true, empty value is a selectable "all" option (filters). Otherwise placeholder is hint-only. */
  allowEmpty: { type: Boolean, default: true },
})

defineEmits(['update:modelValue', 'change'])

const fieldId = useId()
</script>

<template>
  <div class="sev-field">
    <label v-if="label" :for="fieldId" class="sev-field__label" :class="{ 'sr-only': hideLabel }">
      {{ label }}
      <span v-if="required" class="sev-field__required" aria-hidden="true">*</span>
    </label>
    <div class="sev-select__wrap">
      <select
        :id="fieldId"
        :value="modelValue"
        :required="required"
        :disabled="disabled"
        :aria-invalid="error ? 'true' : undefined"
        class="sev-field__control sev-select"
        :class="{ 'has-error': error, 'is-empty': String(modelValue ?? '') === '' }"
        @change="$emit('update:modelValue', $event.target.value); $emit('change', $event.target.value)"
      >
        <option value="" :disabled="!allowEmpty">{{ placeholder }}</option>
        <option v-for="opt in options" :key="opt.value" :value="opt.value">
          {{ opt.label }}
        </option>
      </select>
    </div>
    <p v-if="error" class="sev-field__error" role="alert">{{ error }}</p>
    <p v-else-if="hint" class="sev-field__hint">{{ hint }}</p>
  </div>
</template>

<style scoped>
.sr-only {
  position: absolute; width: 1px; height: 1px;
  clip-path: inset(50%); overflow: hidden; white-space: nowrap;
}
.sev-field { display: flex; flex-direction: column; gap: 0.25rem; min-width: 0; }
.sev-field__label {
  font-size: 0.6875rem; font-weight: var(--font-bold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--text-muted);
}
.sev-field__required { color: var(--danger); }
.sev-select__wrap { position: relative; }
.sev-field__control {
  font-family: var(--font-sans);
  font-size: var(--text-sm);
  font-weight: var(--font-medium);
  color: var(--text-primary);
  background: var(--surface);
  border: 1px solid var(--rule-strong);
  border-radius: var(--radius-doc);
  padding: 0.5rem 0.75rem;
  min-height: 2.375rem;
  width: 100%;
  transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
}
.sev-field__control.is-empty { color: var(--text-muted); font-weight: var(--font-regular); }
.sev-select {
  appearance: none;
  padding-right: 2.25rem;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23101828' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 0.75rem center;
}
.sev-field__control:hover:not(:disabled) { border-color: var(--ink); }
.sev-field__control:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-soft); }
.sev-field__control:disabled { background: var(--surface-muted); color: var(--text-muted); cursor: not-allowed; }
.sev-field__control.has-error { border-color: var(--danger); }
.sev-field__error { margin: 0; font-size: var(--text-xs); color: var(--danger); font-weight: var(--font-medium); }
.sev-field__hint { margin: 0; font-size: var(--text-xs); color: var(--text-muted); }
@media (max-width: 480px) {
  .sev-field__control { min-height: 2.75rem; font-size: var(--text-base); }
}
</style>
