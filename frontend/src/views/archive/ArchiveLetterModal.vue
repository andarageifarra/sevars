<script setup>
import { ref, watch } from 'vue'
import { listAllClassifications, listRetentions } from '@/api/archive'
import { toApiError } from '@/api/client'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppTextarea from '@/components/AppTextarea.vue'
import BaseModal from '@/components/BaseModal.vue'
import ClassificationPicker from '@/components/ClassificationPicker.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  saving: { type: Boolean, default: false },
  errors: { type: Object, default: () => ({}) },
  showClassification: { type: Boolean, default: true },
})

const emit = defineEmits(['close', 'submit'])

const classifications = ref([])
const retentions = ref([])
const classificationId = ref('')
const retentionId = ref('')
const notes = ref('')
const optionsLoaded = ref(false)
const optionsError = ref('')
async function ensureOptions() {
  if (optionsLoaded.value) return
  optionsError.value = ''
  try {
    const [codes, rets] = await Promise.all([
      listAllClassifications({ active_only: true }),
      listRetentions({ per_page: 100 }),
    ])
    classifications.value = codes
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
    classificationId.value = ''
    retentionId.value = ''
    notes.value = ''
    ensureOptions()
  },
)

function handleSubmit() {
  const payload = {
    retention_id: retentionId.value || null,
    notes: notes.value || null,
  }
  if (props.showClassification) payload.classification_code_id = classificationId.value || null
  emit('submit', payload)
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
      <ClassificationPicker
        v-if="showClassification"
        v-model="classificationId"
        label="Klasifikasi arsip"
        hint="Pilih bertingkat dari pokok masalah hingga klasifikasi yang sesuai."
        :classifications="classifications"
        :error="fieldError(errors, 'classification_code_id')"
      />
      <AppSelect
        v-model="retentionId"
        label="Jadwal retensi"
        required
        :options="[{ value: '', label: 'Pilih jadwal retensi' }, ...retentions.map((r) => ({ value: String(r.id), label: `${r.name}, ${r.active_years} tahun aktif dan ${r.inactive_years} tahun inaktif` }))]"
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
