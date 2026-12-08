<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { toApiError } from '@/api/client'
import { createTemplate, deleteTemplate, listTemplates, updateTemplate } from '@/api/outgoing'
import AppButton from '@/components/AppButton.vue'
import AppPagination from '@/components/AppPagination.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import BaseModal from '@/components/BaseModal.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import DataTable from '@/components/DataTable.vue'
import EmptyState from '@/components/EmptyState.vue'
import MobileDataCard from '@/components/MobileDataCard.vue'
import PageHeader from '@/components/PageHeader.vue'
import SearchInput from '@/components/SearchInput.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import TextInput from '@/components/TextInput.vue'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { TEMPLATE_STATUS, formatDateId } from './labels'

const auth = useAuthStore()
const toast = useToastStore()

const canManage = computed(() => auth.hasRole('admin', 'staf_tu'))

const rows = ref([])
const meta = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0, from: null, to: null })
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const status = ref('')

const editor = ref({ open: false, id: null, form: blankForm(), errors: {}, saving: false })
const confirmDelete = ref({ open: false, target: null, loading: false })
const standardCategories = [
  'Administrasi Kegiatan',
  'Berita Acara',
  'Disposisi Surat Masuk',
  'Keterangan',
  'Keterangan Siswa',
  'Kepegawaian',
  'Kepegawaian dan Perjalanan Dinas',
  'Kajian dan Telaahan',
  'Komunikasi Kedinasan',
  'Kuasa',
  'Laporan Kedinasan',
  'Naskah Dinas Internal',
  'Naskah Dinas Umum',
  'Pengiriman dan Penerimaan',
  'Penghargaan dan Pelatihan',
  'Pengumuman',
  'Pemanggilan',
  'Perintah',
  'Perizinan',
  'Rapat dan Sidang',
  'Rekomendasi Kedinasan',
  'Undangan Kedinasan',
]
const categoryOptions = computed(() => [...new Set([
  ...standardCategories,
  ...rows.value.map((row) => row.category).filter(Boolean),
  editor.value.form.category,
].filter(Boolean))].sort((a, b) => a.localeCompare(b, 'id'))
  .map((category) => ({ value: category, label: category })))

const isFiltering = computed(() => search.value.trim() !== '' || status.value !== '')
const emptyTitle = computed(() => (isFiltering.value ? 'Tidak ada template yang sesuai' : 'Belum ada template surat'))
const emptyDescription = computed(() => (
  isFiltering.value
    ? 'Ubah kata pencarian atau filter untuk menemukan template yang dicari.'
    : 'Tambahkan template DOCX untuk mulai menyusun surat keluar.'
))

const columns = [
  { key: 'name', label: 'Nama Template' },
  { key: 'category', label: 'Kategori' },
  { key: 'status', label: 'Status', align: 'center' },
  { key: 'updated_at', label: 'Diperbarui' },
]

function blankForm() {
  return {
    name: '',
    category: '',
    docx_file: null,
    current_docx_name: '',
  }
}

async function fetchTemplates(page = 1) {
  loading.value = true
  loadError.value = ''
  try {
    const params = { page, per_page: 15 }
    if (search.value.trim()) params.search = search.value.trim()
    if (status.value) params.status = status.value
    const { data } = await listTemplates(params)
    rows.value = data.data ?? []
    meta.value = { ...meta.value, ...(data.meta ?? {}) }
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

watch(status, () => fetchTemplates(1))

function openCreate() {
  editor.value = { open: true, id: null, form: blankForm(), errors: {}, saving: false }
}

function openEdit(row) {
  editor.value = {
    open: true,
    id: row.id,
    form: {
      name: row.name,
      category: row.category ?? '',
      docx_file: null,
      current_docx_name: row.metadata?.word_template_original_name
        ?? row.metadata?.word_template_path?.split(/[\\/]/).pop()
        ?? '',
    },
    errors: {},
    saving: false,
  }
}

async function handleSave() {
  if (editor.value.saving) return
  editor.value.saving = true
  editor.value.errors = {}
  try {
    const payload = new FormData()
    for (const key of ['name', 'category']) {
      if (editor.value.form[key] !== '') payload.append(key, editor.value.form[key])
    }
    if (editor.value.form.docx_file) payload.append('docx_file', editor.value.form.docx_file)
    if (editor.value.id) {
      await updateTemplate(editor.value.id, payload)
      toast.success('Template diperbarui. Surat lama tidak berubah.')
    } else {
      await createTemplate(payload)
      toast.success('Template dibuat.')
    }
    editor.value.open = false
    fetchTemplates(meta.value.current_page)
  } catch (error) {
    const apiError = toApiError(error)
    editor.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    editor.value.saving = false
  }
}

function askDelete(row) {
  confirmDelete.value = { open: true, target: row, loading: false }
}

async function handleDelete() {
  const target = confirmDelete.value.target
  if (!target) return
  confirmDelete.value.loading = true
  try {
    await deleteTemplate(target.id)
    toast.success('Template dihapus. Surat yang sudah dibuat tidak berubah.')
    confirmDelete.value = { open: false, target: null, loading: false }
    fetchTemplates(meta.value.current_page)
  } catch (error) {
    confirmDelete.value.loading = false
    toast.error(toApiError(error).message)
  }
}

function fieldError(key) {
  const messages = editor.value.errors?.[key]
  return Array.isArray(messages) ? messages[0] : messages ?? ''
}

onMounted(() => fetchTemplates(1))
</script>

<template>
  <div class="sev-page">
    <PageHeader
      title="Template Surat"
      hide-title
    >
      <template v-if="canManage" #actions>
        <AppButton variant="primary" @click="openCreate">Buat Template</AppButton>
      </template>
    </PageHeader>

    <div class="sev-toolbar" role="search">
      <SearchInput v-model="search" placeholder="Cari nama atau kategori…" @search="fetchTemplates(1)" @clear="fetchTemplates(1)" />
      <AppSelect
        v-model="status"
        label="Filter status"
        hide-label
        placeholder="Semua status"
        :options="[
          { value: 'active', label: 'Aktif' },
          { value: 'inactive', label: 'Nonaktif' },
        ]"
      />
    </div>

    <div v-if="loading" class="sev-loading" aria-label="Memuat template">
      <AppSkeleton height="1rem" />
      <AppSkeleton height="1rem" width="80%" />
    </div>

    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="primary" @click="fetchTemplates(meta.current_page)">Coba lagi</AppButton></template>
      </EmptyState>
    </div>

    <template v-else>
      <DataTable
        :columns="columns"
        :rows="rows"
        :caption="`${meta.total} template`"
        :empty-title="emptyTitle"
        :empty-description="emptyDescription"
      >
        <template #cell-name="{ row }">
          <span class="sev-idx-subject"><strong>{{ row.name }}</strong></span>
        </template>
        <template #cell-category="{ row }">{{ row.category || '—' }}</template>
        <template #cell-status="{ row }">
          <StatusBadge :tone="TEMPLATE_STATUS[row.status]?.tone ?? 'neutral'">
            {{ TEMPLATE_STATUS[row.status]?.label ?? row.status }}
          </StatusBadge>
        </template>
        <template #cell-updated_at="{ row }">{{ formatDateId(row.updated_at) }}</template>
        <template v-if="canManage" #actions="{ row }">
          <div class="sev-row-actions">
            <AppButton variant="ghost" size="sm" @click="openEdit(row)">Ubah</AppButton>
            <AppButton variant="ghost" size="sm" @click="askDelete(row)">Hapus</AppButton>
          </div>
        </template>
        <template #card="{ rows: cardRows }">
          <MobileDataCard
            v-for="row in cardRows"
            :key="row.id"
            :title="row.name"
            :fields="[
              { key: 'category', label: 'Kategori', value: row.category || '—' },
              { key: 'status', label: 'Status', value: TEMPLATE_STATUS[row.status]?.label ?? row.status },
            ]"
          >
            <template v-if="canManage" #actions>
              <AppButton variant="secondary" size="sm" @click="openEdit(row)">Ubah</AppButton>
              <AppButton variant="secondary" size="sm" @click="askDelete(row)">Hapus</AppButton>
            </template>
          </MobileDataCard>
        </template>
      </DataTable>

      <div v-if="rows.length" class="sev-pagination-wrap">
        <AppPagination
          :current-page="meta.current_page"
          :last-page="meta.last_page"
          :per-page="meta.per_page"
          :total="meta.total"
          :from="meta.from"
          :to="meta.to"
          @page="fetchTemplates"
        />
      </div>
    </template>

    <BaseModal :open="editor.open" :title="editor.id ? 'Ubah Template' : 'Buat Template'" size="md" @close="editor.open = false">
      <div class="sev-editor__form">
        <p class="sev-caption">Template disimpan sebagai file DOCX asli. Surat yang sudah dibuat tetap menggunakan versi template saat dibuat.</p>
        <TextInput v-model="editor.form.name" label="Nama Template" required :error="fieldError('name')" />
        <AppSelect
          v-model="editor.form.category"
          label="Kategori / Jenis Surat"
          placeholder="Pilih kategori"
          :options="categoryOptions"
          :error="fieldError('category')"
        />
        <label class="sev-template-upload">
          <span>Upload File Template (.docx)</span>
          <input
            type="file"
            accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
            :required="!editor.id && !editor.form.docx_file"
            @change="editor.form.docx_file = $event.target.files?.[0] ?? null"
          />
          <small v-if="editor.form.current_docx_name">File saat ini: {{ editor.form.current_docx_name }}</small>
          <small v-if="fieldError('docx_file')" class="sev-template-upload__error">{{ fieldError('docx_file') }}</small>
          <small>Penanda opsional di dalam Word: <code>${letter_number}</code>, <code>${recipient_name}</code>, <code>${date}</code>, <code>${subject}</code>.</small>
        </label>
      </div>
      <template #footer>
        <AppButton variant="secondary" @click="editor.open = false">Batal</AppButton>
        <AppButton variant="primary" :loading="editor.saving" @click="handleSave">Simpan</AppButton>
      </template>
    </BaseModal>

    <ConfirmDialog
      :open="confirmDelete.open"
      :title="`Hapus template “${confirmDelete.target?.name}”?`"
      message="Template akan dihapus, tetapi surat yang sudah dibuat dari template ini tidak berubah."
      confirm-label="Ya, hapus"
      danger
      :loading="confirmDelete.loading"
      @close="confirmDelete.open = false"
      @confirm="handleDelete"
    />
  </div>
</template>

<style scoped>
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-table-wrap :deep(.sev-table) { min-width: 36rem; }
.sev-idx-subject { display: flex; flex-direction: column; min-width: 0; }
.sev-idx-subject strong { font-size: var(--text-sm); font-weight: var(--font-bold); letter-spacing: -0.01em; overflow-wrap: anywhere; }
.sev-row-actions { display: inline-flex; gap: 0.125rem; }
.sev-pagination-wrap { margin-top: var(--space-sm); }
.sev-editor__form { display: flex; flex-direction: column; gap: var(--space-sm); min-width: 0; }
.sev-template-upload {
  display: grid;
  gap: 0.35rem;
  min-width: 0;
  padding: var(--space-sm);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  font-size: var(--text-sm);
}
.sev-template-upload input { min-width: 0; max-width: 100%; }
.sev-template-upload small { color: var(--text-muted); overflow-wrap: anywhere; }
.sev-template-upload .sev-template-upload__error { color: var(--danger); }
</style>
