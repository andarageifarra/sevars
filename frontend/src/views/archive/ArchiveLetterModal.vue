<script setup>
import { computed, ref, watch } from 'vue'
import { listCategories, listClassifications, listRetentions } from '@/api/archive'
import { toApiError } from '@/api/client'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppTextarea from '@/components/AppTextarea.vue'
import BaseModal from '@/components/BaseModal.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  saving: { type: Boolean, default: false },
  errors: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['close', 'submit'])

const categories = ref([])
const classifications = ref([])
const retentions = ref([])
const categoryId = ref('')
const classificationId = ref('')
const retentionId = ref('')
const notes = ref('')
const optionsLoaded = ref(false)
const optionsError = ref('')
const categoryOptions = computed(() => {
  const options = []
  const visited = new Set()
  const appendChildren = (parentId, depth) => {
    for (const category of categories.value.filter((item) => (item.parent_id ?? null) === parentId)) {
      if (visited.has(category.id)) continue
      visited.add(category.id)
      options.push({
        value: String(category.id),
        label: `${'  '.repeat(depth)}${depth ? '↳ ' : ''}${category.name}`,
      })
      appendChildren(category.id, depth + 1)
    }
  }
  appendChildren(null, 0)
  return options
})
const classificationOptions = computed(() => {
  const options = []
  const visited = new Set()
  const appendChildren = (parentId, depth) => {
    for (const code of classifications.value.filter((item) => (item.parent_id ?? null) === parentId)) {
      if (visited.has(code.id)) continue
      visited.add(code.id)
      options.push({
        value: String(code.id),
        label: `${'  '.repeat(depth)}${depth ? '↳ ' : ''}${code.code} — ${code.title}`,
      })
      appendChildren(code.id, depth + 1)
    }
  }
  appendChildren(null, 0)
  return options
})

async function ensureOptions() {
  if (optionsLoaded.value) return
  optionsError.value = ''
  try {
    const [cats, codes, rets] = await Promise.all([
      listCategories({ per_page: 100 }),
      listClassifications({ per_page: 100 }),
      listRetentions({ per_page: 100 }),
    ])
    categories.value = cats.data.data ?? []
    classifications.value = codes.data.data ?? []
    retentions.value = (rets.data.data ?? []).filter((r) => r.status === 'active')
    optionsLoaded.value = true
  } catch (error) {
    optionsError.value = toApiError(error).message
  }
}

watch(
  () => props.open,
  (value) => {
    if (!value) return
    categoryId.value = ''
    classificationId.value = ''
    retentionId.value = ''
    notes.value = ''
    ensureOptions()
  },
)

function handleSubmit() {
  emit('submit', {
    category_id: categoryId.value || null,
    classification_code_id: classificationId.value || null,
    retention_id: retentionId.value || null,
    notes: notes.value || null,
  })
}

function fieldError(errors, key) {
  const messages = errors?.[key]
  return Array.isArray(messages) ? messages[0] : messages ?? ''
}
</script>

<template>
  <BaseModal :open="open" title="Arsipkan Surat" @close="$emit('close')">
    <form class="sev-modal-form" @submit.prevent="handleSubmit">
      <div class="sev-archive-notice" role="note">
        <strong>Pengarsipan bersifat final.</strong>
        <span>Surat keluar dari alur operasional dan masuk indeks arsip digital.</span>
      </div>
      <div v-if="optionsError" class="sev-field__error" role="alert">
        Gagal memuat pilihan metadata arsip: {{ optionsError }}
        <AppButton variant="ghost" size="sm" @click="ensureOptions">Coba muat ulang pilihan</AppButton>
      </div>
      <AppSelect
        v-model="categoryId"
        label="Kategori (opsional)"
        :options="[{ value: '', label: 'Tanpa kategori' }, ...categoryOptions]"
        :error="fieldError(errors, 'category_id')"
      />
      <AppSelect
        v-model="classificationId"
        label="Klasifikasi (opsional)"
        :options="[{ value: '', label: 'Tanpa klasifikasi' }, ...classificationOptions]"
        :error="fieldError(errors, 'classification_code_id')"
      />
      <AppSelect
        v-model="retentionId"
        label="Jadwal retensi"
        required
        :options="[{ value: '', label: 'Pilih jadwal retensi' }, ...retentions.map((r) => ({ value: String(r.id), label: `${r.name} — ${r.active_years}+${r.inactive_years} th` }))]"
        :error="fieldError(errors, 'retention_id')"
      />
      <p v-if="!optionsError && retentions.length === 0" class="sev-field__error" role="alert">
        Belum ada jadwal retensi aktif. Tambahkan jadwal retensi sebelum mengarsipkan.
      </p>
      <AppTextarea
        v-model="notes"
        label="Catatan pengarsipan (opsional)"
        :rows="3"
        :error="fieldError(errors, 'notes')"
      />
    </form>
    <template #footer>
      <AppButton variant="secondary" @click="$emit('close')">Batal</AppButton>
      <AppButton variant="primary" :loading="saving" :disabled="!retentionId || retentions.length === 0" @click="handleSubmit">Arsipkan</AppButton>
    </template>
  </BaseModal>
</template>

<style scoped>
.sev-modal-form { display: flex; flex-direction: column; gap: var(--space-md); }
.sev-archive-notice {
  display: flex; flex-direction: column; gap: 0.125rem;
  padding: var(--space-sm) var(--space-md);
  background: var(--accent-soft);
  border: 1px solid var(--accent-border);
  border-left: 3px solid var(--accent-tick);
  border-radius: var(--radius-doc);
  font-size: var(--text-sm);
}
.sev-archive-notice strong { color: var(--accent-strong); }
.sev-archive-notice span { color: var(--text-secondary); }
</style>
