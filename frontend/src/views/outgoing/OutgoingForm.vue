<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import { createOutgoingLetter, getNextOutgoingNumbers, getOutgoingLetter, getTemplate, listTemplates, updateOutgoingLetter } from '@/api/outgoing'
import { listClassifications } from '@/api/archive'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import AppTextarea from '@/components/AppTextarea.vue'
import EmptyState from '@/components/EmptyState.vue'
import OutgoingLetterSheet from '@/components/OutgoingLetterSheet.vue'
import PageHeader from '@/components/PageHeader.vue'
import TextInput from '@/components/TextInput.vue'
import { useToastStore } from '@/stores/toast'

const toast = useToastStore()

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
const placeholderValues = ref({})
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
const numberPreview = ref(null)
const attachments = ref([])
const existingAttachments = ref([])

const fieldErrors = ref({})
const formError = ref('')
const saving = ref(false)
const loading = ref(isEdit || true)
const loadError = ref('')

const templateOptions = computed(() => [
  { value: '', label: 'Tanpa template — tulis bebas' },
  ...templates.value
    .filter((t) => t.status === 'active')
    .map((t) => ({ value: String(t.id), label: t.name })),
])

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
  selectedTemplate.value = null
  placeholderValues.value = {}
  if (!templateId.value) return
  try {
    const { data } = await getTemplate(templateId.value)
    selectedTemplate.value = data.data
    const values = {}
    for (const key of selectedTemplate.value.placeholders ?? []) values[key] = ''
    placeholderValues.value = values
  } catch (error) {
    toast.error(toApiError(error).message)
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
        payload.set('content', previewContent.value)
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
    } else {
      formError.value = apiError.message
    }
  } finally {
    saving.value = false
  }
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
    const { data } = await listClassifications({ per_page: 100 })
    classificationCodes.value = data.data ?? []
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
      description="Draf hanya dapat diubah sebelum masuk tahap persetujuan."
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

    <form v-else class="sev-doc-frame sev-form" novalidate @submit.prevent="handleSubmit">
      <div class="sev-outgoing-layout">
      <div class="sev-form__body">
      <div v-if="formError" class="sev-alert" role="alert">{{ formError }}</div>

      <AppSelect
        v-if="!isEdit"
        v-model="templateId"
        label="Template surat"
        hint="Pilih jenis dan format surat terlebih dahulu; isian template akan ditampilkan di bawah."
        :options="templateOptions"
        :error="fieldErrors.template_id || ''"
      />

      <div v-if="!isEdit && selectedTemplate" class="sev-placeholders">
        <p class="sev-field__label">Isian template: {{ selectedTemplate.name }}</p>
        <div class="sev-form__grid">
          <TextInput
            v-for="key in selectedTemplate.placeholders ?? []"
            :key="key"
            v-model="placeholderValues[key]"
            :label="key"
            :placeholder="`Isi ${key}…`"
          />
        </div>
        <p v-if="fieldErrors.placeholder_values" class="sev-field__error" role="alert">{{ fieldErrors.placeholder_values }}</p>
      </div>

      <div class="sev-form__grid">
        <div class="sev-field">
          <span class="sev-field__label">Nomor agenda internal</span>
          <p class="sev-doc-number">{{ isEdit ? form.registration_number : numberPreview?.registration_number || 'Pilih klasifikasi untuk pratinjau' }}</p>
          <p class="sev-caption">Nomor agenda sekolah; berbeda dari nomor naskah dinas.</p>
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
      </div>

      <TextInput
        v-model="form.subject"
        label="Perihal"
        placeholder="Perihal surat keluar"
        required
        :error="fieldErrors.subject || ''"
      />

      <fieldset class="sev-recipient-fields">
        <legend class="sev-field__label">Alamat dalam (Kepada Yth.)</legend>
        <p class="sev-caption">“Yth.” hanya ditampilkan jika nama orang dan jabatan diisi bersama.</p>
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

      <AppSelect
        v-model="form.classification_code_id"
        label="Klasifikasi urusan arsip"
        required
        :allow-empty="false"
        hint="Wajib dipilih karena menjadi bagian nomor surat resmi saat diterbitkan."
        :options="[
          { value: '', label: 'Pilih klasifikasi arsip' },
          ...classificationOptions,
        ]"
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
      <div v-if="!isEdit && numberPreview" class="sev-number-preview">
        <span class="sev-field__label">Pratinjau nomor naskah dinas saat diterbitkan</span>
        <p class="sev-doc-number">{{ numberPreview.letter_number }}</p>
      </div>

      <AppTextarea
        v-model="form.introductory_text"
        label="Kalimat pembuka / pengantar (opsional)"
        placeholder="Contoh: Sehubungan dengan..."
        :rows="3"
        :error="fieldErrors.introductory_text || ''"
      />
      <AppTextarea
        v-model="form.content"
        :label="templateId && !isEdit ? 'Tambahan isi surat (opsional)' : 'Isi surat'"
        :hint="templateId && !isEdit ? 'Teks ini akan ditambahkan setelah isi template.' : ''"
        :placeholder="templateId && !isEdit ? 'Tambahkan paragraf setelah isi template…' : 'Tulis isi surat…'"
        :rows="6"
        :required="!templateId || isEdit"
        :error="fieldErrors.content || ''"
      />

      <AppTextarea
        v-model="form.closing_text"
        label="Kalimat penutup (opsional)"
        placeholder="Tuliskan kalimat penutup sebelum salam resmi."
        :rows="3"
        :error="fieldErrors.closing_text || ''"
      />

      <TextInput
        v-model="form.attachment_note"
        label="Keterangan lampiran"
        placeholder="Contoh: 1 berkas"
        :error="fieldErrors.attachment_note || ''"
      />
      <label class="sev-field">
        <span class="sev-field__label">Berkas lampiran (PDF, DOCX, JPG, PNG; maks. 10 MB/berkas)</span>
        <input type="file" accept=".pdf,.docx,.jpg,.jpeg,.png" multiple @change="onAttachmentsSelected">
        <span v-if="attachments.length" class="sev-caption">{{ attachments.map((file) => file.name).join(', ') }}</span>
        <span v-else-if="existingAttachments.length" class="sev-caption">
          Terlampir: {{ existingAttachments.map((file) => file.name).join(', ') }}
        </span>
        <span v-if="fieldErrors.attachments" class="sev-field__error" role="alert">{{ fieldErrors.attachments }}</span>
      </label>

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
          :letter-number="numberPreview?.letter_number"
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
