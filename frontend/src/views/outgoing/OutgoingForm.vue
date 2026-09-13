<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import { createOutgoingLetter, getOutgoingLetter, getTemplate, listTemplates, updateOutgoingLetter } from '@/api/outgoing'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import AppTextarea from '@/components/AppTextarea.vue'
import EmptyState from '@/components/EmptyState.vue'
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
})

const templates = ref([])
const templateId = ref('')
const selectedTemplate = ref(null)
const placeholderValues = ref({})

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
  if (isEdit) return form.value.content
  if (!selectedTemplate.value) return form.value.content
  let rendered = selectedTemplate.value.body
  for (const [key, value] of Object.entries(placeholderValues.value)) {
    const pattern = new RegExp(`\\{\\{\\s*${key}\\s*\\}\\}`, 'g')
    rendered = rendered.replace(pattern, value ?? '')
  }
  return rendered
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

async function loadExisting() {
  try {
    const { data } = await getOutgoingLetter(route.params.id)
    const letter = data.data
    form.value = {
      registration_number: letter.registration_number,
      subject: letter.subject,
      priority: letter.priority,
      content: letter.content,
    }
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
      await updateOutgoingLetter(route.params.id, {
        registration_number: form.value.registration_number,
        subject: form.value.subject,
        priority: form.value.priority,
        content: form.value.content,
      })
      router.push(`/app/surat-keluar/${route.params.id}`)
    } else {
      const payload = {
        registration_number: form.value.registration_number,
        subject: form.value.subject,
        priority: form.value.priority,
      }
      if (templateId.value) {
        payload.template_id = Number(templateId.value)
        payload.placeholder_values = { ...placeholderValues.value }
        if (form.value.content.trim()) payload.content = form.value.content
      } else {
        payload.content = form.value.content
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

onMounted(async () => {
  await loadTemplates()
  if (isEdit) await loadExisting()
  else loading.value = false
})
</script>

<template>
  <div>
    <PageHeader
      :title="isEdit ? 'Ubah Draf Surat' : 'Buat Surat Keluar'"
      description="Draf hanya dapat diubah sebelum masuk tahap persetujuan."
      :breadcrumb="[
        { label: 'SEVARS', to: '/app/dashboard' },
        { label: 'Surat Keluar', to: '/app/surat-keluar' },
        { label: isEdit ? 'Ubah' : 'Baru' },
      ]"
      back-to="/app/surat-keluar"
    />

    <div v-if="loading" class="sev-card sev-loading" aria-label="Memuat formulir">
      <AppSkeleton height="2.5rem" />
      <AppSkeleton height="2.5rem" />
      <AppSkeleton height="8rem" />
    </div>

    <div v-else-if="loadError" class="sev-card">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="secondary" to="/app/surat-keluar">Kembali</AppButton></template>
      </EmptyState>
    </div>

    <form v-else class="sev-card sev-form" novalidate @submit.prevent="handleSubmit">
      <div v-if="formError" class="sev-alert" role="alert">{{ formError }}</div>

      <div class="sev-form__grid">
        <TextInput
          v-model="form.registration_number"
          label="Nomor registrasi"
          placeholder="mis. OUT-2026-0001"
          required
          :error="fieldErrors.registration_number || ''"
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
      </div>

      <TextInput
        v-model="form.subject"
        label="Perihal"
        placeholder="Perihal surat keluar"
        required
        :error="fieldErrors.subject || ''"
      />

      <AppSelect
        v-if="!isEdit"
        v-model="templateId"
        label="Template (opsional)"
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

      <AppTextarea
        v-model="form.content"
        :label="templateId && !isEdit ? 'Isi surat (opsional — mengesampingkan template)' : 'Isi surat'"
        placeholder="Tulis isi surat…"
        :rows="10"
        :required="!templateId || isEdit"
        :error="fieldErrors.content || ''"
      />

      <div class="sev-preview" aria-label="Pratinjau isi surat">
        <p class="sev-caption">Pratinjau isi</p>
        <pre class="sev-preview-paper">{{ previewContent || 'Isi surat akan tampil di sini.' }}</pre>
      </div>

      <div class="sev-form__actions">
        <AppButton variant="secondary" to="/app/surat-keluar">Batal</AppButton>
        <AppButton type="submit" variant="primary" :loading="saving">
          {{ isEdit ? 'Simpan perubahan' : 'Simpan sebagai draf' }}
        </AppButton>
      </div>
    </form>
  </div>
</template>

<style scoped>
.sev-form { padding: var(--space-xl); display: flex; flex-direction: column; gap: var(--space-md); }
.sev-loading { padding: var(--space-xl); display: flex; flex-direction: column; gap: var(--space-md); }
.sev-form__grid { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-md); }
.sev-alert {
  margin: 0; padding: var(--space-sm) var(--space-md);
  border-radius: var(--radius-md); font-size: var(--text-sm);
  border: 1px solid var(--danger-border); background: var(--danger-soft); color: var(--danger);
}
.sev-placeholders { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-field__label { font-size: var(--text-sm); font-weight: var(--font-medium); color: var(--text-primary); margin: 0; }
.sev-field__error { margin: 0; font-size: var(--text-xs); color: var(--danger); font-weight: var(--font-medium); }
.sev-preview-paper {
  margin: var(--space-sm) 0 0;
  background: var(--surface-muted);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: var(--space-md);
  font-family: var(--font-sans);
  font-size: var(--text-sm);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  max-height: 20rem;
  overflow-y: auto;
}
.sev-form__actions { display: flex; justify-content: flex-end; gap: var(--space-sm); flex-wrap: wrap; }
@media (max-width: 640px) {
  .sev-form__grid { grid-template-columns: 1fr; }
  .sev-form { padding: var(--space-lg); }
  .sev-form__actions > * { flex: 1 1 100%; }
}
</style>
