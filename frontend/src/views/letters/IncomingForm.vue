<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import { createLetter, getLetter, getNextIncomingAgenda, updateLetter } from '@/api/letters'
import { listAllClassifications } from '@/api/archive'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import ClassificationPicker from '@/components/ClassificationPicker.vue'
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
const formElement = ref(null)
const saving = ref(false)
const loading = ref(isEdit)
const loadError = ref('')
const agendaPreview = ref('')
const classificationCodes = ref([])
const agendaPreviewError = ref('')
const classificationLoadError = ref('')
const initialSnapshot = ref(null)

function currentSnapshot() {
  return JSON.stringify({
    form: form.value,
    pickedFile: pickedFile.value
      ? [pickedFile.value.name, pickedFile.value.size, pickedFile.value.lastModified]
      : null,
    removeFile: removeFile.value,
  })
}

const hasUnsavedChanges = computed(() => initialSnapshot.value !== null
  && initialSnapshot.value !== currentSnapshot())

function onFilesSelected(file) {
  pickedFile.value = file
  removeFile.value = false
}

async function loadAgendaPreview() {
  agendaPreviewError.value = ''
  try {
    const { data } = await getNextIncomingAgenda()
    agendaPreview.value = data.data.registration_number
  } catch (error) {
    agendaPreviewError.value = toApiError(error).message
  }
}

async function loadClassifications() {
  classificationLoadError.value = ''
  try {
    classificationCodes.value = await listAllClassifications({ active_only: true })
  } catch (error) {
    classificationLoadError.value = toApiError(error).message
  }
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
  const firstInvalidField = formElement.value?.querySelector(':invalid')
  if (firstInvalidField) {
    firstInvalidField.scrollIntoView({ behavior: 'smooth', block: 'center' })
    firstInvalidField.focus({ preventScroll: true })
    firstInvalidField.reportValidity()
    return
  }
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
      await nextTick()
      focusFirstInvalidField()
    } else {
      formError.value = apiError.message
    }
  } finally {
    saving.value = false
  }
}

function focusFirstInvalidField() {
  const invalidField = formElement.value?.querySelector('.has-error, [aria-invalid="true"]')
  if (!invalidField) return
  const control = invalidField.querySelector('.sev-uploader__zone')
    ?? (invalidField.matches('input, select, textarea, button, [tabindex]')
    ? invalidField
    : invalidField.querySelector('input, select, textarea, button, [tabindex]'))
  const target = control ?? invalidField
  target.scrollIntoView({ behavior: 'smooth', block: 'center' })
  target.focus({ preventScroll: true })
}

onBeforeRouteLeave(() => {
  if (saving.value || !hasUnsavedChanges.value) return true
  return window.confirm('Isian belum disimpan. Yakin meninggalkan halaman ini?')
})

onMounted(async () => {
  await Promise.all([
    loadClassifications(),
    isEdit ? loadExisting() : loadAgendaPreview(),
  ])
  initialSnapshot.value = currentSnapshot()
})
</script>

<template>
  <div class="sev-page">
    <PageHeader
      :title="isEdit ? 'Ubah Surat Masuk' : 'Catat Surat Masuk'"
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

    <form ref="formElement" v-else class="sev-doc-frame sev-form" novalidate @submit.prevent="handleSubmit">
      <div class="sev-form__body">
      <div v-if="formError" class="sev-alert" role="alert">{{ formError }}</div>

      <fieldset class="sev-incoming-section">
        <legend class="sev-field__label">Data surat</legend>
        <div class="sev-form__grid sev-incoming-core">
        <TextInput
          v-model="form.sender"
          label="Pengirim atau instansi"
          placeholder="Nama pengirim atau instansi"
          required
          :error="fieldErrors.sender || ''"
        />
        <TextInput
          v-model="form.letter_number"
          label="Nomor surat"
          placeholder="Nomor sesuai surat dari pengirim"
          required
          :error="fieldErrors.letter_number || ''"
        />
        <TextInput
          v-model="form.letter_date"
          label="Tanggal surat"
          type="date"
          hint="Tanggal yang tercetak pada surat dari pengirim."
          required
          :error="fieldErrors.letter_date || ''"
        />
        <TextInput
          v-model="form.received_date"
          label="Tanggal diterima"
          type="date"
          hint="Tanggal surat diterima atau dicatat oleh sekolah."
          required
          :error="fieldErrors.received_date || ''"
        />
        <TextInput
          v-model="form.subject"
          label="Perihal"
          placeholder="Ringkasan isi surat"
          class="sev-incoming-subject"
          required
          :error="fieldErrors.subject || ''"
        />
        </div>
        <div class="sev-incoming-agenda">
          <span class="sev-field__label">Nomor agenda otomatis</span>
          <p class="sev-doc-number">{{ isEdit ? form.registration_number : agendaPreview || 'Dibuat saat surat dicatat' }}</p>
          <p class="sev-caption">Nomor final dibuat saat surat dicatat.</p>
          <p v-if="agendaPreviewError" class="sev-field__error" role="alert">
            Pratinjau nomor agenda gagal dimuat. {{ agendaPreviewError }}
            <button type="button" class="sev-retry" @click="loadAgendaPreview">Coba lagi</button>
          </p>
        </div>
      </fieldset>

      <fieldset class="sev-incoming-section">
        <legend class="sev-field__label">Pengarsipan</legend>
        <ClassificationPicker
          v-model="form.classification_code_id"
          label="Kategori dan klasifikasi arsip (opsional)"
          hint="Pilih kategori, lalu klasifikasi yang paling sesuai."
          :classifications="classificationCodes"
          :error="fieldErrors.classification_code_id || ''"
        />
        <p v-if="classificationLoadError" class="sev-field__error" role="alert">
          Kategori dan klasifikasi arsip tidak dapat dimuat. {{ classificationLoadError }}
          <button type="button" class="sev-retry" @click="loadClassifications">Coba lagi</button>
        </p>
        <AppSelect
          v-model="form.letter_nature"
          label="Sifat surat"
          placeholder="Pilih sifat surat"
          required
          :options="[
            { value: 'normal', label: 'Biasa' },
            { value: 'very_urgent', label: 'Sangat segera (SS)' },
            { value: 'urgent', label: 'Segera (S)' },
            { value: 'confidential', label: 'Rahasia (R)' },
          ]"
          :error="fieldErrors.letter_nature || ''"
        />
      </fieldset>

      <fieldset class="sev-incoming-section">
        <legend class="sev-field__label">Lampiran dan catatan</legend>
        <div class="sev-form__file" :class="{ 'has-error': fieldErrors.file }">
          <p class="sev-field__label">Lampiran berkas (opsional)</p>
          <FileUploader
            accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
            label="Pilih atau letakkan berkas"
            hint="PDF, DOC, DOCX, JPG, atau PNG · maksimal 10 MB"
            :max-size-mb="10"
            :error="fieldErrors.file || ''"
            @files-selected="onFilesSelected"
            @files-cleared="pickedFile = null"
          />
          <div v-if="isEdit && existingFile && !pickedFile" class="sev-existing-file">
            <span>Berkas saat ini: <strong>{{ existingFile.name }}</strong></span>
            <AppButton
              type="button"
              :variant="removeFile ? 'secondary' : 'ghost'"
              size="sm"
              @click="removeFile = !removeFile"
            >
              {{ removeFile ? 'Batalkan hapus berkas' : 'Hapus berkas' }}
            </AppButton>
          </div>
        </div>
        <AppTextarea
          v-model="form.description"
          label="Keterangan (opsional)"
          placeholder="Catatan tambahan"
          :rows="2"
          :error="fieldErrors.description || ''"
        />
      </fieldset>

      <div class="sev-form__actions sev-form__actions--sticky">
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
.sev-form { overflow: visible; }
.sev-form__body { padding: var(--space-md); display: flex; flex-direction: column; gap: var(--space-xs); }
.sev-form__loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-form__grid { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-sm); }
.sev-incoming-section { display: flex; flex-direction: column; gap: var(--space-sm); min-width: 0; padding: var(--space-md); border: 1px solid var(--border); border-radius: var(--radius-md); }
.sev-incoming-section legend { padding: 0 var(--space-xs); }
.sev-incoming-subject { grid-column: 1 / -1; }
.sev-incoming-agenda { display: flex; flex-direction: column; gap: var(--space-2xs); padding-top: var(--space-xs); border-top: 1px solid var(--divider); }
.sev-incoming-agenda p { margin: 0; }
.sev-alert {
  margin: 0; padding: var(--space-sm) var(--space-md);
  border-radius: var(--radius-md); font-size: var(--text-sm);
  border: 1px solid var(--danger-border); background: var(--danger-soft); color: var(--danger);
}
.sev-form__file { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-field__label { font-size: var(--text-sm); font-weight: var(--font-medium); color: var(--text-primary); margin: 0; }
.sev-field__error { margin: 0; font-size: var(--text-xs); color: var(--danger); font-weight: var(--font-medium); }
.sev-retry { border: 0; padding: 0; background: none; color: inherit; font: inherit; text-decoration: underline; cursor: pointer; }
.sev-existing-file {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-sm); flex-wrap: wrap;
  font-size: var(--text-sm); background: var(--surface-muted);
  border: 1px solid var(--border); border-radius: var(--radius-md);
  padding: var(--space-sm) var(--space-md);
}
.sev-form__actions { display: flex; justify-content: flex-end; gap: var(--space-xs); flex-wrap: wrap; }
.sev-form__actions--sticky { position: sticky; bottom: 0; z-index: 5; margin-top: var(--space-xs); padding: var(--space-sm) 0; border-top: 1px solid var(--border); background: var(--surface); }
@media (max-width: 640px) {
  .sev-form__grid { grid-template-columns: 1fr; }
  .sev-form__body { padding: var(--space-md); }
  .sev-form__actions { display: grid; grid-template-columns: 1fr 1fr; }
  .sev-form__actions > * { min-width: 0; }
}
</style>
