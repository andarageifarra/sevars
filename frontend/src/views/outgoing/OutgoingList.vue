<script setup>
import { Plus } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import { listOutgoingLetters } from '@/api/outgoing'
import AppButton from '@/components/AppButton.vue'
import AppPagination from '@/components/AppPagination.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import DataTable from '@/components/DataTable.vue'
import EmptyState from '@/components/EmptyState.vue'
import MobileDataCard from '@/components/MobileDataCard.vue'
import PageHeader from '@/components/PageHeader.vue'
import SearchInput from '@/components/SearchInput.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { useAuthStore } from '@/stores/auth'
import { OUTGOING_STATUS, formatDateId } from './labels'

const auth = useAuthStore()
const router = useRouter()
const canCreate = computed(() => auth.hasRole('staf_tu'))

const rows = ref([])
const meta = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0, from: null, to: null })
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const status = ref('')

const columns = [
  { key: 'registration_number', label: 'Nomor' },
  { key: 'subject', label: 'Perihal' },
  { key: 'created_at', label: 'Dibuat' },
  { key: 'status', label: 'Tahap', align: 'center' },
]

const isFiltering = computed(() => search.value.trim() !== '' || status.value !== '')
const emptyTitle = computed(() => (isFiltering.value ? 'Tidak ada surat yang sesuai' : 'Belum ada surat keluar'))
const emptyDescription = computed(() => (
  isFiltering.value
    ? 'Tidak ada hasil — ubah filter.'
    : 'Draf yang dibuat Staf TU akan terdaftar di sini.'
))

async function fetchLetters(page = 1) {
  loading.value = true
  loadError.value = ''
  try {
    const params = { page, per_page: 15 }
    if (search.value.trim()) params.search = search.value.trim()
    if (status.value) params.status = status.value
    const { data } = await listOutgoingLetters(params)
    rows.value = data.data ?? []
    meta.value = { ...meta.value, ...(data.meta ?? {}) }
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

watch(status, () => fetchLetters(1))

function goDetail(id) {
  router.push(`/app/surat-keluar/${id}`)
}

function workMarker(statusValue) {
  if ((statusValue === 'draft' || statusValue === 'rejected') && auth.hasRole('staf_tu')) {
    return { label: 'Perlu tindakan', tone: 'warning' }
  }
  if (statusValue === 'reviewed' && auth.hasRole('kepala_sekolah')) {
    return { label: 'Perlu tindakan', tone: 'warning' }
  }
  if (['in_review', 'reviewed', 'approved', 'signed'].includes(statusValue)) {
    return { label: 'Sedang diproses', tone: 'info' }
  }
  return null
}

onMounted(() => fetchLetters(1))
</script>

<template>
  <div class="sev-page sev-outbox">
    <PageHeader title="Surat Keluar">
      <template v-if="canCreate" #actions>
        <AppButton class="sev-mobile-create" variant="primary" to="/app/surat-keluar/baru">
          <Plus aria-hidden="true" /> Buat Surat Keluar
        </AppButton>
      </template>
    </PageHeader>

    <div class="sev-toolbar" role="search">
      <SearchInput v-model="search" placeholder="Cari nomor registrasi, nomor surat, perihal…" @search="fetchLetters(1)" @clear="fetchLetters(1)" />
      <AppSelect
        v-model="status"
        label="Filter status"
        hide-label
        placeholder="Semua tahap"
        :options="[
          { value: 'draft', label: 'Draf' },
          { value: 'in_review', label: 'Review' },
          { value: 'reviewed', label: 'Siap Persetujuan' },
          { value: 'approved', label: 'Disetujui' },
          { value: 'rejected', label: 'Ditolak' },
          { value: 'issued', label: 'Terbit' },
          { value: 'signed', label: 'Ditandatangani' },
          { value: 'archived', label: 'Diarsipkan' },
        ]"
      />
    </div>

    <div v-if="loading" class="sev-loading" aria-label="Memuat surat keluar">
      <AppSkeleton height="1rem" />
      <AppSkeleton height="1rem" width="80%" />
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
        <template #cell-registration_number="{ row }">
          <span class="sev-idx-number">
            <span class="sev-doc-number">{{ row.registration_number }}</span>
            <small v-if="row.letter_number" class="sev-idx-official">{{ row.letter_number }}</small>
            <small v-else class="sev-idx-draft">Belum bernomor resmi</small>
          </span>
        </template>
        <template #cell-subject="{ row }">
          <span class="sev-idx-subject">
            <strong>{{ row.subject }}</strong>
            <small>{{ row.template_name || row.template?.name || 'Naskah bebas' }}</small>
          </span>
        </template>
        <template #cell-created_at="{ row }">{{ formatDateId(row.created_at) }}</template>
        <template #cell-status="{ row }">
          <span class="sev-status-pair">
            <StatusBadge :tone="OUTGOING_STATUS[row.status]?.tone ?? 'neutral'">
              {{ OUTGOING_STATUS[row.status]?.label ?? row.status }}
            </StatusBadge>
            <StatusBadge v-if="workMarker(row.status)" :tone="workMarker(row.status).tone">
              {{ workMarker(row.status).label }}
            </StatusBadge>
          </span>
        </template>
        <template #actions="{ row }">
          <div class="sev-row-actions">
            <AppButton variant="ghost" size="sm" @click="goDetail(row.id)">Detail</AppButton>
            <AppButton
              v-if="canCreate && (row.status === 'draft' || row.status === 'rejected')"
              variant="ghost"
              size="sm"
              :to="`/app/surat-keluar/${row.id}/ubah`"
            >
              Ubah
            </AppButton>
          </div>
        </template>
        <template #card="{ rows: cardRows }">
          <MobileDataCard
            v-for="row in cardRows"
            :key="row.id"
            :title="row.letter_number || row.registration_number"
            :fields="[
              { key: 'subject', label: 'Perihal', value: row.subject },
              { key: 'date', label: 'Dibuat', value: formatDateId(row.created_at) },
              { key: 'status', label: 'Status', value: OUTGOING_STATUS[row.status]?.label ?? row.status },
            ]"
          >
            <template #value-status="{ field }">
              <span class="sev-status-pair">
                <StatusBadge :tone="OUTGOING_STATUS[row.status]?.tone ?? 'neutral'">{{ field.value }}</StatusBadge>
                <StatusBadge v-if="workMarker(row.status)" :tone="workMarker(row.status).tone">{{ workMarker(row.status).label }}</StatusBadge>
              </span>
            </template>
            <template #actions>
              <AppButton variant="primary" size="sm" @click="goDetail(row.id)">Detail</AppButton>
              <AppButton
                v-if="canCreate && (row.status === 'draft' || row.status === 'rejected')"
                variant="secondary"
                size="sm"
                :to="`/app/surat-keluar/${row.id}/ubah`"
              >
                Ubah
              </AppButton>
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

  </div>
</template>

<style scoped>
.sev-outbox { gap: var(--space-lg); }
.sev-outbox :deep(.sev-toolbar) { grid-template-columns: minmax(0, 1fr) minmax(8rem, 0.35fr); }
.sev-outbox :deep(.sev-page-header__main) { flex: 1 1 auto; }
.sev-outbox :deep(.sev-page-header__actions) { width: auto; flex: 0 0 auto; }
.sev-outbox :deep(.sev-page-header__actions > *) { width: auto; flex: 0 0 auto; }
.sev-outbox :deep(.sev-mobile-create) { width: auto; flex: 0 0 auto; }
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-idx-number { display: flex; flex-direction: column; gap: 0.125rem; min-width: 0; }
.sev-idx-official { font-size: var(--text-xs); color: var(--primary-active); font-family: var(--font-mono); font-weight: var(--font-semibold); }
.sev-idx-draft { font-size: 0.6875rem; color: var(--text-muted); font-style: italic; }
.sev-idx-subject { display: flex; flex-direction: column; gap: 0.0625rem; min-width: 0; }
.sev-idx-subject strong {
  font-size: var(--text-sm); font-weight: var(--font-bold); letter-spacing: -0.01em;
  color: var(--text-primary); overflow-wrap: anywhere; line-height: var(--leading-snug);
}
.sev-idx-subject small {
  font-size: var(--text-xs); color: var(--text-muted); font-weight: var(--font-medium);
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 18rem;
}
.sev-row-actions { display: inline-flex; gap: 0.125rem; }
.sev-status-pair { display: inline-flex; flex-wrap: wrap; justify-content: flex-end; gap: 0.25rem; }
.sev-pagination-wrap { margin-top: var(--space-sm); }
@media (max-width: 640px) {
  .sev-outbox { gap: 0.5rem; }
  .sev-outbox :deep(.sev-toolbar) { grid-template-columns: minmax(0, 1fr) minmax(7.5rem, 0.5fr); gap: 0.375rem; }
  .sev-outbox :deep(.sev-page-header) { flex-wrap: nowrap; align-items: center; }
  .sev-outbox :deep(.sev-page-header__actions) { width: auto; flex: 0 0 auto; }
  .sev-outbox :deep(.sev-page-header__actions > *) { width: auto; flex: 0 0 auto; }
  .sev-outbox :deep(.sev-mobile-create) { width: auto; flex: 0 0 auto; min-height: 2.25rem; padding: 0.35rem 0.5rem; font-size: 0.6rem; }
}
</style>
