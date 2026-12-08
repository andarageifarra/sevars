<script setup>
import { Download } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import {
  createOutgoingLetter,
  getNextOutgoingNumbers,
  getOutgoingLetter,
  getOutgoingWordPreview,
  listTemplates,
  submitOutgoingLetter,
  updateOutgoingLetter,
} from '@/api/outgoing'
import { listAllCategories, listAllClassifications } from '@/api/archive'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import ClassificationPicker from '@/components/ClassificationPicker.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import EmptyState from '@/components/EmptyState.vue'
import LoadingOverlay from '@/components/LoadingOverlay.vue'
import PageHeader from '@/components/PageHeader.vue'
import TextInput from '@/components/TextInput.vue'

const route = useRoute()
const router = useRouter()
const isEdit = computed(() => Boolean(route.params.id))

function localDateValue() {
  const date = new Date()
  const offset = date.getTimezoneOffset() * 60000
  return new Date(date.getTime() - offset).toISOString().slice(0, 10)
}

const form = ref({
  template_id: '',
  category_id: '',
  classification_code_id: '',
  registration_number: '',
  letter_number: '',
  subject: '',
  recipient_name: '',
  recipient_position: '',
  recipient_institution: '',
  recipient_address: '',
  letter_date: localDateValue(),
  placeholder_values: {},
})
const templates = ref([])
const selectedTemplate = ref(null)
const selectedVariant = ref('')
const categories = ref([])
const classificationCodes = ref([])
const agendaPreview = ref('')
const officialNumberPreview = ref('')
const agendaPreviewError = ref('')
const agendaPreviewLoading = ref(false)
const loading = ref(true)
const saving = ref(false)
const downloading = ref(false)
const loadError = ref('')
const formError = ref('')
const fieldErrors = ref({})
const initialSnapshot = ref(null)
const showLeaveConfirmation = ref(false)
let resolveLeaveConfirmation = null
let agendaRequestSequence = 0
let agendaRequestController = null
const savedAgendaMetadata = ref(null)

const templateOptions = computed(() => templates.value
  .filter((template) => template.status === 'active' && template.metadata?.word_template_path)
  .flatMap((template) => {
    const templateName = template.metadata.word_template_original_name?.replace(/\.docx$/i, '')
      || template.metadata.word_template_path.split(/[\\/]/).pop()?.replace(/\.docx$/i, '')
      || template.name
    const variants = template.document_variants ?? []
    const choices = variants.length ? variants : [{ id: '', label: '' }]

    return choices.map((variant) => ({
      value: `${template.id}:${variant.id}`,
      templateId: String(template.id),
      variantId: String(variant.id ?? ''),
      label: variant.label ? `${templateName} — ${variant.label}` : templateName,
      placeholders: template.placeholders ?? [],
    }))
  }))
const selectedTemplateOption = computed({
  get: () => selectedTemplate.value?.value ?? '',
  set: (value) => selectTemplate(templateOptions.value.find((option) => option.value === value) ?? null),
})
const systemPlaceholders = new Set([
  'letter_number', 'nomor_surat', 'nomor', 'registration_number', 'agenda_number',
  'subject', 'perihal', 'recipient', 'recipient_name', 'penerima', 'recipient_position',
  'recipient_institution', 'recipient_address', 'date', 'issued_date', 'tanggal',
  'tanggal_surat', 'letter_date', 'content', 'body', 'isi',
])
const customPlaceholders = computed(() => (selectedTemplate.value?.placeholders ?? [])
  .filter((name) => !systemPlaceholders.has(name)))
const canSave = computed(() => Boolean(
  form.value.category_id
  && form.value.classification_code_id
  && form.value.subject.trim()
  && selectedTemplate.value,
))
const categoryOptions = computed(() => {
  const categoriesById = new Map(categories.value.map((category) => [String(category.id), category]))
  return categories.value.map((category) => {
    const path = []
    const visited = new Set()
    let current = category
    while (current && !visited.has(String(current.id))) {
      visited.add(String(current.id))
      path.unshift(`${current.code ? `${current.code} — ` : ''}${current.name}`)
      current = current.parent_id === null || current.parent_id === undefined
        ? null
        : categoriesById.get(String(current.parent_id))
    }

    return { value: String(category.id), label: path.join(' / ') }
  })
})
const displayedAgendaNumber = computed(() => {
  const currentMetadata = JSON.stringify(form.value.classification_code_id)
  if (isEdit.value && savedAgendaMetadata.value === currentMetadata) return form.value.registration_number
  if (agendaPreviewLoading.value) return 'Menghitung nomor…'
  return agendaPreview.value
})
const hasUnsavedChanges = computed(() => initialSnapshot.value !== null
  && initialSnapshot.value !== currentSnapshot())

function currentSnapshot() {
  return JSON.stringify(form.value)
}

function emptyPlaceholderValues(template) {
  return Object.fromEntries((template.placeholders ?? [])
    .filter((name) => !systemPlaceholders.has(name))
    .map((name) => [name, '']))
}

function placeholderLabel(name) {
  return name.replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())
}

async function loadAgendaPreview() {
  const sequence = ++agendaRequestSequence
  agendaRequestController?.abort()
  agendaRequestController = null
  agendaPreviewError.value = ''
  agendaPreviewLoading.value = false
  officialNumberPreview.value = ''

  if (!form.value.category_id || !form.value.classification_code_id) {
    agendaPreview.value = ''
    officialNumberPreview.value = ''
    return
  }

  const controller = new AbortController()
  agendaRequestController = controller
  agendaPreview.value = ''
  agendaPreviewLoading.value = true

  try {
    const { data } = await getNextOutgoingNumbers(
      form.value.classification_code_id,
      'B',
      form.value.category_id,
      controller.signal,
    )
    if (sequence === agendaRequestSequence) {
      agendaPreview.value = data.data.registration_number
      officialNumberPreview.value = data.data.letter_number
    }
  } catch (error) {
    if (sequence === agendaRequestSequence && !controller.signal.aborted) {
      agendaPreviewError.value = toApiError(error).message
    }
  } finally {
    if (sequence === agendaRequestSequence && agendaRequestController === controller) {
      agendaRequestController = null
      agendaPreviewLoading.value = false
    }
  }
}

watch(
  [() => form.value.category_id, () => form.value.classification_code_id],
  loadAgendaPreview,
)

async function loadExisting() {
  const { data } = await getOutgoingLetter(route.params.id, { skipGlobalLoading: true })
  const letter = data.data
  form.value = {
    template_id: String(letter.template?.id ?? ''),
    category_id: String(letter.category_id ?? letter.category?.id ?? ''),
    classification_code_id: String(letter.classification_code_id ?? letter.classification_code?.id ?? ''),
    registration_number: letter.registration_number ?? '',
    letter_number: letter.letter_number ?? '',
    subject: letter.subject ?? '',
    recipient_name: letter.recipient_name ?? '',
    recipient_position: letter.recipient_position ?? '',
    recipient_institution: letter.recipient_institution ?? '',
    recipient_address: letter.recipient_address ?? '',
    letter_date: letter.placeholder_values?.letter_date ?? localDateValue(),
    placeholder_values: letter.placeholder_values ?? {},
  }
  const templateId = form.value.template_id
  const template = templateOptions.value.find((option) => (
    option.templateId === templateId
    && option.variantId === String(letter.template_variant ?? '')
  )) ?? templateOptions.value.find((option) => option.templateId === templateId)
  selectedTemplate.value = template ?? null
  savedAgendaMetadata.value = JSON.stringify(form.value.classification_code_id)
  selectedVariant.value = template?.variantId ?? ''
}

async function handleSubmit(action = 'draft') {
  if (saving.value) return
  fieldErrors.value = {}
  formError.value = ''
  if (!form.value.template_id || !form.value.category_id || !form.value.classification_code_id || !form.value.subject.trim()) {
    formError.value = 'Pilih kategori arsip, klasifikasi, template, dan perihal sebelum menyimpan.'
    return
  }

  saving.value = true
  try {
    const payload = new FormData()
    payload.append('template_id', form.value.template_id)
    if (selectedVariant.value) payload.append('template_variant', selectedVariant.value)
    payload.append('category_id', form.value.category_id)
    payload.append('classification_code_id', form.value.classification_code_id)
    payload.append('subject', form.value.subject)
    payload.append('recipient_name', form.value.recipient_name)
    payload.append('recipient_position', form.value.recipient_position)
    payload.append('recipient_institution', form.value.recipient_institution)
    payload.append('recipient_address', form.value.recipient_address)
    payload.append('letter_date', form.value.letter_date)
    Object.entries(form.value.placeholder_values).forEach(([key, value]) => {
      payload.append(`placeholder_values[${key}]`, value ?? '')
    })
    let letterId
    if (isEdit.value) {
      letterId = route.params.id
      await updateOutgoingLetter(letterId, payload)
    } else {
      const { data } = await createOutgoingLetter(payload)
      letterId = data.data.id
      if (action === 'submit') {
        initialSnapshot.value = currentSnapshot()
        await router.replace(`/app/surat-keluar/${letterId}/ubah`)
      }
    }

    if (action === 'submit') {
      await submitOutgoingLetter(letterId)
    }
    initialSnapshot.value = currentSnapshot()
    await router.push(`/app/surat-keluar/${letterId}`)
  } catch (error) {
    const apiError = toApiError(error)
    fieldErrors.value = Object.fromEntries(
      Object.entries(apiError.errors || {}).map(([key, messages]) => [key, messages?.[0] ?? 'Tidak valid.']),
    )
    formError.value = apiError.status === 422 ? 'Periksa kembali metadata dan isi dokumen.' : apiError.message
  } finally {
    saving.value = false
  }
}

async function downloadWordPreview() {
  if (downloading.value) return
  downloading.value = true
  formError.value = ''
  try {
    const { data } = await getOutgoingWordPreview({
      template_id: form.value.template_id,
      template_variant: selectedVariant.value,
      classification_code_id: form.value.classification_code_id,
      subject: form.value.subject,
      recipient_name: form.value.recipient_name,
      recipient_position: form.value.recipient_position,
      recipient_institution: form.value.recipient_institution,
      recipient_address: form.value.recipient_address,
      letter_date: form.value.letter_date,
      placeholder_values: form.value.placeholder_values,
    })
    const url = URL.createObjectURL(new Blob([data], {
      type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    }))
    const link = document.createElement('a')
    link.href = url
    link.download = 'surat-keluar.docx'
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
  } catch (error) {
    formError.value = toApiError(error).message
  } finally {
    downloading.value = false
  }
}

function cancelLeave() {
  showLeaveConfirmation.value = false
  resolveLeaveConfirmation?.(false)
  resolveLeaveConfirmation = null
}

function confirmLeave() {
  showLeaveConfirmation.value = false
  resolveLeaveConfirmation?.(true)
  resolveLeaveConfirmation = null
}

onBeforeRouteLeave(() => {
  if (saving.value || !hasUnsavedChanges.value) return true
  showLeaveConfirmation.value = true
  return new Promise((resolve) => {
    resolveLeaveConfirmation = resolve
  })
})

onMounted(async () => {
  try {
    const [{ data: templateResponse }, classifications, categoryData] = await Promise.all([
      listTemplates({ per_page: 100 }, { skipGlobalLoading: true }),
      listAllClassifications({ active_only: true }, { skipGlobalLoading: true }),
      listAllCategories({}, { skipGlobalLoading: true }),
    ])
    templates.value = templateResponse.data ?? []
    classificationCodes.value = classifications
    categories.value = categoryData
    if (isEdit.value) await loadExisting()
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
    initialSnapshot.value = currentSnapshot()
  }
})

function selectTemplate(option) {
  const nextId = option?.templateId ?? ''
  const nextVariant = option?.variantId ?? ''
  if (nextId === form.value.template_id && nextVariant === selectedVariant.value) return

  formError.value = ''

  if (!nextId) {
    selectedVariant.value = ''
    selectedTemplate.value = null
    form.value.placeholder_values = {}
    form.value.template_id = nextId
    return
  }

  const sameTemplate = form.value.template_id === nextId
  selectedVariant.value = nextVariant
  selectedTemplate.value = option
  form.value.template_id = nextId
  if (!sameTemplate) {
    form.value.placeholder_values = emptyPlaceholderValues(option)
  }
}

onBeforeUnmount(() => {
  agendaRequestSequence++
  agendaRequestController?.abort()
})
</script>

<template>
  <div class="sev-page outgoing-form-page">
    <PageHeader
      :title="isEdit ? 'Ubah Draf Surat' : 'Buat Surat Keluar'"
      hide-title
      :breadcrumb="[
        { label: 'Surat Keluar', to: '/app/surat-keluar' },
        { label: isEdit ? 'Ubah' : 'Baru' },
      ]"
      back-to="/app/surat-keluar"
    />

    <LoadingOverlay v-if="loading" />
    <EmptyState v-else-if="loadError" title="Gagal memuat data" :description="loadError">
      <template #action><AppButton variant="secondary" to="/app/surat-keluar">Kembali</AppButton></template>
    </EmptyState>

    <form v-else class="outgoing-form" @submit.prevent="handleSubmit('draft')">
      <div v-if="formError" class="outgoing-form__error" role="alert">{{ formError }}</div>
      <section class="outgoing-form__section" aria-labelledby="outgoing-fields-heading">
        <h2 id="outgoing-fields-heading">Data surat</h2>
        <div class="outgoing-form__fields">
          <AppSelect
            v-model="selectedTemplateOption"
            class="outgoing-form__wide"
            label="Template DOCX"
            placeholder="Pilih template surat"
            :options="templateOptions"
            :error="fieldErrors.template_id || ''"
            required
            :allow-empty="false"
          />
          <div class="outgoing-form__number" aria-live="polite">
            <span class="sev-field__label">Nomor surat</span>
            <strong>{{ form.letter_number || officialNumberPreview || 'Dibuat saat surat diterbitkan' }}</strong>
            <span>Nomor agenda: {{ displayedAgendaNumber || 'Pilih kategori dan klasifikasi' }}</span>
            <p v-if="agendaPreviewError" class="sev-field__error" role="alert">
              Gagal memuat nomor otomatis. {{ agendaPreviewError }}
              <button type="button" class="outgoing-form__retry" @click="loadAgendaPreview">Coba lagi</button>
            </p>
          </div>
          <AppSelect
            v-model="form.category_id"
            label="Kategori Arsip"
            placeholder="Pilih kategori arsip"
            :options="categoryOptions"
            required
            :error="fieldErrors.category_id || ''"
          />
          <ClassificationPicker
            v-model="form.classification_code_id"
            label="Klasifikasi Arsip"
            :classifications="classificationCodes"
            required
            :error="fieldErrors.classification_code_id || ''"
          />
          <TextInput
            v-model="form.subject"
            label="Perihal"
            placeholder="Ringkasan isi surat"
            required
            :error="fieldErrors.subject || ''"
          />
          <TextInput v-model="form.recipient_name" label="Nama penerima" />
          <TextInput v-model="form.recipient_position" label="Jabatan penerima" />
          <TextInput v-model="form.recipient_institution" label="Instansi penerima" />
          <TextInput v-model="form.recipient_address" label="Alamat penerima" />
          <label class="outgoing-form__plain-field">
            <span>Tanggal surat</span>
            <input v-model="form.letter_date" type="date">
          </label>
          <TextInput
            v-for="name in customPlaceholders"
            :key="name"
            v-model="form.placeholder_values[name]"
            :label="placeholderLabel(name)"
          />
        </div>
      </section>
      <EmptyState
        v-if="templateOptions.length === 0"
        title="Template surat belum tersedia"
        description="Tambahkan template DOCX melalui menu Template Surat untuk mulai menyusun surat keluar."
      />

      <div v-if="selectedTemplate" class="outgoing-form__actions">
        <AppButton
          type="button"
          variant="secondary"
          :loading="downloading"
          :disabled="!canSave"
          @click="downloadWordPreview"
        >
          <Download aria-hidden="true" /> Unduh Word (.docx)
        </AppButton>
        <AppButton
          type="button"
          variant="secondary"
          :loading="saving"
          :disabled="!canSave"
          @click="handleSubmit('draft')"
        >
          Simpan Draf
        </AppButton>
        <AppButton
          type="button"
          variant="primary"
          :loading="saving"
          :disabled="!canSave"
          @click="handleSubmit('submit')"
        >
          Ajukan
        </AppButton>
      </div>
    </form>
    <ConfirmDialog
      :open="showLeaveConfirmation"
      title="Perubahan belum disimpan"
      message="Ada perubahan yang belum disimpan. Apakah Anda yakin ingin meninggalkan halaman ini?"
      cancel-label="Batal"
      confirm-label="Tetap Tinggalkan"
      danger
      @close="cancelLeave"
      @confirm="confirmLeave"
    />
  </div>
</template>

<style scoped>
.outgoing-form {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}
.outgoing-form-page { gap: 0.45rem !important; }
.outgoing-form-page :deep(.sev-page-header) {
  padding-bottom: 0.2rem !important;
  border-bottom: 0 !important;
}
.outgoing-form-page :deep(.sev-breadcrumb ol) { margin-bottom: 0.125rem; }
.outgoing-form__section {
  min-width: 0;
  padding: 1rem;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: #fff;
}
.outgoing-form__section h2 {
  margin: 0 0 0.85rem;
  color: var(--text-primary, #1b2b3d);
  font-size: 1rem;
  line-height: 1.3;
}
.outgoing-form__fields {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.85rem 1rem;
}
.outgoing-form__wide,
.outgoing-form__number {
  grid-column: 1 / -1;
}
.outgoing-form__number {
  display: grid;
  gap: 0.2rem;
  padding: 0.7rem 0.85rem;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--surface-subtle, #f8fafc);
}
.outgoing-form__number strong { overflow-wrap: anywhere; }
.outgoing-form__number > span:last-of-type { color: var(--text-muted); font-size: var(--text-xs); }
.outgoing-form__number p { margin: 0.2rem 0 0; }
.outgoing-form__plain-field {
  display: grid;
  gap: 0.35rem;
  color: var(--text-primary);
  font-size: var(--text-sm);
}
.outgoing-form__plain-field input {
  width: 100%;
  min-width: 0;
  min-height: 2.375rem;
  padding: 0.5rem 0.75rem;
  border: 1px solid var(--rule-strong);
  border-radius: var(--radius-doc);
  background: var(--surface);
  color: var(--text-primary);
  font: inherit;
}
.outgoing-form__retry {
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  text-decoration: underline;
  cursor: pointer;
}
.outgoing-form__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.5rem;
}
.outgoing-form__error {
  padding: var(--space-sm) var(--space-md);
  border: 1px solid var(--danger-border);
  border-radius: var(--radius-md);
  background: var(--danger-soft);
  color: var(--danger);
}
@media (max-width: 700px) {
  .outgoing-form__fields { grid-template-columns: minmax(0, 1fr); }
  .outgoing-form__wide,
  .outgoing-form__number { grid-column: auto; }
  .outgoing-form__actions { justify-content: stretch; }
  .outgoing-form__actions :deep(.sev-btn) { flex: 1 1 100%; }
}
</style>
