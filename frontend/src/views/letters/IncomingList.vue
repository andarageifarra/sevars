<script setup>
import { Plus } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import { deleteLetter, listLetters } from '@/api/letters'
import AppButton from '@/components/AppButton.vue'
import AppPagination from '@/components/AppPagination.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import DataTable from '@/components/DataTable.vue'
import EmptyState from '@/components/EmptyState.vue'
import MobileDataCard from '@/components/MobileDataCard.vue'
import PageHeader from '@/components/PageHeader.vue'
import SearchInput from '@/components/SearchInput.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { LETTER_NATURE, LETTER_STATUS, formatDateId } from './labels'

const auth = useAuthStore()
const toast = useToastStore()
const router = useRouter()

const canManage = computed(() => auth.hasRole('staf_tu'))

const rows = ref([])
const meta = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0, from: null, to: null })
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const status = ref('')
const letterNatureFilter = ref('')

const confirmDelete = ref({ open: false, target: null, loading: false })

const isFiltering = computed(() => search.value.trim() !== '' || status.value !== '' || letterNatureFilter.value !== '')
const emptyTitle = computed(() => (isFiltering.value ? 'Tidak ada surat masuk yang sesuai' : 'Belum ada surat masuk'))
const emptyDescription = computed(() => (
  isFiltering.value
    ? 'Ubah pencarian atau filter untuk melihat surat masuk lain.'
    : 'Belum ada surat masuk yang dicatat.'
))

const columns = [
  { key: 'sender', label: 'Pengirim' },
  { key: 'subject', label: 'Perihal dan nomor surat' },
  { key: 'dates', label: 'Tanggal' },
  { key: 'letter_nature', label: 'Sifat' },
  { key: 'status', label: 'Status', align: 'center' },
]

async function fetchLetters(page = 1) {
  loading.value = true
  loadError.value = ''
  try {
    const params = { page, per_page: 15 }
    if (search.value.trim()) params.search = search.value.trim()
    if (status.value) params.status = status.value
    if (letterNatureFilter.value) params.letter_nature = letterNatureFilter.value
    const { data } = await listLetters(params)
    rows.value = data.data ?? []
    meta.value = { ...meta.value, ...(data.meta ?? {}) }
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

function onSearch() {
  fetchLetters(1)
}

watch([status, letterNatureFilter], () => fetchLetters(1))

function goDetail(id) {
  router.push(`/app/surat-masuk/${id}`)
}

function askDelete(row) {
  confirmDelete.value = { open: true, target: row, loading: false }
}

function workMarker(statusValue) {
  if (statusValue === 'registered') return { label: 'Menunggu verifikasi TU', tone: 'warning' }
  if (statusValue === 'verified') return { label: 'Menunggu disposisi', tone: 'primary' }
  if (statusValue === 'disposed' || statusValue === 'in_progress') return { label: 'Sedang diproses', tone: 'info' }
  return null
}

async function handleDelete() {
  const target = confirmDelete.value.target
  if (!target) return
  if (confirmDelete.value.loading) return
  confirmDelete.value.loading = true
  try {
    await deleteLetter(target.id)
    toast.success('Surat masuk dihapus.')
    confirmDelete.value = { open: false, target: null, loading: false }
    await fetchLetters(meta.value.current_page)
    if (!rows.value.length && meta.value.current_page > 1) {
      await fetchLetters(meta.value.current_page - 1)
    }
  } catch (error) {
    confirmDelete.value.loading = false
    toast.error(toApiError(error).message)
  }
}

onMounted(() => fetchLetters(1))
</script>

<template>
  <div class="sev-page sev-inbox">
    <PageHeader
      title="Surat Masuk"
      hide-title
    >
      <template v-if="canManage" #actions>
        <AppButton class="sev-mobile-create" variant="primary" to="/app/surat-masuk/baru">
          <Plus aria-hidden="true" /> Tambah Surat Masuk
        </AppButton>
      </template>
    </PageHeader>

    <div class="sev-toolbar" role="search">
      <SearchInput v-model="search" placeholder="Cari nomor, pengirim, perihal…" @search="onSearch" @clear="onSearch" />
      <AppSelect
        v-model="status"
        label="Filter status"
        hide-label
        placeholder="Semua status"
        :options="[
          { value: 'registered', label: 'Tercatat' },
          { value: 'verified', label: 'Terverifikasi' },
          { value: 'disposed', label: 'Didisposisi' },
          { value: 'in_progress', label: 'Diproses' },
          { value: 'completed', label: 'Selesai' },
          { value: 'archived', label: 'Diarsipkan' },
        ]"
      />
      <AppSelect
        v-model="letterNatureFilter"
        label="Filter sifat surat"
        hide-label
        placeholder="Semua sifat"
        :options="[
          { value: 'normal', label: 'Biasa' },
          { value: 'very_urgent', label: 'Sangat segera (SS)' },
          { value: 'urgent', label: 'Segera (S)' },
          { value: 'confidential', label: 'Rahasia (R)' },
        ]"
      />
    </div>

    <div v-if="loading" class="sev-loading" aria-label="Memuat daftar surat">
      <AppSkeleton height="1rem" />
      <AppSkeleton height="1rem" width="80%" />
      <AppSkeleton height="1rem" width="60%" />
    </div>

    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="primary" @click="fetchLetters(meta.current_page)">Coba lagi</AppButton></template>
      </EmptyState>
    </div>

    <template v-else>
      <DataTable
        :columns="columns"
        :rows="rows"
        :caption="`${meta.total} surat`"
        :empty-title="emptyTitle"
        :empty-description="emptyDescription"
      >
        <template #cell-sender="{ row }">{{ row.sender }}</template>
        <template #cell-letter_nature="{ row }">{{ LETTER_NATURE[row.letter_nature] ?? '—' }}</template>
        <template #cell-subject="{ row }">
          <span class="sev-idx-subject">
            <strong>{{ row.subject }}</strong>
            <small class="sev-idx-subject__meta">{{ row.letter_number || 'Nomor surat tidak dicantumkan' }}</small>
            <small class="sev-idx-subject__meta">Agenda: {{ row.registration_number }}</small>
          </span>
        </template>
        <template #cell-dates="{ row }">
          <span class="sev-idx-dates">
            <small>Surat {{ formatDateId(row.letter_date) }}</small>
            <small>Diterima {{ formatDateId(row.received_date) }}</small>
          </span>
        </template>
        <template #cell-status="{ row }">
          <span class="sev-status-pair">
            <StatusBadge :tone="LETTER_STATUS[row.status]?.tone ?? 'neutral'">
              {{ LETTER_STATUS[row.status]?.label ?? row.status }}
            </StatusBadge>
            <StatusBadge v-if="workMarker(row.status)" :tone="workMarker(row.status).tone">
              {{ workMarker(row.status).label }}
            </StatusBadge>
          </span>
        </template>
        <template #actions="{ row }">
          <div class="sev-row-actions">
            <AppButton variant="ghost" size="sm" @click="goDetail(row.id)">Detail</AppButton>
            <template v-if="canManage">
              <AppButton variant="ghost" size="sm" :to="`/app/surat-masuk/${row.id}/ubah`">Ubah</AppButton>
              <AppButton variant="ghost" size="sm" @click="askDelete(row)">Hapus</AppButton>
            </template>
          </div>
        </template>
        <template #card="{ rows: cardRows }">
          <MobileDataCard
            v-for="row in cardRows"
            :key="row.id"
            :title="row.letter_number"
            :fields="[
              { key: 'sender', label: 'Pengirim', value: row.sender },
              { key: 'agenda', label: 'No. Agenda', value: row.registration_number },
              { key: 'letter_date', label: 'Tgl. surat', value: formatDateId(row.letter_date) },
              { key: 'subject', label: 'Perihal', value: row.subject },
              { key: 'received', label: 'Diterima', value: formatDateId(row.received_date) },
              { key: 'nature', label: 'Ket.', value: LETTER_NATURE[row.letter_nature] ?? '—' },
              { key: 'status', label: 'Status', value: LETTER_STATUS[row.status]?.label ?? row.status },
            ]"
          >
            <template #value-status="{ field }">
              <span class="sev-status-pair">
                <StatusBadge :tone="LETTER_STATUS[row.status]?.tone ?? 'neutral'">{{ field.value }}</StatusBadge>
                <StatusBadge v-if="workMarker(row.status)" :tone="workMarker(row.status).tone">{{ workMarker(row.status).label }}</StatusBadge>
              </span>
            </template>
            <template #actions>
              <AppButton variant="primary" size="sm" @click="goDetail(row.id)">Detail</AppButton>
              <template v-if="canManage">
                <AppButton variant="secondary" size="sm" :to="`/app/surat-masuk/${row.id}/ubah`">Ubah</AppButton>
                <AppButton variant="secondary" size="sm" @click="askDelete(row)">Hapus</AppButton>
              </template>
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
          @page="fetchLetters"
        />
      </div>
    </template>

    <ConfirmDialog
      :open="confirmDelete.open"
      title="Hapus surat masuk?"
      :message="`Catatan ${confirmDelete.target?.registration_number} beserta disposisi dan berkasnya akan dihapus permanen.`"
      confirm-label="Ya, hapus"
      danger
      :loading="confirmDelete.loading"
      @close="confirmDelete.open = false"
      @confirm="handleDelete"
    />

  </div>
</template>

<style scoped>
.sev-inbox { gap: 0.625rem; }
.sev-inbox :deep(.sev-toolbar) { grid-template-columns: minmax(0, 1fr) repeat(2, minmax(7rem, 0.34fr)); }
.sev-inbox :deep(.sev-page-header__main) { flex: 1 1 auto; }
.sev-inbox :deep(.sev-page-header__actions) { width: auto; flex: 0 0 auto; }
.sev-inbox :deep(.sev-page-header__actions > *) { width: auto; flex: 0 0 auto; }
.sev-inbox :deep(.sev-mobile-create) { width: auto; flex: 0 0 auto; white-space: nowrap; }
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-idx-number { display: flex; flex-direction: column; gap: 0.125rem; min-width: 0; }
.sev-idx-reg { font-size: 0.6875rem; color: var(--text-muted); font-family: var(--font-mono); }
.sev-idx-subject { display: flex; flex-direction: column; gap: 0.0625rem; min-width: 0; }
.sev-idx-subject strong {
  font-size: var(--text-sm); font-weight: var(--font-bold); letter-spacing: -0.01em;
  color: var(--text-primary); overflow-wrap: anywhere; line-height: var(--leading-snug);
}
.sev-idx-subject__meta { color: var(--text-muted); font-size: var(--text-xs); }
.sev-idx-dates { display: flex; flex-direction: column; gap: 0.125rem; white-space: nowrap; }
.sev-idx-dates small { color: var(--text-secondary); font-size: var(--text-xs); }
.sev-idx-sender {
  font-size: var(--text-xs); color: var(--text-secondary); font-weight: var(--font-medium);
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 18rem;
}
.sev-idx-priority {
  font-size: 0.625rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  align-self: flex-start; margin-top: 0.125rem;
  padding: 0.125rem 0.375rem;
  border-radius: var(--radius-doc);
}
.sev-idx-priority.is-important { color: var(--warning); background: var(--warning-soft); border: 1px solid var(--warning-border); }
.sev-idx-priority.is-urgent { color: var(--danger); background: var(--danger-soft); border: 1px solid var(--danger-border); }
.sev-row-actions { display: inline-flex; gap: 0.125rem; }
.sev-status-pair { display: inline-flex; flex-wrap: wrap; justify-content: flex-end; gap: 0.25rem; }
.sev-pagination-wrap { margin-top: 0.5rem; }
@media (max-width: 640px) {
  .sev-inbox :deep(.sev-toolbar) { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.375rem; }
  .sev-inbox :deep(.sev-toolbar > :first-child) { grid-column: 1 / -1; }
  .sev-inbox :deep(.sev-page-header) { flex-wrap: nowrap; align-items: center; }
  .sev-inbox :deep(.sev-page-header__actions) { width: auto; flex: 0 0 auto; }
  .sev-inbox :deep(.sev-page-header__actions > *) { width: auto; flex: 0 0 auto; }
  .sev-inbox :deep(.sev-mobile-create) { width: auto; flex: 0 0 auto; min-height: 2.25rem; padding: 0.35rem 0.5rem; font-size: 0.6rem; }
  .sev-inbox :deep(.sev-page-header) { padding-bottom: 0.25rem; margin-bottom: 0.25rem; }
}
</style>
