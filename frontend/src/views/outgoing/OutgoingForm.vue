<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import { createOutgoingLetter, getNextOutgoingNumbers, getOutgoingLetter, getTemplate, listTemplates, updateOutgoingLetter } from '@/api/outgoing'
import { listAllClassifications } from '@/api/archive'
import AppButton from '@/components/AppButton.vue'
import ClassificationPicker from '@/components/ClassificationPicker.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import AppTextarea from '@/components/AppTextarea.vue'
import EmptyState from '@/components/EmptyState.vue'
import OutgoingLetterSheet from '@/components/OutgoingLetterSheet.vue'
import PageHeader from '@/components/PageHeader.vue'
import TextInput from '@/components/TextInput.vue'

const route = useRoute()
const router = useRouter()

const isEdit = !!route.params.id

const form = ref({
  registration_number: '',
  subject: '',
  priority: 'normal',
  content: '',
  introductory_text: '',
  closing_text: '',
  classification_code_id: '',
  security_classification: 'B',
  recipient_name: '',
  recipient_position: '',
  recipient_institution: '',
  recipient_address: '',
  recipient_alignment: 'left',
  attachment_note: '',
})

const templates = ref([])
const templateId = ref('')
const selectedTemplate = ref(null)
const templateLoading = ref(false)
const placeholderValues = ref({})
let templateLoadSequence = 0
const classificationCodes = ref([])
const numberPreview = ref(null)
const attachments = ref([])
const existingAttachments = ref([])

const fieldErrors = ref({})
const formError = ref('')
const formElement = ref(null)
const saving = ref(false)
const loading = ref(isEdit || true)
const loadError = ref('')

const templateOptions = computed(() => [
  { value: '', label: 'Tanpa template — tulis bebas' },
  ...templates.value
    .filter((t) => t.status === 'active')
    .map((t) => ({ value: String(t.id), label: t.name })),
])

function placeholderLabel(key) {
  const words = key.toLowerCase().split('_').filter(Boolean)
  const acronyms = { nip: 'NIP', spd: 'SPD' }
  const conjunctions = new Set(['dan', 'yang', 'di', 'ke', 'dengan', 'untuk'])
  const label = words.map((word, index) => {
    if (acronyms[word]) return acronyms[word]
    if (index > 0 && conjunctions.has(word)) return word
    return `${word.charAt(0).toUpperCase()}${word.slice(1)}`
  }).join(' ')

  return label
    .replace(/^Hari Tanggal$/, 'Hari dan tanggal')
    .replace(/^Waktu Tempat$/, 'Waktu dan tempat')
    .replace(/^Pangkat Golongan$/, 'Pangkat/golongan')
}

const previewContent = computed(() => {
  let body = form.value.content
  if (!isEdit && selectedTemplate.value) {
    body = selectedTemplate.value.body
    for (const [key, value] of Object.entries(placeholderValues.value)) {
      const pattern = new RegExp(`\\{\\{\\s*${key}\\s*\\}\\}`, 'g')
      body = body.replace(pattern, value ?? '')
    }
    const additionalContent = form.value.content.trim()
    if (additionalContent) body = `${body.trimEnd()}\n\n${additionalContent}`
  }
  return body
})

async function loadTemplates() {
  try {
    const { data } = await listTemplates({ per_page: 100 })
    templates.value = data.data ?? []
  } catch {
    templates.value = []
  }
}

async function loadTemplateDetail() {
  const sequence = ++templateLoadSequence
  formError.value = ''
  selectedTemplate.value = null
  placeholderValues.value = {}
  templateLoading.value = false
  if (!templateId.value) return
  templateLoading.value = true
  try {
    const { data } = await getTemplate(templateId.value)
    if (sequence !== templateLoadSequence) return
    selectedTemplate.value = data.data
    const values = {}
    for (const key of selectedTemplate.value.placeholders ?? []) values[key] = ''
    placeholderValues.value = values
  } catch (error) {
    if (sequence === templateLoadSequence) {
      formError.value = toApiError(error).message
    }
  } finally {
    if (sequence === templateLoadSequence) templateLoading.value = false
  }
}

watch(templateId, loadTemplateDetail)
watch([() => form.value.classification_code_id, () => form.value.security_classification], async ([id, security]) => {
  numberPreview.value = null
  if (!id) return
  try {
    const { data } = await getNextOutgoingNumbers(id, security)
    numberPreview.value = data.data
  } catch {
    numberPreview.value = null
  }
})

async function loadExisting() {
  try {
    const { data } = await getOutgoingLetter(route.params.id)
    const letter = data.data
    form.value = {
      registration_number: letter.registration_number,
      classification_code_id: String(letter.classification_code_id ?? letter.classification_code?.id ?? ''),
      security_classification: letter.security_classification || 'B',
      subject: letter.subject,
      priority: letter.priority,
      content: letter.content,
      introductory_text: letter.introductory_text ?? '',
      closing_text: letter.closing_text ?? '',
      recipient_name: letter.recipient_name ?? '',
      recipient_position: letter.recipient_position ?? '',
      recipient_institution: letter.recipient_institution ?? '',
      recipient_address: letter.recipient_address ?? '',
      recipient_alignment: letter.recipient_alignment || 'left',
      attachment_note: letter.attachment_note ?? '',
    }
    existingAttachments.value = letter.attachments ?? []
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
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
  if (!isEdit && templateId.value && (
    templateLoading.value || String(selectedTemplate.value?.id ?? '') !== String(templateId.value)
  )) {
    formError.value = 'Tunggu sampai detail template selesai dimuat, lalu coba simpan kembali.'
    return
  }
  saving.value = true
  try {
    if (isEdit) {
      await updateOutgoingLetter(route.params.id, buildFormData())
      router.push(`/app/surat-keluar/${route.params.id}`)
    } else {
      const payload = buildFormData()
      if (templateId.value) {
        payload.append('template_id', String(Number(templateId.value)))
        for (const [key, value] of Object.entries(placeholderValues.value)) {
          payload.append(`placeholder_values[${key}]`, value ?? '')
        }
      } else {
        payload.set('content', form.value.content)
      }
      const { data } = await createOutgoingLetter(payload)
      router.push(`/app/surat-keluar/${data.data.id}`)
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
  const control = invalidField.matches('input, select, textarea, button, [tabindex]')
    ? invalidField
    : invalidField.querySelector('input, select, textarea, button, [tabindex]')
  const target = control ?? invalidField
  target.scrollIntoView({ behavior: 'smooth', block: 'center' })
  target.focus({ preventScroll: true })
}

function buildFormData() {
  const payload = new FormData()
  for (const [key, value] of Object.entries(form.value)) {
    if (key === 'registration_number') continue
    payload.append(key, value ?? '')
  }
  for (const file of attachments.value) payload.append('attachments[]', file)
  return payload
}

function onAttachmentsSelected(event) {
  attachments.value = Array.from(event.target.files ?? [])
}

onMounted(async () => {
  try {
    classificationCodes.value = await listAllClassifications({ active_only: true })
  } catch {
    classificationCodes.value = []
  }
  await loadTemplates()
  if (isEdit) await loadExisting()
  else loading.value = false
})
</script>

<template>
  <div class="sev-page">
    <PageHeader
      :title="isEdit ? 'Ubah Draf Surat' : 'Buat Surat Keluar'"
      :breadcrumb="[
        { label: 'Surat Keluar', to: '/app/surat-keluar' },
        { label: isEdit ? 'Ubah' : 'Baru' },
      ]"
      back-to="/app/surat-keluar"
    />

    <div v-if="loading" class="sev-loading" aria-label="Memuat formulir">
      <AppSkeleton height="2.5rem" />
      <AppSkeleton height="2.5rem" />
      <AppSkeleton height="8rem" />
    </div>

    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="secondary" to="/app/surat-keluar">Kembali</AppButton></template>
      </EmptyState>
    </div>

    <form ref="formElement" v-else class="sev-doc-frame sev-form" novalidate @submit.prevent="handleSubmit">
      <div class="sev-outgoing-layout">
      <div class="sev-form__body">
      <div v-if="formError" class="sev-alert" role="alert">{{ formError }}</div>

      <AppSelect
        v-if="!isEdit"
        v-model="templateId"
        label="Template surat"
        :options="templateOptions"
        :error="fieldErrors.template_id || ''"
      />

      <div class="sev-number-section">
        <div class="sev-number-preview">
          <span class="sev-field__label">Nomor surat resmi (otomatis)</span>
          <p class="sev-doc-number">{{ isEdit ? '—' : numberPreview?.letter_number || '—' }}</p>
          <p class="sev-caption">Dibuat berdasarkan klasifikasi arsip dan tingkat keamanan yang dipilih.</p>
        </div>
        <ClassificationPicker
          v-model="form.classification_code_id"
          label="Klasifikasi urusan arsip"
          required
          :classifications="classificationCodes"
          :error="fieldErrors.classification_code_id || ''"
        />
        <AppSelect
          v-model="form.security_classification"
          label="Tingkat keamanan naskah"
          :options="[
            { value: 'B', label: 'Biasa / terbuka' },
            { value: 'T', label: 'Terbatas' },
            { value: 'R', label: 'Rahasia' },
            { value: 'SR', label: 'Sangat rahasia' },
          ]"
        />
      </div>

      <TextInput
        v-model="form.attachment_note"
        label="Lampiran"
        placeholder="Contoh: 1 berkas"
        :error="fieldErrors.attachment_note || ''"
      />
      <label class="sev-field" :class="{ 'has-error': fieldErrors.attachments || Object.keys(fieldErrors).some((key) => key.startsWith('attachments.')) }">
        <span class="sev-field__label">Berkas lampiran (PDF, DOCX, JPG, PNG; maks. 10 MB/berkas)</span>
        <input type="file" accept=".pdf,.docx,.jpg,.jpeg,.png" multiple @change="onAttachmentsSelected">
        <span v-if="attachments.length" class="sev-caption">{{ attachments.map((file) => file.name).join(', ') }}</span>
        <span v-else-if="existingAttachments.length" class="sev-caption">
          Terlampir: {{ existingAttachments.map((file) => file.name).join(', ') }}
        </span>
        <span v-if="fieldErrors.attachments" class="sev-field__error" role="alert">{{ fieldErrors.attachments }}</span>
      </label>

      <TextInput
        v-model="form.subject"
        label="Perihal"
        placeholder="Perihal surat keluar"
        required
        :error="fieldErrors.subject || ''"
      />

      <fieldset class="sev-recipient-fields">
        <legend class="sev-field__label">Alamat tujuan (Kepada Yth.)</legend>
        <TextInput v-model="form.recipient_name" label="Nama penerima" :error="fieldErrors.recipient_name || ''" />
        <TextInput v-model="form.recipient_position" label="Jabatan penerima" :error="fieldErrors.recipient_position || ''" />
        <TextInput v-model="form.recipient_institution" label="Nama perusahaan/instansi" :error="fieldErrors.recipient_institution || ''" />
        <AppTextarea v-model="form.recipient_address" label="Alamat" :rows="2" :error="fieldErrors.recipient_address || ''" />
        <AppSelect
          v-model="form.recipient_alignment"
          label="Posisi alamat dalam"
          :options="[
            { value: 'left', label: 'Rata kiri' },
            { value: 'right', label: 'Rata kanan' },
          ]"
          :error="fieldErrors.recipient_alignment || ''"
        />
      </fieldset>

      <AppTextarea
        v-model="form.introductory_text"
        label="Pembuka (opsional)"
        :rows="3"
        :error="fieldErrors.introductory_text || ''"
      />

      <div v-if="!isEdit && selectedTemplate" class="sev-placeholders" :class="{ 'has-error': Object.keys(fieldErrors).some((key) => key.startsWith('placeholder_values')) }">
        <p class="sev-field__label">Isian template (bagian isi surat)</p>
        <p v-if="templateLoading" class="sev-caption" role="status">Memuat isian template…</p>
        <div class="sev-form__grid">
          <TextInput
            v-for="key in selectedTemplate.placeholders ?? []"
            :key="key"
            v-model="placeholderValues[key]"
            :label="placeholderLabel(key)"
            :placeholder="`Masukkan ${placeholderLabel(key).toLowerCase()}…`"
          />
        </div>
        <p v-if="fieldErrors.placeholder_values" class="sev-field__error" role="alert">{{ fieldErrors.placeholder_values }}</p>
      </div>

      <AppTextarea
        v-model="form.content"
        :label="templateId && !isEdit ? 'Tambahan isi surat (opsional)' : 'Isi / body surat'"
        :placeholder="templateId && !isEdit ? 'Tambahan paragraf…' : 'Tulis isi surat…'"
        :rows="6"
        :required="!templateId || isEdit"
        :error="fieldErrors.content || ''"
      />

      <AppTextarea
        v-model="form.closing_text"
        label="Penutup (opsional)"
        :rows="3"
        :error="fieldErrors.closing_text || ''"
      />

      <fieldset class="sev-additional-fields">
        <legend class="sev-field__label">Informasi internal</legend>
        <div class="sev-field">
          <span class="sev-field__label">Nomor agenda internal</span>
          <p class="sev-doc-number">{{ isEdit ? form.registration_number : numberPreview?.registration_number || '—' }}</p>
        </div>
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
      </fieldset>

      <div class="sev-form__actions">
        <AppButton variant="secondary" to="/app/surat-keluar">Batal</AppButton>
        <AppButton type="submit" variant="primary" :loading="saving">
          {{ isEdit ? 'Simpan perubahan' : 'Simpan sebagai draf' }}
        </AppButton>
      </div>
      </div>
      <aside class="sev-form-preview" aria-label="Pratinjau surat langsung">
        <OutgoingLetterSheet
          :registration-number="isEdit ? form.registration_number : numberPreview?.registration_number"
          :letter-number="isEdit ? '' : numberPreview?.letter_number"
          :subject="form.subject"
          :content="previewContent"
          :introductory-text="form.introductory_text"
          :closing-text="form.closing_text"
          :recipient-name="form.recipient_name"
          :recipient-position="form.recipient_position"
          :recipient-institution="form.recipient_institution"
          :recipient-address="form.recipient_address"
          :recipient-alignment="form.recipient_alignment"
          :attachment-note="form.attachment_note"
        />
      </aside>
      </div>
    </form>
  </div>
</template>

<style scoped>
.sev-form { overflow: visible; }
.sev-outgoing-layout { display: grid; grid-template-columns: minmax(22rem, 0.92fr) minmax(0, 1.08fr); align-items: start; }
.sev-form__body { min-width: 0; padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-form-preview {
  position: sticky;
  top: 5rem;
  max-height: calc(100svh - 5.5rem);
  min-width: 0;
  overflow: auto;
  padding: var(--space-md);
  border-left: 1px solid var(--border);
  background: var(--surface-muted);
}
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-form__grid { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-sm); }
.sev-alert {
  margin: 0; padding: var(--space-sm) var(--space-md);
  border-radius: var(--radius-md); font-size: var(--text-sm);
  border: 1px solid var(--danger-border); background: var(--danger-soft); color: var(--danger);
}
.sev-placeholders { display: flex; flex-direction: column; gap: var(--space-xs); }
.sev-recipient-fields { display: grid; gap: var(--space-sm); padding: var(--space-md); border: 1px solid var(--border); border-radius: var(--radius-md); }
.sev-recipient-fields legend { padding: 0 var(--space-xs); }
.sev-field__label { font-size: var(--text-sm); font-weight: var(--font-medium); color: var(--text-primary); margin: 0; }
.sev-field__error { margin: 0; font-size: var(--text-xs); color: var(--danger); font-weight: var(--font-medium); }
.sev-form__actions { display: flex; justify-content: flex-end; gap: var(--space-xs); flex-wrap: wrap; }
@media (max-width: 1100px) {
  .sev-outgoing-layout { grid-template-columns: 1fr; }
  .sev-form-preview { position: static; max-height: none; border-left: 0; border-top: 1px solid var(--border); }
}
@media (max-width: 640px) {
  .sev-form__grid { grid-template-columns: 1fr; }
  .sev-form__body { padding: var(--space-md); }
  .sev-form__actions { display: grid; grid-template-columns: 1fr 1fr; }
  .sev-form__actions > * { min-width: 0; }
}
</style>
