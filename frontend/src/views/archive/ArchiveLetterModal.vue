<script setup>
import { ref, watch } from 'vue'
import { listCategories, listClassifications, listRetentions } from '@/api/archive'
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

async function ensureOptions() {
  if (optionsLoaded.value) return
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
  } catch {
    /* parent surfaces fetch errors on submit; selects stay empty */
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
      <p class="sev-caption">Pengarsipan bersifat final. Surat keluar dari alur operasional.</p>
      <AppSelect
        v-model="categoryId"
        label="Kategori (opsional)"
        :options="[{ value: '', label: 'Tanpa kategori' }, ...categories.map((c) => ({ value: String(c.id), label: c.name }))]"
        :error="fieldError(errors, 'category_id')"
      />
      <AppSelect
        v-model="classificationId"
        label="Klasifikasi (opsional)"
        :options="[{ value: '', label: 'Tanpa klasifikasi' }, ...classifications.map((c) => ({ value: String(c.id), label: `${c.code} — ${c.title}` }))]"
        :error="fieldError(errors, 'classification_code_id')"
      />
      <AppSelect
        v-model="retentionId"
        label="Jadwal retensi (opsional)"
        :options="[{ value: '', label: 'Tanpa jadwal (aktif permanen)' }, ...retentions.map((r) => ({ value: String(r.id), label: `${r.name} — ${r.active_years}+${r.inactive_years} th` }))]"
        :error="fieldError(errors, 'retention_id')"
      />
      <AppTextarea
        v-model="notes"
        label="Catatan pengarsipan (opsional)"
        :rows="3"
        :error="fieldError(errors, 'notes')"
      />
    </form>
    <template #footer>
      <AppButton variant="secondary" @click="$emit('close')">Batal</AppButton>
      <AppButton variant="primary" :loading="saving" @click="handleSubmit">Arsipkan</AppButton>
    </template>
  </BaseModal>
</template>

<style scoped>
.sev-modal-form { display: flex; flex-direction: column; gap: var(--space-md); }
</style>
