<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import {
  createCategory,
  createClassification,
  createRetention,
  deleteCategory,
  deleteClassification,
  deleteRetention,
  listArchives,
  listCategories,
  listClassifications,
  listRetentions,
  updateCategory,
  updateClassification,
  updateRetention,
} from '@/api/archive'
import AppButton from '@/components/AppButton.vue'
import AppPagination from '@/components/AppPagination.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import AppTabs from '@/components/AppTabs.vue'
import AppTextarea from '@/components/AppTextarea.vue'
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
import { ARCHIVE_PHASE, ARCHIVE_TYPE, formatDateId } from './labels'

const auth = useAuthStore()
const toast = useToastStore()
const router = useRouter()

const canManageMasters = computed(() => auth.hasRole('admin', 'staf_tu'))
const tab = ref('surat')

/* ---------------- Arsip ---------------- */
const archives = ref([])
const archMeta = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0, from: null, to: null })
const archLoading = ref(true)
const archError = ref('')
const archSearch = ref('')
const archYear = ref('')
const archPhase = ref('')
const archType = ref('')
const archCategory = ref('')
const archClassification = ref('')
let yearFilterTimer

const archColumns = [
  { key: 'registration_number', label: 'Nomor' },
  { key: 'subject', label: 'Perihal' },
  { key: 'expires_at', label: 'Kedaluwarsa' },
  { key: 'phase', label: 'Fase', align: 'center' },
]

const isArchFiltering = computed(() =>
  archSearch.value.trim() !== '' || archYear.value !== '' || archPhase.value !== '' || archType.value !== ''
  || archCategory.value !== '' || archClassification.value !== '',
)
const archEmptyTitle = computed(() => (isArchFiltering.value ? 'Tidak ada arsip yang sesuai' : 'Belum ada arsip'))
const archEmptyDescription = computed(() => (
  isArchFiltering.value
    ? 'Tidak ada hasil — ubah filter.'
    : 'Surat yang diarsipkan tercatat di sini sesuai fase retensinya.'
))

async function fetchArchives(page = 1) {
  archLoading.value = true
  archError.value = ''
  try {
    const params = { page, per_page: 15 }
    if (archSearch.value.trim()) params.search = archSearch.value.trim()
    if (archYear.value) params.year = archYear.value
    if (archPhase.value) params.phase = archPhase.value
    if (archType.value) params.type = archType.value
    if (archCategory.value) params.category_id = archCategory.value
    if (archClassification.value) params.classification_code_id = archClassification.value
    const { data } = await listArchives(params)
    archives.value = data.data ?? []
    archMeta.value = { ...archMeta.value, ...(data.meta ?? {}) }
  } catch (error) {
    archError.value = toApiError(error).message
  } finally {
    archLoading.value = false
  }
}

watch([archPhase, archType, archCategory, archClassification], () => fetchArchives(1))
watch(archYear, () => {
  clearTimeout(yearFilterTimer)
  yearFilterTimer = setTimeout(() => fetchArchives(1), 350)
})
onBeforeUnmount(() => clearTimeout(yearFilterTimer))

/* ---------------- Shared master helpers ---------------- */
const categories = ref([])
const classifications = ref([])
const categoryOptions = computed(() => {
  const options = []
  const visited = new Set()
  const appendChildren = (parentId, depth) => {
    for (const category of categories.value.filter((item) => (item.parent_id ?? null) === parentId)) {
      if (visited.has(category.id)) continue
      visited.add(category.id)
      options.push({
        value: String(category.id),
        label: `${'  '.repeat(depth)}${depth ? '↳ ' : ''}${category.name}`,
      })
      appendChildren(category.id, depth + 1)
    }
  }
  appendChildren(null, 0)
  return options
})
const classificationOptions = computed(() => {
  const options = []
  const visited = new Set()
  const appendChildren = (parentId, depth) => {
    for (const code of classifications.value.filter((item) => (item.parent_id ?? null) === parentId)) {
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

async function fetchMasterOptions() {
  try {
    const [cats, codes] = await Promise.all([
      listCategories({ per_page: 100 }),
      listClassifications({ per_page: 100 }),
    ])
    categories.value = cats.data.data ?? []
    classifications.value = codes.data.data ?? []
  } catch {
    /* filter dropdowns stay empty; tables report their own errors */
  }
}

function fieldError(errors, key) {
  const messages = errors?.[key]
  return Array.isArray(messages) ? messages[0] : messages ?? ''
}

/* ---------------- Kategori ---------------- */
const catRows = ref([])
const catLoading = ref(false)
const catError = ref('')
const catSearch = ref('')
const catEditor = ref({ open: false, id: null, form: { parent_id: '', name: '', code: '', description: '' }, errors: {}, saving: false })
const catDelete = ref({ open: false, target: null, loading: false })

async function fetchCategories() {
  catLoading.value = true
  catError.value = ''
  try {
    const params = { per_page: 50 }
    if (catSearch.value.trim()) params.search = catSearch.value.trim()
    const { data } = await listCategories(params)
    catRows.value = data.data ?? []
  } catch (error) {
    catError.value = toApiError(error).message
  } finally {
    catLoading.value = false
  }
}

async function saveCategory() {
  catEditor.value.saving = true
  catEditor.value.errors = {}
  try {
    if (catEditor.value.id) {
      await updateCategory(catEditor.value.id, {
        ...catEditor.value.form,
        parent_id: catEditor.value.form.parent_id || null,
      })
      toast.success('Kategori diperbarui.')
    } else {
      await createCategory({
        ...catEditor.value.form,
        parent_id: catEditor.value.form.parent_id || null,
      })
      toast.success('Kategori dibuat.')
    }
    catEditor.value.open = false
    fetchCategories()
    fetchMasterOptions()
  } catch (error) {
    const apiError = toApiError(error)
    catEditor.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    catEditor.value.saving = false
  }
}

async function handleDeleteCategory() {
  const target = catDelete.value.target
  if (!target) return
  catDelete.value.loading = true
  try {
    await deleteCategory(target.id)
    toast.success('Kategori dihapus. Arsip terkait tetap tersimpan.')
    catDelete.value = { open: false, target: null, loading: false }
    fetchCategories()
    fetchMasterOptions()
  } catch (error) {
    catDelete.value.loading = false
    toast.error(toApiError(error).message)
  }
}

/* ---------------- Klasifikasi ---------------- */
const codeRows = ref([])
const codeLoading = ref(false)
const codeError = ref('')
const codeSearch = ref('')
const codeEditor = ref({ open: false, id: null, form: { parent_id: '', code: '', title: '', description: '' }, errors: {}, saving: false })
const codeDelete = ref({ open: false, target: null, loading: false })

async function fetchClassifications() {
  codeLoading.value = true
  codeError.value = ''
  try {
    const params = { per_page: 50 }
    if (codeSearch.value.trim()) params.search = codeSearch.value.trim()
    const { data } = await listClassifications(params)
    codeRows.value = data.data ?? []
  } catch (error) {
    codeError.value = toApiError(error).message
  } finally {
    codeLoading.value = false
  }
}

async function saveClassification() {
  codeEditor.value.saving = true
  codeEditor.value.errors = {}
  try {
    if (codeEditor.value.id) {
      await updateClassification(codeEditor.value.id, {
        ...codeEditor.value.form,
        parent_id: codeEditor.value.form.parent_id || null,
      })
      toast.success('Kode klasifikasi diperbarui.')
    } else {
      await createClassification({
        ...codeEditor.value.form,
        parent_id: codeEditor.value.form.parent_id || null,
      })
      toast.success('Kode klasifikasi dibuat.')
    }
    codeEditor.value.open = false
    fetchClassifications()
    fetchMasterOptions()
  } catch (error) {
    const apiError = toApiError(error)
    codeEditor.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    codeEditor.value.saving = false
  }
}

async function handleDeleteClassification() {
  const target = codeDelete.value.target
  if (!target) return
  codeDelete.value.loading = true
  try {
    await deleteClassification(target.id)
    toast.success('Kode klasifikasi dihapus. Arsip terkait tetap tersimpan.')
    codeDelete.value = { open: false, target: null, loading: false }
    fetchClassifications()
    fetchMasterOptions()
  } catch (error) {
    codeDelete.value.loading = false
    toast.error(toApiError(error).message)
  }
}

/* ---------------- Retensi ---------------- */
const retRows = ref([])
const retLoading = ref(false)
const retError = ref('')
const retEditor = ref({
  open: false,
  id: null,
  form: { name: '', classification_code_id: '', active_years: 2, inactive_years: 3, status: 'active', description: '' },
  errors: {},
  saving: false,
})
const retDelete = ref({ open: false, target: null, loading: false })

async function fetchRetentions() {
  retLoading.value = true
  retError.value = ''
  try {
    const { data } = await listRetentions({ per_page: 50 })
    retRows.value = data.data ?? []
  } catch (error) {
    retError.value = toApiError(error).message
  } finally {
    retLoading.value = false
  }
}

async function saveRetention() {
  retEditor.value.saving = true
  retEditor.value.errors = {}
  try {
    const payload = {
      ...retEditor.value.form,
      classification_code_id: retEditor.value.form.classification_code_id || null,
      active_years: Number(retEditor.value.form.active_years),
      inactive_years: Number(retEditor.value.form.inactive_years),
    }
    if (retEditor.value.id) {
      await updateRetention(retEditor.value.id, payload)
      toast.success('Jadwal retensi diperbarui. Arsip yang sudah ada tidak berubah.')
    } else {
      await createRetention(payload)
      toast.success('Jadwal retensi dibuat.')
    }
    retEditor.value.open = false
    fetchRetentions()
  } catch (error) {
    const apiError = toApiError(error)
    retEditor.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    retEditor.value.saving = false
  }
}

async function handleDeleteRetention() {
  const target = retDelete.value.target
  if (!target) return
  retDelete.value.loading = true
  try {
    await deleteRetention(target.id)
    toast.success('Jadwal retensi dihapus. Arsip yang sudah ada tidak berubah.')
    retDelete.value = { open: false, target: null, loading: false }
    fetchRetentions()
  } catch (error) {
    retDelete.value.loading = false
    toast.error(toApiError(error).message)
  }
}

watch(tab, (value) => {
  if (value === 'kategori') fetchCategories()
  if (value === 'klasifikasi') fetchClassifications()
  if (value === 'retensi') fetchRetentions()
})

onMounted(() => {
  fetchArchives(1)
  fetchMasterOptions()
})
</script>

<template>
  <div class="sev-page">
    <div class="sev-archive__intro">
      <div>
        <h1 class="sev-page-title">Arsip surat</h1>
        <p class="sev-caption">Telusuri surat dan kelola klasifikasi serta retensi.</p>
      </div>
    </div>

    <AppTabs
      v-model="tab"
      label="Bagian arsip"
      :tabs="[
        { value: 'surat', label: 'Surat' },
        ...(canManageMasters
          ? [
            { value: 'kategori', label: 'Kategori' },
            { value: 'klasifikasi', label: 'Klasifikasi' },
            { value: 'retensi', label: 'Retensi' },
          ]
          : []),
      ]"
    />

    <!-- ============ ARSIP ============ -->
    <div v-if="tab === 'surat'" class="sev-tabpanel">
      <div class="sev-toolbar sev-toolbar--archive">
        <SearchInput v-model="archSearch" placeholder="Cari nomor, perihal, pengirim…" @search="fetchArchives(1)" @clear="fetchArchives(1)" />
        <TextInput v-model="archYear" label="Tahun penomoran" type="number" min="1900" placeholder="Semua tahun" />
        <AppSelect
          v-model="archPhase"
          label="Filter fase"
          hide-label
          placeholder="Semua fase"
          :options="[
            { value: 'active', label: 'Aktif' },
            { value: 'inactive', label: 'Inaktif' },
            { value: 'expired', label: 'Kedaluwarsa' },
          ]"
        />
        <AppSelect
          v-model="archType"
          label="Filter jenis"
          hide-label
          placeholder="Semua jenis"
          :options="[
            { value: 'incoming', label: 'Surat Masuk' },
            { value: 'outgoing', label: 'Surat Keluar' },
          ]"
        />
        <AppSelect
          v-model="archCategory"
          label="Filter kategori"
          hide-label
          placeholder="Semua kategori"
          :options="categoryOptions"
        />
        <AppSelect
          v-model="archClassification"
          label="Filter klasifikasi"
          hide-label
          placeholder="Semua klasifikasi"
          :options="classificationOptions"
        />
      </div>

      <div v-if="archLoading" class="sev-loading" aria-label="Memuat arsip">
        <AppSkeleton height="1rem" />
        <AppSkeleton height="1rem" width="80%" />
      </div>

      <div v-else-if="archError">
        <EmptyState title="Gagal memuat data" :description="archError">
          <template #action><AppButton variant="primary" @click="fetchArchives(archMeta.current_page)">Coba lagi</AppButton></template>
        </EmptyState>
      </div>

      <template v-else>
        <DataTable
          :columns="archColumns"
          :rows="archives"
          :caption="`${archMeta.total} arsip`"
          :empty-title="archEmptyTitle"
          :empty-description="archEmptyDescription"
        >
          <template #cell-registration_number="{ row }">
            <span class="sev-doc-number">{{ row.letter?.registration_number }}</span>
          </template>
          <template #cell-subject="{ row }">
            <span class="sev-idx-subject">
              <strong>{{ row.letter?.subject }}</strong>
              <small>{{ ARCHIVE_TYPE[row.type]?.label ?? row.type }} · {{ row.category?.name ?? 'Tanpa kategori' }}</small>
            </span>
          </template>
          <template #cell-expires_at="{ row }">{{ formatDateId(row.expires_at) }}</template>
          <template #cell-phase="{ row }">
            <StatusBadge :tone="ARCHIVE_PHASE[row.phase]?.tone ?? 'neutral'">
              {{ ARCHIVE_PHASE[row.phase]?.label ?? row.phase }}
            </StatusBadge>
          </template>
          <template #actions="{ row }">
            <AppButton variant="ghost" size="sm" :to="`/app/arsip/${row.id}`">Detail</AppButton>
          </template>
          <template #card="{ rows: cardRows }">
            <MobileDataCard
              v-for="row in cardRows"
              :key="row.id"
              :title="row.letter?.registration_number ?? 'Arsip'"
              :fields="[
                { key: 'subject', label: 'Perihal', value: row.letter?.subject ?? '—' },
                { key: 'exp', label: 'Kedaluwarsa', value: formatDateId(row.expires_at) },
                { key: 'phase', label: 'Fase', value: ARCHIVE_PHASE[row.phase]?.label ?? row.phase },
              ]"
            >
              <template #actions>
                <AppButton variant="primary" size="sm" :to="`/app/arsip/${row.id}`">Detail</AppButton>
              </template>
            </MobileDataCard>
          </template>
        </DataTable>

        <div v-if="archives.length" class="sev-pagination-wrap">
          <AppPagination
            :current-page="archMeta.current_page"
            :last-page="archMeta.last_page"
            :per-page="archMeta.per_page"
            :total="archMeta.total"
            :from="archMeta.from"
            :to="archMeta.to"
            @page="fetchArchives"
          />
        </div>
      </template>
    </div>

    <!-- ============ KATEGORI ============ -->
    <div v-if="tab === 'kategori'" class="sev-tabpanel">
      <div class="sev-toolbar sev-toolbar--split">
        <SearchInput v-model="catSearch" placeholder="Cari kategori…" @search="fetchCategories" />
        <AppButton variant="primary" @click="catEditor = { open: true, id: null, form: { parent_id: '', name: '', code: '', description: '' }, errors: {}, saving: false }">
          Tambah Kategori
        </AppButton>
      </div>

      <div v-if="catLoading" class="sev-loading" aria-label="Memuat kategori">
        <AppSkeleton height="1rem" />
      </div>
      <div v-else-if="catError">
        <EmptyState title="Gagal memuat data" :description="catError">
          <template #action><AppButton variant="primary" @click="fetchCategories">Coba lagi</AppButton></template>
        </EmptyState>
      </div>
      <DataTable
        v-else
        :columns="[
          { key: 'name', label: 'Nama' },
          { key: 'code', label: 'Kode' },
          { key: 'archives_count', label: 'Arsip', align: 'center' },
        ]"
        :rows="catRows"
        empty-title="Belum ada kategori"
        empty-description="Kategori membantu pengelompokan arsip."
      >
        <template #cell-name="{ row }">{{ row.parent?.name ? `${row.parent.name} / ` : '' }}{{ row.name }}</template>
        <template #cell-code="{ row }">{{ row.code || '—' }}</template>
        <template #cell-title="{ row }">{{ row.parent ? `${row.parent.code} — ${row.parent.title} / ` : '' }}{{ row.title }}</template>
        <template #actions="{ row }">
          <div class="sev-row-actions">
            <AppButton variant="ghost" size="sm" @click="catEditor = { open: true, id: row.id, form: { parent_id: row.parent_id ? String(row.parent_id) : '', name: row.name, code: row.code ?? '', description: row.description ?? '' }, errors: {}, saving: false }">Ubah</AppButton>
            <AppButton variant="ghost" size="sm" @click="catDelete = { open: true, target: row, loading: false }">Hapus</AppButton>
          </div>
        </template>
        <template #card="{ rows: cardRows }">
          <MobileDataCard
            v-for="row in cardRows"
            :key="row.id"
            :title="row.name"
            :fields="[
              { key: 'code', label: 'Kode', value: row.code || '—' },
              { key: 'count', label: 'Arsip', value: String(row.archives_count ?? 0) },
            ]"
          >
            <template #actions>
              <AppButton variant="secondary" size="sm" @click="catEditor = { open: true, id: row.id, form: { parent_id: row.parent_id ? String(row.parent_id) : '', name: row.name, code: row.code ?? '', description: row.description ?? '' }, errors: {}, saving: false }">Ubah</AppButton>
              <AppButton variant="secondary" size="sm" @click="catDelete = { open: true, target: row, loading: false }">Hapus</AppButton>
            </template>
          </MobileDataCard>
        </template>
      </DataTable>

      <BaseModal :open="catEditor.open" :title="catEditor.id ? 'Ubah Kategori' : 'Tambah Kategori'" @close="catEditor.open = false">
        <form class="sev-modal-form" @submit.prevent="saveCategory">
          <AppSelect
            v-model="catEditor.form.parent_id"
            label="Induk kategori (opsional)"
            :options="[
              { value: '', label: 'Kategori utama' },
              ...categoryOptions.filter((item) => Number(item.value) !== catEditor.id),
            ]"
            :error="fieldError(catEditor.errors, 'parent_id')"
          />
          <TextInput v-model="catEditor.form.name" label="Nama kategori" required :error="fieldError(catEditor.errors, 'name')" />
          <TextInput v-model="catEditor.form.code" label="Kode (opsional)" placeholder="mis. UM" :error="fieldError(catEditor.errors, 'code')" />
          <AppTextarea v-model="catEditor.form.description" label="Keterangan (opsional)" :rows="3" :error="fieldError(catEditor.errors, 'description')" />
        </form>
        <template #footer>
          <AppButton variant="secondary" @click="catEditor.open = false">Batal</AppButton>
          <AppButton variant="primary" :loading="catEditor.saving" @click="saveCategory">Simpan</AppButton>
        </template>
      </BaseModal>

      <ConfirmDialog
        :open="catDelete.open"
        :title="`Hapus kategori “${catDelete.target?.name}”?`"
        message="Arsip yang memakai kategori ini tetap tersimpan tanpa kategori."
        confirm-label="Ya, hapus"
        danger
        :loading="catDelete.loading"
        @close="catDelete.open = false"
        @confirm="handleDeleteCategory"
      />
    </div>

    <!-- ============ KLASIFIKASI ============ -->
    <div v-if="tab === 'klasifikasi'" class="sev-tabpanel">
      <div class="sev-toolbar sev-toolbar--split">
        <SearchInput v-model="codeSearch" placeholder="Cari kode atau judul…" @search="fetchClassifications" />
        <AppButton variant="primary" @click="codeEditor = { open: true, id: null, form: { parent_id: '', code: '', title: '', description: '' }, errors: {}, saving: false }">
          Tambah Klasifikasi
        </AppButton>
      </div>

      <div v-if="codeLoading" class="sev-loading" aria-label="Memuat klasifikasi">
        <AppSkeleton height="1rem" />
      </div>
      <div v-else-if="codeError">
        <EmptyState title="Gagal memuat data" :description="codeError">
          <template #action><AppButton variant="primary" @click="fetchClassifications">Coba lagi</AppButton></template>
        </EmptyState>
      </div>
      <DataTable
        v-else
        :columns="[
          { key: 'code', label: 'Kode' },
          { key: 'title', label: 'Judul' },
          { key: 'archives_count', label: 'Arsip', align: 'center' },
        ]"
        :rows="codeRows"
        empty-title="Belum ada kode klasifikasi"
        empty-description="Kode klasifikasi menautkan arsip ke jadwal retensi."
      >
        <template #actions="{ row }">
          <div class="sev-row-actions">
            <AppButton variant="ghost" size="sm" @click="codeEditor = { open: true, id: row.id, form: { parent_id: row.parent_id ? String(row.parent_id) : '', code: row.code, title: row.title, description: row.description ?? '' }, errors: {}, saving: false }">Ubah</AppButton>
            <AppButton variant="ghost" size="sm" @click="codeDelete = { open: true, target: row, loading: false }">Hapus</AppButton>
          </div>
        </template>
        <template #card="{ rows: cardRows }">
          <MobileDataCard
            v-for="row in cardRows"
            :key="row.id"
            :title="`${row.code} — ${row.title}`"
            :fields="[{ key: 'count', label: 'Arsip', value: String(row.archives_count ?? 0) }]"
          >
            <template #actions>
              <AppButton variant="secondary" size="sm" @click="codeEditor = { open: true, id: row.id, form: { parent_id: row.parent_id ? String(row.parent_id) : '', code: row.code, title: row.title, description: row.description ?? '' }, errors: {}, saving: false }">Ubah</AppButton>
              <AppButton variant="secondary" size="sm" @click="codeDelete = { open: true, target: row, loading: false }">Hapus</AppButton>
            </template>
          </MobileDataCard>
        </template>
      </DataTable>

      <BaseModal :open="codeEditor.open" :title="codeEditor.id ? 'Ubah Klasifikasi' : 'Tambah Klasifikasi'" @close="codeEditor.open = false">
        <form class="sev-modal-form" @submit.prevent="saveClassification">
          <AppSelect
            v-model="codeEditor.form.parent_id"
            label="Induk klasifikasi (opsional)"
            :options="[
              { value: '', label: 'Klasifikasi utama' },
              ...classificationOptions.filter((item) => Number(item.value) !== codeEditor.id),
            ]"
            :error="fieldError(codeEditor.errors, 'parent_id')"
          />
          <TextInput v-model="codeEditor.form.code" label="Kode" placeholder="mis. UM.01" required :error="fieldError(codeEditor.errors, 'code')" />
          <TextInput v-model="codeEditor.form.title" label="Judul" required :error="fieldError(codeEditor.errors, 'title')" />
          <AppTextarea v-model="codeEditor.form.description" label="Keterangan (opsional)" :rows="3" :error="fieldError(codeEditor.errors, 'description')" />
        </form>
        <template #footer>
          <AppButton variant="secondary" @click="codeEditor.open = false">Batal</AppButton>
          <AppButton variant="primary" :loading="codeEditor.saving" @click="saveClassification">Simpan</AppButton>
        </template>
      </BaseModal>

      <ConfirmDialog
        :open="codeDelete.open"
        :title="`Hapus klasifikasi ${codeDelete.target?.code}?`"
        message="Arsip dan jadwal retensi terkait tetap tersimpan tanpa kode ini."
        confirm-label="Ya, hapus"
        danger
        :loading="codeDelete.loading"
        @close="codeDelete.open = false"
        @confirm="handleDeleteClassification"
      />
    </div>

    <!-- ============ RETENSI ============ -->
    <div v-if="tab === 'retensi'" class="sev-tabpanel">
      <div class="sev-toolbar sev-toolbar--split">
        <AppButton variant="primary" @click="retEditor = { open: true, id: null, form: { name: '', classification_code_id: '', active_years: 2, inactive_years: 3, status: 'active', description: '' }, errors: {}, saving: false }">
          Tambah Retensi
        </AppButton>
      </div>

      <div v-if="retLoading" class="sev-loading" aria-label="Memuat retensi">
        <AppSkeleton height="1rem" />
      </div>
      <div v-else-if="retError">
        <EmptyState title="Gagal memuat data" :description="retError">
          <template #action><AppButton variant="primary" @click="fetchRetentions">Coba lagi</AppButton></template>
        </EmptyState>
      </div>
      <DataTable
        v-else
        :columns="[
          { key: 'name', label: 'Jadwal' },
          { key: 'schedule', label: 'Aktif / Inaktif' },
          { key: 'status', label: 'Status', align: 'center' },
        ]"
        :rows="retRows"
        empty-title="Belum ada jadwal retensi"
        empty-description="Jadwal menentukan fase aktif, inaktif, dan kedaluwarsa arsip."
      >
        <template #cell-schedule="{ row }">{{ row.active_years }} th / {{ row.inactive_years }} th</template>
        <template #cell-status="{ row }">
          <StatusBadge :tone="row.status === 'active' ? 'success' : 'neutral'">
            {{ row.status === 'active' ? 'Aktif' : 'Nonaktif' }}
          </StatusBadge>
        </template>
        <template #actions="{ row }">
          <div class="sev-row-actions">
            <AppButton variant="ghost" size="sm" @click="retEditor = { open: true, id: row.id, form: { name: row.name, classification_code_id: row.classification?.id ? String(row.classification.id) : '', active_years: row.active_years, inactive_years: row.inactive_years, status: row.status, description: row.description ?? '' }, errors: {}, saving: false }">Ubah</AppButton>
            <AppButton variant="ghost" size="sm" @click="retDelete = { open: true, target: row, loading: false }">Hapus</AppButton>
          </div>
        </template>
        <template #card="{ rows: cardRows }">
          <MobileDataCard
            v-for="row in cardRows"
            :key="row.id"
            :title="row.name"
            :fields="[
              { key: 'schedule', label: 'Jadwal', value: `${row.active_years} th aktif / ${row.inactive_years} th inaktif` },
              { key: 'status', label: 'Status', value: row.status === 'active' ? 'Aktif' : 'Nonaktif' },
            ]"
          >
            <template #actions>
              <AppButton variant="secondary" size="sm" @click="retEditor = { open: true, id: row.id, form: { name: row.name, classification_code_id: row.classification?.id ? String(row.classification.id) : '', active_years: row.active_years, inactive_years: row.inactive_years, status: row.status, description: row.description ?? '' }, errors: {}, saving: false }">Ubah</AppButton>
              <AppButton variant="secondary" size="sm" @click="retDelete = { open: true, target: row, loading: false }">Hapus</AppButton>
            </template>
          </MobileDataCard>
        </template>
      </DataTable>

      <BaseModal :open="retEditor.open" :title="retEditor.id ? 'Ubah Retensi' : 'Tambah Retensi'" @close="retEditor.open = false">
        <form class="sev-modal-form" @submit.prevent="saveRetention">
          <TextInput v-model="retEditor.form.name" label="Nama jadwal" required :error="fieldError(retEditor.errors, 'name')" />
          <AppSelect
            v-model="retEditor.form.classification_code_id"
            label="Klasifikasi (opsional)"
            :options="[{ value: '', label: 'Tanpa klasifikasi' }, ...classificationOptions]"
            :error="fieldError(retEditor.errors, 'classification_code_id')"
          />
          <div class="sev-form__grid">
            <TextInput v-model="retEditor.form.active_years" label="Aktif (tahun)" type="number" :error="fieldError(retEditor.errors, 'active_years')" />
            <TextInput v-model="retEditor.form.inactive_years" label="Inaktif (tahun)" type="number" :error="fieldError(retEditor.errors, 'inactive_years')" />
          </div>
          <AppSelect
            v-model="retEditor.form.status"
            label="Status"
            :options="[
              { value: 'active', label: 'Aktif' },
              { value: 'inactive', label: 'Nonaktif' },
            ]"
            :error="fieldError(retEditor.errors, 'status')"
          />
          <AppTextarea v-model="retEditor.form.description" label="Keterangan (opsional)" :rows="3" :error="fieldError(retEditor.errors, 'description')" />
        </form>
        <template #footer>
          <AppButton variant="secondary" @click="retEditor.open = false">Batal</AppButton>
          <AppButton variant="primary" :loading="retEditor.saving" @click="saveRetention">Simpan</AppButton>
        </template>
      </BaseModal>

      <ConfirmDialog
        :open="retDelete.open"
        :title="`Hapus jadwal “${retDelete.target?.name}”?`"
        message="Arsip yang memakai jadwal ini tetap tersimpan dengan jadwal semula."
        confirm-label="Ya, hapus"
        danger
        :loading="retDelete.loading"
        @close="retDelete.open = false"
        @confirm="handleDeleteRetention"
      />
    </div>
  </div>
</template>

<style scoped>
.sev-tabpanel { margin-top: var(--space-md); }
.sev-toolbar--archive { grid-template-columns: minmax(0, 1fr) repeat(5, minmax(0, 9rem)); }
.sev-toolbar--split { grid-template-columns: 1fr auto; align-items: center; }
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-idx-subject { display: flex; flex-direction: column; min-width: 0; }
.sev-idx-subject strong {
  font-size: var(--text-sm); font-weight: var(--font-semibold); color: var(--text-primary);
  overflow-wrap: anywhere;
}
.sev-idx-subject small {
  font-size: var(--text-xs); color: var(--text-muted);
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 22rem;
}
.sev-row-actions { display: inline-flex; gap: 0.125rem; }
.sev-pagination-wrap { margin-top: var(--space-md); }
.sev-modal-form { display: flex; flex-direction: column; gap: var(--space-md); }
.sev-form__grid { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-md); }
@media (max-width: 1200px) {
  .sev-toolbar--archive { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 640px) {
  .sev-toolbar--split, .sev-form__grid { grid-template-columns: 1fr; }
  .sev-toolbar--archive { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); overflow: visible; }
  .sev-toolbar--archive > :first-child { grid-column: 1 / -1; min-width: 0; }
  .sev-toolbar--archive .sev-field { min-width: 0; }
}
</style>
