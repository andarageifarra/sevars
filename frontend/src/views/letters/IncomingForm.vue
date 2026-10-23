<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import { createLetter, getLetter, getNextIncomingAgenda, updateLetter } from '@/api/letters'
import { listClassifications } from '@/api/archive'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import EmptyState from '@/components/EmptyState.vue'
import FileUploader from '@/components/FileUploader.vue'
import PageHeader from '@/components/PageHeader.vue'
import TextInput from '@/components/TextInput.vue'
import AppTextarea from '@/components/AppTextarea.vue'

const route = useRoute()
const router = useRouter()

const isEdit = !!route.params.id

const form = ref({
  registration_number: '',
  letter_number: '',
  letter_date: '',
  received_date: '',
  sender: '',
  subject: '',
  description: '',
  priority: 'normal',
  letter_nature: '',
  classification_code_id: '',
})

const pickedFile = ref(null)
const existingFile = ref(null)
const removeFile = ref(false)
const fieldErrors = ref({})
const formError = ref('')
const saving = ref(false)
const loading = ref(isEdit)
const loadError = ref('')
const agendaPreview = ref('')
const classificationCodes = ref([])
const classificationOptions = computed(() => {
  const options = []
  const visited = new Set()
  const appendChildren = (parentId, depth) => {
    for (const code of classificationCodes.value.filter((item) => (item.parent_id ?? null) === parentId)) {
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

function onFilesSelected(file) {
  pickedFile.value = file
  removeFile.value = false
}

async function loadExisting() {
  try {
    const { data } = await getLetter(route.params.id)
    const letter = data.data
    form.value = {
      registration_number: letter.registration_number,
      letter_number: letter.letter_number,
      letter_date: letter.letter_date,
      received_date: letter.received_date,
      sender: letter.sender,
      subject: letter.subject,
      description: letter.description ?? '',
      priority: letter.priority,
      letter_nature: letter.letter_nature ?? '',
      classification_code_id: String(letter.classification_code_id ?? letter.classification_code?.id ?? ''),
    }
    existingFile.value = letter.file ?? null
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

function buildFormData() {
  const fd = new FormData()
  for (const [key, value] of Object.entries(form.value)) {
    if (key === 'registration_number') continue
    fd.append(key, value ?? '')
  }
  if (pickedFile.value) fd.append('file', pickedFile.value)
  else if (isEdit && removeFile.value) fd.append('remove_file', '1')
  return fd
}

async function handleSubmit() {
  if (saving.value) return
  fieldErrors.value = {}
  formError.value = ''
  saving.value = true
  try {
    if (isEdit) {
      await updateLetter(route.params.id, buildFormData())
      router.push(`/app/surat-masuk/${route.params.id}`)
    } else {
      const { data } = await createLetter(buildFormData())
      router.push(`/app/surat-masuk/${data.data.id}`)
    }
  } catch (error) {
    const apiError = toApiError(error)
    if (apiError.status === 422) {
      fieldErrors.value = Object.fromEntries(
        Object.entries(apiError.errors || {}).map(([key, messages]) => [key, messages?.[0] ?? 'Tidak valid.']),
      )
      formError.value = 'Periksa kembali isian formulir.'
    } else {
      formError.value = apiError.message
    }
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  if (isEdit) loadExisting()
  else getNextIncomingAgenda().then(({ data }) => { agendaPreview.value = data.data.registration_number }).catch(() => {})
  listClassifications({ per_page: 100 }).then(({ data }) => { classificationCodes.value = data.data ?? [] }).catch(() => {})
})
</script>

<template>
  <div class="sev-page">
    <PageHeader
      :title="isEdit ? 'Ubah Surat Masuk' : 'Catat Surat Masuk'"
      :description="isEdit ? 'Perbarui catatan surat. Status dikendalikan oleh alur disposisi.' : 'Catat surat yang diterima sekolah beserta berkas pendukungnya.'"
      :breadcrumb="[
        { label: 'Surat Masuk', to: '/app/surat-masuk' },
        { label: isEdit ? 'Ubah' : 'Baru' },
      ]"
      :back-to="'/app/surat-masuk'"
    />

    <div v-if="loading" class="sev-form__loading" aria-label="Memuat data surat">
      <AppSkeleton height="2.5rem" />
      <AppSkeleton height="2.5rem" />
      <AppSkeleton height="5rem" />
    </div>

    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="secondary" to="/app/surat-masuk">Kembali</AppButton></template>
      </EmptyState>
    </div>

    <form v-else class="sev-doc-frame sev-form" novalidate @submit.prevent="handleSubmit">
      <div class="sev-form__body">
      <div v-if="formError" class="sev-alert" role="alert">{{ formError }}</div>

      <div class="sev-form__grid">
        <div class="sev-field">
          <span class="sev-field__label">Nomor agenda internal</span>
          <p class="sev-doc-number">{{ isEdit ? form.registration_number : agendaPreview || 'Dibuat otomatis saat disimpan' }}</p>
          <p class="sev-caption">Nomor agenda sekolah; berbeda dari nomor asli pada surat.</p>
        </div>
        <TextInput
          v-model="form.letter_number"
          label="Nomor surat"
          placeholder="mis. 421/114/SMK11/II/2026"
          required
          :error="fieldErrors.letter_number || ''"
        />
      </div>

      <AppSelect
        v-model="form.classification_code_id"
        label="Klasifikasi urusan arsip"
        hint="Opsional saat pencatatan; dapat dilengkapi saat surat diarsipkan."
        :options="[
          { value: '', label: 'Pilih klasifikasi arsip' },
          ...classificationOptions,
        ]"
        :error="fieldErrors.classification_code_id || ''"
      />

      <div class="sev-form__grid">
        <TextInput
          v-model="form.letter_date"
          label="Tanggal surat"
          type="date"
          required
          :error="fieldErrors.letter_date || ''"
        />
        <TextInput
          v-model="form.received_date"
          label="Tanggal diterima"
          type="date"
          required
          hint="Harus sama dengan atau setelah tanggal surat."
          :error="fieldErrors.received_date || ''"
        />
      </div>

      <TextInput
        v-model="form.sender"
        label="Pengirim"
        placeholder="Instansi / nama pengirim"
        required
        :error="fieldErrors.sender || ''"
      />
      <TextInput
        v-model="form.subject"
        label="Perihal"
        placeholder="Ringkasan isi surat"
        required
        :error="fieldErrors.subject || ''"
      />
      <AppTextarea
        v-model="form.description"
        label="Keterangan"
        placeholder="Catatan tambahan (opsional)"
        :rows="3"
        :error="fieldErrors.description || ''"
      />
      <AppSelect
        v-model="form.priority"
        label="Prioritas"
        :options="[
          { value: 'normal', label: 'Biasa' },
          { value: 'important', label: 'Penting' },
          { value: 'urgent', label: 'Segera' },
        ]"
        :error="fieldErrors.priority || ''"
      />
      <AppSelect
        v-model="form.letter_nature"
        label="Sifat surat"
        required
        :options="[
          { value: '', label: 'Pilih sifat surat' },
          { value: 'very_urgent', label: 'Sangat Segera' },
          { value: 'urgent', label: 'Segera' },
          { value: 'confidential', label: 'Rahasia' },
        ]"
        :error="fieldErrors.letter_nature || ''"
      />

      <div class="sev-form__file">
        <p class="sev-field__label">Berkas pendukung (PDF, DOC/DOCX, JPG/JPEG, atau PNG · maks 10 MB)</p>
        <FileUploader
          accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
          :max-size-mb="10"
          @files-selected="onFilesSelected"
          @files-cleared="pickedFile = null"
        />
        <p v-if="fieldErrors.file" class="sev-field__error" role="alert">{{ fieldErrors.file }}</p>
        <div v-if="isEdit && existingFile && !pickedFile" class="sev-existing-file">
          <span>Berkas saat ini: <strong>{{ existingFile.name }}</strong></span>
          <AppButton
            :variant="removeFile ? 'secondary' : 'ghost'"
            size="sm"
            @click="removeFile = !removeFile"
          >
            {{ removeFile ? 'Batalkan hapus berkas' : 'Hapus berkas' }}
          </AppButton>
        </div>
      </div>

      <div class="sev-form__actions">
        <AppButton variant="secondary" to="/app/surat-masuk">Batal</AppButton>
        <AppButton type="submit" variant="primary" :loading="saving">
          {{ isEdit ? 'Simpan perubahan' : 'Catat surat' }}
        </AppButton>
      </div>
      </div>
    </form>
  </div>
</template>

<style scoped>
.sev-form { overflow: hidden; }
.sev-form__body { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-form__loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-form__grid { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-sm); }
.sev-alert {
  margin: 0; padding: var(--space-sm) var(--space-md);
  border-radius: var(--radius-md); font-size: var(--text-sm);
  border: 1px solid var(--danger-border); background: var(--danger-soft); color: var(--danger);
}
.sev-form__file { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-field__label { font-size: var(--text-sm); font-weight: var(--font-medium); color: var(--text-primary); margin: 0; }
.sev-field__error { margin: 0; font-size: var(--text-xs); color: var(--danger); font-weight: var(--font-medium); }
.sev-existing-file {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-sm); flex-wrap: wrap;
  font-size: var(--text-sm); background: var(--surface-muted);
  border: 1px solid var(--border); border-radius: var(--radius-md);
  padding: var(--space-sm) var(--space-md);
}
.sev-form__actions { display: flex; justify-content: flex-end; gap: var(--space-xs); flex-wrap: wrap; }
@media (max-width: 640px) {
  .sev-form__grid { grid-template-columns: 1fr; }
  .sev-form__body { padding: var(--space-md); }
  .sev-form__actions { display: grid; grid-template-columns: 1fr 1fr; }
  .sev-form__actions > * { min-width: 0; }
}
</style>
