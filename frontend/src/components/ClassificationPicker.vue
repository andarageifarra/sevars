<script setup>
import { computed, ref, watch } from 'vue'
import AppSelect from '@/components/AppSelect.vue'

const props = defineProps({
  modelValue: { type: [String, Number], default: '' },
  classifications: { type: Array, default: () => [] },
  label: { type: String, default: 'Klasifikasi urusan arsip' },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  required: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue'])
const selectedIds = ref([])

const classificationById = computed(() => new Map(
  props.classifications.map((item) => [String(item.id), item]),
))

const maxDepth = computed(() => {
  const childrenByParent = new Map()
  for (const item of props.classifications) {
    const key = String(item.parent_id ?? '')
    if (!childrenByParent.has(key)) childrenByParent.set(key, [])
    childrenByParent.get(key).push(item)
  }

  function depth(parentId, visited = new Set()) {
    const children = childrenByParent.get(String(parentId ?? '')) ?? []
    let maximum = 0
    for (const child of children) {
      if (visited.has(String(child.id))) continue
      const path = new Set(visited).add(String(child.id))
      maximum = Math.max(maximum, 1 + depth(child.id, path))
    }
    return maximum
  }

  return Math.max(1, depth(null))
})

const levels = computed(() => Array.from({ length: maxDepth.value }, (_, index) => {
  if (index === 0) return { label: 'Kategori atau pokok masalah', options: roots.value }
  const parentId = selectedIds.value[index - 1]
  const children = parentId
    ? props.classifications.filter((item) => String(item.parent_id) === String(parentId))
    : []
  return {
    label: index === 1 ? 'Klasifikasi' : index === 2 ? 'Subklasifikasi' : `Subklasifikasi tingkat ${index - 1}`,
    options: children.map((item) => ({
      value: String(item.id),
      label: `${item.code}: ${item.title}${item.is_active === false ? ' (nonaktif)' : ''}`,
    })),
  }
}))

const roots = computed(() => props.classifications
  .filter((item) => item.parent_id === null || item.parent_id === undefined)
  .map((item) => ({
    value: String(item.id),
    label: `${item.code}: ${item.title}${item.is_active === false ? ' (nonaktif)' : ''}`,
  })))

watch(
  [() => props.modelValue, () => props.classifications],
  () => {
    const path = []
    let item = classificationById.value.get(String(props.modelValue))
    const visited = new Set()
    while (item && !visited.has(String(item.id))) {
      visited.add(String(item.id))
      path.unshift(String(item.id))
      item = item.parent_id === null || item.parent_id === undefined
        ? null
        : classificationById.value.get(String(item.parent_id))
    }
    selectedIds.value = path
  },
  { immediate: true },
)

function chooseLevel(level, value) {
  const updated = selectedIds.value.slice(0, level)
  if (value) updated[level] = String(value)
  selectedIds.value = updated
  emit('update:modelValue', updated.at(-1) ?? '')
}
</script>

<template>
  <fieldset class="sev-classification-picker">
    <legend class="sev-field__label">
      {{ label }}
      <span v-if="required" class="sev-field__required" aria-hidden="true">*</span>
    </legend>
    <p v-if="hint" class="sev-field__hint">{{ hint }}</p>
    <div class="sev-classification-picker__levels">
      <AppSelect
        v-for="(level, index) in levels"
        :key="index"
        :model-value="selectedIds[index] ?? ''"
        :label="level.label"
        :placeholder="index === 0 ? 'Pilih kategori utama' : index === 1 ? 'Pilih klasifikasi' : 'Pilih subklasifikasi'"
        :disabled="index > 0 && !selectedIds[index - 1]"
        :required="required && index === 0"
        :options="level.options"
        @update:model-value="chooseLevel(index, $event)"
      />
    </div>
    <p v-if="error" class="sev-field__error" role="alert">{{ error }}</p>
  </fieldset>
</template>

<style scoped>
.sev-classification-picker { display: flex; flex-direction: column; gap: var(--space-xs); min-width: 0; padding: 0; margin: 0; border: 0; }
.sev-classification-picker__levels { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: var(--space-sm); }
.sev-classification-picker .sev-field__hint { margin: 0; }
</style>
