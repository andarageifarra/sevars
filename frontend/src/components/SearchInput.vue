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
.sev-search { position: relative; display: flex; align-items: center; min-width: 0; }
.sev-search__icon {
  position: absolute; left: 0.75rem; width: 1rem; height: 1rem;
  color: var(--text-muted); pointer-events: none;
}
.sev-search__input {
  width: 100%;
  font-family: var(--font-sans);
  font-size: var(--text-sm);
  color: var(--text-primary);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: 0.5625rem 2.25rem 0.5625rem 2.375rem;
  min-height: 2.5rem;
  transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
}
.sev-search__input::placeholder { color: var(--text-muted); }
.sev-search__input:hover:not(:disabled) { border-color: var(--text-muted); }
.sev-search__input:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-soft); }
.sev-search__input:disabled { background: var(--surface-muted); cursor: not-allowed; }
.sev-search__clear {
  position: absolute; right: 0.375rem;
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.75rem; height: 1.75rem;
  border: 0; border-radius: var(--radius-sm);
  background: transparent; color: var(--text-muted); cursor: pointer;
}
.sev-search__clear:hover { background: var(--surface-muted); color: var(--text-primary); }
.sev-search__clear svg { width: 1rem; height: 1rem; }
@media (max-width: 480px) {
  .sev-search__input { min-height: 2.75rem; }
}
</style>
