<script setup>
import { FileUp, X } from 'lucide-vue-next'
import { ref } from 'vue'

const props = defineProps({
  accept: { type: String, default: '.pdf' },
  maxSizeMb: { type: Number, default: 10 },
  maxFiles: { type: Number, default: 10 },
  multiple: { type: Boolean, default: false },
  label: { type: String, default: 'Unggah berkas' },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['files-selected', 'files-cleared'])

const files = ref([])
const localError = ref('')
const inputRef = ref(null)
const dragging = ref(false)

function validate(file) {
  const acceptedTypes = props.accept.split(',').map((type) => type.trim().toLowerCase()).filter(Boolean)
  const extension = `.${file.name.split('.').pop()?.toLowerCase() ?? ''}`
  const mimeType = file.type.toLowerCase()
  const accepted = acceptedTypes.some((type) => {
    if (type.startsWith('.')) return extension === type
    if (type.endsWith('/*')) return mimeType.startsWith(type.slice(0, -1))
    return mimeType === type
  })

  if (acceptedTypes.length && !accepted) {
    return `Format berkas tidak didukung. Pilih: ${props.accept}.`
  }
  if (file.size > props.maxSizeMb * 1024 * 1024) {
    return `Berkas "${file.name}" melebihi batas ${props.maxSizeMb} MB.`
  }
  return ''
}

function addFiles(list) {
  localError.value = ''
  const picked = Array.from(list || [])
  if (!picked.length) return
  if (props.multiple && files.value.length + picked.length > props.maxFiles) {
    localError.value = `Maksimal ${props.maxFiles} berkas.`
    return
  }
  const next = props.multiple ? [...files.value, ...picked] : [picked[0]]
  for (const file of picked) {
    const message = validate(file)
    if (message) {
      localError.value = message
      return
    }
  }
  files.value = next
  emit('files-selected', props.multiple ? files.value : files.value[0])
}

function removeAt(index) {
  files.value.splice(index, 1)
  localError.value = ''
  if (inputRef.value) inputRef.value.value = ''
  if (!files.value.length) emit('files-cleared')
  else emit('files-selected', props.multiple ? files.value : files.value[0])
}

function handleInputChange(event) {
  addFiles(event.target.files)
  event.target.value = ''
}

function formatSize(bytes) {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / 1024 / 1024).toFixed(2)} MB`
}
</script>

<template>
  <div class="sev-uploader">
    <div
      class="sev-uploader__zone"
      :class="{ 'is-dragging': dragging, 'has-error': error || localError }"
      role="button"
      tabindex="0"
      :aria-label="label"
      :aria-disabled="disabled || undefined"
      @click="!disabled && inputRef?.click()"
      @keydown.enter.prevent="!disabled && inputRef?.click()"
      @keydown.space.prevent="!disabled && inputRef?.click()"
      @dragover.prevent="!disabled && (dragging = true)"
      @dragleave.prevent="dragging = false"
      @drop.prevent="!disabled && (dragging = false, addFiles($event.dataTransfer?.files))"
    >
      <FileUp class="sev-uploader__icon" aria-hidden="true" />
      <p class="sev-uploader__label">{{ label }}</p>
      <p class="sev-uploader__hint">{{ hint || `Format ${accept} · Maksimal ${maxSizeMb} MB` }}</p>
      <input
        ref="inputRef"
        type="file"
        class="sr-only"
        :accept="accept"
        :multiple="multiple"
        :disabled="disabled"
        tabindex="-1"
        @change="handleInputChange"
      />
    </div>
    <p v-if="error || localError" class="sev-field__error" role="alert">{{ error || localError }}</p>
    <ul v-if="files.length" class="sev-uploader__list">
      <li v-for="(file, i) in files" :key="`${file.name}-${i}`" class="sev-uploader__item">
        <span class="sev-uploader__name">{{ file.name }} · {{ formatSize(file.size) }}</span>
        <button type="button" class="sev-uploader__remove" :aria-label="`Hapus ${file.name}`" @click="removeAt(i)">
          <X aria-hidden="true" />
        </button>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.sr-only {
  position: absolute; width: 1px; height: 1px;
  clip-path: inset(50%); overflow: hidden; white-space: nowrap;
}
.sev-uploader { display: flex; flex-direction: column; gap: var(--space-xs); min-width: 0; }
.sev-uploader__zone {
  border: 1.5px dashed var(--rule-strong);
  border-top: 2px solid var(--ink);
  border-radius: var(--radius-doc);
  background: var(--paper-muted);
  padding: var(--space-md);
  display: flex; flex-direction: column; align-items: center; gap: var(--space-2xs);
  text-align: center; cursor: pointer;
  transition: border-color var(--transition-fast), background var(--transition-fast);
}
.sev-uploader__zone:hover { border-color: var(--primary); background: var(--primary-soft); }
.sev-uploader__zone.is-dragging { border-color: var(--primary); background: var(--primary-soft); }
.sev-uploader__zone.has-error { border-color: var(--danger); }
.sev-uploader__icon { width: 1.5rem; height: 1.5rem; color: var(--primary); }
.sev-uploader__label { margin: 0; font-size: var(--text-sm); font-weight: var(--font-medium); color: var(--text-primary); }
.sev-uploader__hint { margin: 0; font-size: var(--text-xs); color: var(--text-muted); }
.sev-field__error { margin: 0; font-size: var(--text-xs); color: var(--danger); font-weight: var(--font-medium); }
.sev-uploader__list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-xs); }
.sev-uploader__item {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-sm);
  font-size: var(--text-sm); color: var(--text-primary);
  background: var(--surface-muted);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: var(--space-sm) var(--space-md);
}
.sev-uploader__name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sev-uploader__remove {
  display: inline-flex; border: 0; background: transparent; cursor: pointer;
  color: var(--text-muted); padding: 0.25rem; border-radius: var(--radius-sm); flex-shrink: 0;
}
.sev-uploader__remove:hover { color: var(--danger); }
.sev-uploader__remove svg { width: 1rem; height: 1rem; }
</style>
