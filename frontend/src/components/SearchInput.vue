<script setup>
import { Search, X } from 'lucide-vue-next'
import { useId } from 'vue'

defineProps({
  modelValue: { type: String, default: '' },
  placeholder: { type: String, default: 'Cari…' },
  label: { type: String, default: 'Pencarian' },
  hideLabel: { type: Boolean, default: true },
  disabled: { type: Boolean, default: false },
})

defineEmits(['update:modelValue', 'search', 'clear'])

const fieldId = useId()
</script>

<template>
  <div class="sev-search">
    <label :for="fieldId" class="sev-search__label" :class="{ 'sr-only': hideLabel }">{{ label }}</label>
    <Search class="sev-search__icon" aria-hidden="true" />
    <input
      :id="fieldId"
      :value="modelValue"
      type="search"
      :placeholder="placeholder"
      :disabled="disabled"
      class="sev-search__input"
      @input="$emit('update:modelValue', $event.target.value)"
      @keydown.enter.prevent="$emit('search', modelValue)"
    />
    <button
      v-if="modelValue"
      type="button"
      class="sev-search__clear"
      aria-label="Bersihkan pencarian"
      @click="$emit('update:modelValue', ''); $emit('clear')"
    >
      <X aria-hidden="true" />
    </button>
  </div>
</template>

<style scoped>
.sr-only {
  position: absolute; width: 1px; height: 1px;
  clip-path: inset(50%); overflow: hidden; white-space: nowrap;
}
.sev-search { position: relative; display: flex; align-items: center; min-width: 0; flex: 1; }
.sev-search__icon {
  position: absolute; left: 0.75rem; width: 1rem; height: 1rem;
  color: var(--ink); pointer-events: none;
}
.sev-search__input {
  width: 100%;
  font-family: var(--font-sans);
  font-size: var(--text-sm);
  font-weight: var(--font-medium);
  color: var(--text-primary);
  background: var(--surface);
  border: 1px solid var(--rule-strong);
  border-radius: var(--radius-doc);
  padding: 0.5rem 2.25rem 0.5rem 2.25rem;
  min-height: 2.375rem;
  transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
}
.sev-search__input::placeholder { color: var(--text-muted); font-weight: var(--font-regular); }
.sev-search__input:hover:not(:disabled) { border-color: var(--ink); }
.sev-search__input:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-soft); }
.sev-search__input:disabled { background: var(--surface-muted); cursor: not-allowed; }
.sev-search__clear {
  position: absolute; right: 0.375rem;
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.75rem; height: 1.75rem;
  border: 0; border-radius: var(--radius-sm);
  background: var(--ink); color: #fff; cursor: pointer;
}
.sev-search__clear:hover { background: var(--primary-active); }
.sev-search__clear svg { width: 0.875rem; height: 0.875rem; }
@media (max-width: 480px) {
  .sev-search__input { min-height: 2.75rem; }
}
</style>
