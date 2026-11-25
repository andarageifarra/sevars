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
  getTemplate,
  listTemplates,
  submitOutgoingLetter,
  updateOutgoingLetter,
} from '@/api/outgoing'
import { listAllClassifications } from '@/api/archive'
import AppButton from '@/components/AppButton.vue'
import ClassificationPicker from '@/components/ClassificationPicker.vue'
import EmptyState from '@/components/EmptyState.vue'
import OutgoingDocumentEditor from '@/components/OutgoingDocumentEditor.vue'
import PageHeader from '@/components/PageHeader.vue'
import TextInput from '@/components/TextInput.vue'

const route = useRoute()
const router = useRouter()
const isEdit = computed(() => Boolean(route.params.id))

const form = ref({
  template_id: '',
  classification_code_id: '',
  subject: '',
  content: '',
})
const templates = ref([])
const selectedTemplate = ref(null)
const selectedVariant = ref('')
const classificationCodes = ref([])
const templateLoading = ref(false)
const loading = ref(true)
const saving = ref(false)
const downloading = ref(false)
const loadError = ref('')
const formError = ref('')
const fieldErrors = ref({})
const initialSnapshot = ref(null)
const templateDetailCache = new Map()
let templateLoadSequence = 0
let templateRequestController = null
let templatePrefetchController = null
let skipTemplateReset = false

const templateOptions = computed(() => templates.value
  .filter((template) => template.status === 'active' && template.metadata?.word_template_path)
  .map((template) => ({
    value: String(template.id),
    label: template.metadata.word_template_path.split(/[\\/]/).pop()?.replace(/\.docx$/i, '') || template.name,
    variants: template.document_variants ?? [],
  })))
const isSppd = computed(() => selectedTemplate.value?.metadata?.official_template_key === 'surat-perjalanan-dinas')
const hasUnsavedChanges = computed(() => initialSnapshot.value !== null
  && initialSnapshot.value !== currentSnapshot())

function currentSnapshot() {
  return JSON.stringify(form.value)
}

function escapeHtml(text) {
  return String(text).replace(/[&<>"']/g, (character) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;',
  })[character])
}

function normalizeContent(content) {
  const value = String(content ?? '')
  if (/<\s*(?:p|div|table|ol|ul|h[1-6])\b/i.test(value)) return value

  return value.split(/\r?\n/).map((line) => `<p>${escapeHtml(line) || '<br>'}</p>`).join('')
}

function templateDetailCacheKey(id, variant = '') {
  return `${id}:${variant || 'default'}`
}

async function preloadTemplateDetails(options, signal) {
  const entries = []
  const seen = new Set()
  for (const template of options) {
    if (template.status !== 'active' || !template.metadata?.word_template_path || seen.has(String(template.id))) continue
    seen.add(String(template.id))
    const variants = template.document_variants?.length
      ? template.document_variants.map((variant) => variant.id)
      : ['']
    for (const variant of variants) entries.push({ id: String(template.id), variant })
  }

  let nextEntry = 0
  const workers = Array.from({ length: Math.min(3, entries.length) }, async () => {
    while (nextEntry < entries.length) {
      const entry = entries[nextEntry++]
      const cacheKey = templateDetailCacheKey(entry.id, entry.variant)
      if (templateDetailCache.has(cacheKey)) continue
      try {
        const { data } = await getTemplate(entry.id, {
          params: entry.variant ? { variant: entry.variant } : {},
          signal,
        })
        if (signal.aborted) return
        templateDetailCache.set(cacheKey, data.data)
      } catch (error) {
        if (signal.aborted) return
        console.warn(`Preload master template ${entry.id} gagal:`, toApiError(error).message)
      }
    }
  })
  await Promise.all(workers)
}

async function loadTemplateDetail(id, replaceContent = true, variant = '') {
  const sequence = ++templateLoadSequence
  templateRequestController?.abort()
  templateRequestController = null
  formError.value = ''
  if (!id) {
    selectedTemplate.value = null
    if (replaceContent) form.value.content = ''
    templateLoading.value = false
    return
  }

  const cached = templateDetailCache.get(templateDetailCacheKey(id, variant))
  if (cached) {
    selectedTemplate.value = cached
    if (replaceContent) {
      if (cached.metadata?.word_template_path && !cached.document_html?.trim()) {
        formError.value = 'Isi format surat tidak tersedia. Muat ulang halaman atau hubungi administrator.'
      } else {
        form.value.content = cached.document_html || normalizeContent(cached.body)
      }
    }
    templateLoading.value = false
    return
  }

  const controller = new AbortController()
  templateRequestController = controller
  selectedTemplate.value = null
  templateLoading.value = true
  if (replaceContent) form.value.content = ''

  try {
    const { data } = await getTemplate(id, {
      params: variant ? { variant } : {},
      signal: controller.signal,
    })
    if (sequence !== templateLoadSequence) return
    selectedTemplate.value = data.data
    templateDetailCache.set(templateDetailCacheKey(id, variant), data.data)
    if (replaceContent) {
      const masterContent = data.data.document_html
      if (data.data.metadata?.word_template_path && !masterContent?.trim()) {
        formError.value = 'Isi format surat tidak tersedia. Muat ulang halaman atau hubungi administrator.'
        return
      }
      form.value.content = masterContent || normalizeContent(data.data.body)
    }
  } catch (error) {
    if (sequence === templateLoadSequence && !controller.signal.aborted) {
      formError.value = toApiError(error).message
    }
  } finally {
    if (sequence === templateLoadSequence) {
      templateLoading.value = false
      if (templateRequestController === controller) templateRequestController = null
    }
  }
}

async function reloadMasterDocument() {
  if (!form.value.template_id || templateLoading.value || !selectedTemplate.value) return
  if (!window.confirm('Isi dokumen saat ini akan diganti dengan isi bawaan format surat. Lanjutkan?')) return
  await loadTemplateDetail(form.value.template_id, true, selectedVariant.value)
}

watch(() => form.value.template_id, async (id) => {
  const shouldReset = !skipTemplateReset
  skipTemplateReset = false
  await loadTemplateDetail(id, shouldReset, selectedVariant.value)
})

async function loadExisting() {
  const { data } = await getOutgoingLetter(route.params.id)
  const letter = data.data
  form.value = {
    template_id: String(letter.template?.id ?? ''),
    classification_code_id: String(letter.classification_code_id ?? letter.classification_code?.id ?? ''),
    subject: letter.subject ?? '',
    content: normalizeContent(letter.content),
  }
  selectedVariant.value = templateOptions.value
    .find((template) => template.value === form.value.template_id)?.variants[0]?.id ?? ''
  skipTemplateReset = true
}

async function handleSubmit(action = 'draft') {
  if (saving.value) return
  fieldErrors.value = {}
  formError.value = ''
  if (!form.value.template_id || !form.value.classification_code_id || !form.value.subject.trim() || !form.value.content.trim()) {
    formError.value = 'Pilih template, klasifikasi arsip, perihal, dan isi dokumen sebelum menyimpan.'
    return
  }
  if (templateLoading.value) {
    formError.value = 'Tunggu sampai template selesai dimuat.'
    return
  }

  saving.value = true
  try {
    const payload = new FormData()
    payload.append('template_id', form.value.template_id)
    payload.append('classification_code_id', form.value.classification_code_id)
    payload.append('subject', form.value.subject)
    payload.append('content', form.value.content)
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
      classification_code_id: form.value.classification_code_id,
      subject: form.value.subject,
      content: form.value.content,
    })
    const url = URL.createObjectURL(new Blob([data], {
      type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    }))
    const link = document.createElement('a')
    link.href = url
    link.download = 'pratinjau-surat-keluar.docx'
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

onBeforeRouteLeave(() => {
  if (saving.value || !hasUnsavedChanges.value) return true
  return window.confirm('Perubahan dokumen belum disimpan. Yakin meninggalkan halaman ini?')
})

onMounted(async () => {
  try {
    const [{ data: templateResponse }, classifications] = await Promise.all([
      listTemplates({ per_page: 100 }),
      listAllClassifications({ active_only: true }),
    ])
    templates.value = templateResponse.data ?? []
    classificationCodes.value = classifications
    templatePrefetchController = new AbortController()
    await preloadTemplateDetails(templates.value, templatePrefetchController.signal)
    if (isEdit.value) await loadExisting()
  } catch (error) {
    if (!templatePrefetchController?.signal.aborted) loadError.value = toApiError(error).message
  } finally {
    loading.value = false
    initialSnapshot.value = currentSnapshot()
  }
})

function selectTemplate(id, variantId = '') {
  const nextId = String(id)
  const template = templateOptions.value.find((option) => option.value === nextId)
  const nextVariant = variantId || template?.variants[0]?.id || ''
  if (nextId === String(form.value.template_id) && nextVariant === selectedVariant.value) return

  templateLoadSequence++
  templateRequestController?.abort()
  templateRequestController = null
  formError.value = ''
  selectedTemplate.value = null
  templateLoading.value = Boolean(nextId)
  form.value.content = ''
  selectedVariant.value = nextVariant
  if (nextId === String(form.value.template_id)) {
    void loadTemplateDetail(nextId, true, nextVariant)
    window.scrollTo({ top: 0, behavior: 'smooth' })
    return
  }

  form.value.template_id = nextId
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

onBeforeUnmount(() => {
  templateLoadSequence++
  templateRequestController?.abort()
  templatePrefetchController?.abort()
})

function printDocument() {
  window.print()
}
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

    <div v-if="loading" class="outgoing-form-loading" role="status">Memuat dokumen…</div>
    <EmptyState v-else-if="loadError" title="Gagal memuat data" :description="loadError">
      <template #action><AppButton variant="secondary" to="/app/surat-keluar">Kembali</AppButton></template>
    </EmptyState>

    <form v-else class="outgoing-form" @submit.prevent="handleSubmit('draft')">
      <div v-if="formError" class="outgoing-form__error" role="alert">{{ formError }}</div>
      <p v-if="templateLoading" class="outgoing-form__loading" role="status">Memuat format surat…</p>

      <OutgoingDocumentEditor
        :key="`${form.template_id || 'no-template'}:${selectedVariant || 'default'}`"
        v-model="form.content"
        :is-sppd="isSppd"
        :master-header-html="selectedTemplate?.document_header_html || ''"
        :master-page-setup="selectedTemplate?.document_page_setup || null"
        :templates="templateOptions"
        :template-id="form.template_id"
        :variant-id="selectedVariant"
        show-ribbon
        :readonly="!form.template_id || templateLoading || !selectedTemplate"
        @select-template="selectTemplate"
      >
        <template #template-panel>
          <div class="outgoing-form__metadata" aria-label="Metadata pengarsipan surat">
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
            <div class="outgoing-form__template-actions">
              <AppButton
                type="button"
                variant="secondary"
                :loading="downloading"
                :disabled="!form.template_id || !form.content || templateLoading"
                @click="downloadWordPreview"
              >
                <Download aria-hidden="true" /> Unduh Word (.docx)
              </AppButton>
              <AppButton
                type="button"
                variant="secondary"
                :disabled="!form.content"
                @click="printDocument"
              >
                Cetak / PDF
              </AppButton>
              <AppButton
                type="button"
                variant="secondary"
                :loading="saving"
                :disabled="!form.template_id || !form.classification_code_id || !form.subject.trim() || !form.content.trim()"
                @click="handleSubmit('draft')"
              >
                Simpan Draf
              </AppButton>
              <AppButton
                type="button"
                variant="primary"
                :loading="saving"
                :disabled="!form.template_id || !form.classification_code_id || !form.subject.trim() || !form.content.trim()"
                @click="handleSubmit('submit')"
              >
                Ajukan
              </AppButton>
              <AppButton
                v-if="selectedTemplate?.metadata?.word_template_path"
                type="button"
                variant="ghost"
                :disabled="templateLoading"
                @click="reloadMasterDocument"
              >
                Kembalikan Isi Bawaan
              </AppButton>
            </div>
          </div>
        </template>
      </OutgoingDocumentEditor>
    </form>
  </div>
</template>

<style scoped>
.outgoing-form {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}
.outgoing-form-page { gap: 0.45rem !important; }
.outgoing-form-page :deep(.sev-page-header) {
  padding-bottom: 0.2rem !important;
  border-bottom: 0 !important;
}
.outgoing-form-page :deep(.sev-breadcrumb ol) { margin-bottom: 0.125rem; }
.outgoing-form__metadata {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.5rem;
  align-items: end;
}
.outgoing-form__template-actions {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 0.35rem;
  padding-top: 0.45rem;
}
.outgoing-form__template-actions :deep(.sev-btn) {
  width: 100%;
  white-space: normal;
  border-top: 1px solid var(--border);
}
.outgoing-form__loading,
.outgoing-form-loading { color: var(--text-muted); font-size: var(--text-sm); }
.outgoing-form__error {
  padding: var(--space-sm) var(--space-md);
  border: 1px solid var(--danger-border);
  border-radius: var(--radius-md);
  background: var(--danger-soft);
  color: var(--danger);
}
</style>
