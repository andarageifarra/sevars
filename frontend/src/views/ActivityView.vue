<script setup>
import { onMounted, ref, watch } from 'vue'
import { toApiError } from '@/api/client'
import { listActivityActions, listActivityLogs } from '@/api/system'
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

const rows = ref([])
const meta = ref({ current_page: 1, last_page: 1, per_page: 20, total: 0, from: null, to: null })
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const action = ref('')
const actionOptions = ref([])

const columns = [
  { key: 'created_at', label: 'Waktu' },
  { key: 'user', label: 'Pengguna' },
  { key: 'action', label: 'Aksi' },
  { key: 'description', label: 'Keterangan' },
]

function formatDateTime(iso) {
  if (!iso) return '—'
  try {
    return new Date(iso).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
  } catch {
    return '—'
  }
}

async function fetchLogs(page = 1) {
  loading.value = true
  loadError.value = ''
  try {
    const params = { page, per_page: 20 }
    if (search.value.trim()) params.search = search.value.trim()
    if (action.value) params.action = action.value
    const { data } = await listActivityLogs(params)
    rows.value = data.data ?? []
    meta.value = { ...meta.value, ...(data.meta ?? {}) }
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

async function fetchActions() {
  try {
    const { data } = await listActivityActions()
    actionOptions.value = [
      { value: '', label: 'Semua aksi' },
      ...(data.data ?? []).map((a) => ({ value: a, label: a })),
    ]
  } catch {
    actionOptions.value = [{ value: '', label: 'Semua aksi' }]
  }
}

watch(action, () => fetchLogs(1))

onMounted(() => {
  fetchLogs(1)
  fetchActions()
})
</script>

<template>
  <div>
    <PageHeader
      title="Aktivitas"
      description="Jejak audit tindakan pengguna di dalam sistem."
      :breadcrumb="[{ label: 'SEVARS', to: '/app/dashboard' }, { label: 'Aktivitas' }]"
    />

    <div class="sev-toolbar">
      <SearchInput v-model="search" placeholder="Cari keterangan atau nama pengguna…" @search="fetchLogs(1)" />
      <AppSelect
        v-model="action"
        label="Filter aksi"
        hide-label
        :options="actionOptions"
      />
    </div>

    <div v-if="loading" class="sev-card sev-loading" aria-label="Memuat aktivitas">
      <AppSkeleton height="1rem" />
      <AppSkeleton height="1rem" width="80%" />
    </div>

    <div v-else-if="loadError" class="sev-card">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="primary" @click="fetchLogs(meta.current_page)">Coba lagi</AppButton></template>
      </EmptyState>
    </div>

    <template v-else>
      <DataTable
        :columns="columns"
        :rows="rows"
        empty-title="Belum ada aktivitas"
        empty-description="Tindakan pengguna yang tercatat akan tampil di sini."
      >
        <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at) }}</template>
        <template #cell-user="{ row }">{{ row.user?.name ?? 'Sistem' }}</template>
        <template #cell-action="{ row }">
          <StatusBadge tone="neutral">{{ row.action }}</StatusBadge>
        </template>
        <template #cell-description="{ row }">
          <span class="sev-desc">{{ row.description || '—' }}</span>
        </template>
        <template #card="{ rows: cardRows }">
          <MobileDataCard
            v-for="row in cardRows"
            :key="row.id"
            :title="row.action"
            :fields="[
              { key: 'user', label: 'Pengguna', value: row.user?.name ?? 'Sistem' },
              { key: 'time', label: 'Waktu', value: formatDateTime(row.created_at) },
              { key: 'desc', label: 'Keterangan', value: row.description || '—' },
            ]"
          />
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
          @page="fetchLogs"
        />
      </div>
    </template>
  </div>
</template>

<style scoped>
.sev-toolbar { display: grid; grid-template-columns: 1fr 14rem; gap: var(--space-sm); margin-bottom: var(--space-md); }
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-desc {
  display: inline-block; max-width: 28rem;
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: middle;
}
.sev-pagination-wrap { margin-top: var(--space-md); }
@media (max-width: 640px) {
  .sev-toolbar { grid-template-columns: 1fr; }
}
</style>
