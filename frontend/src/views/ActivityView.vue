<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { toApiError } from '@/api/client'
import { listActivityActions, listActivityLogs } from '@/api/system'
import AppButton from '@/components/AppButton.vue'
import AppPagination from '@/components/AppPagination.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
import SearchInput from '@/components/SearchInput.vue'

const rows = ref([])
const meta = ref({ current_page: 1, last_page: 1, per_page: 20, total: 0, from: null, to: null })
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const action = ref('')
const actionOptions = ref([])

const isFiltering = computed(() => search.value.trim() !== '' || action.value !== '')
const emptyTitle = computed(() => (isFiltering.value ? 'Tidak ada aktivitas yang sesuai' : 'Belum ada aktivitas'))
const emptyDescription = computed(() => (
  isFiltering.value
    ? 'Ubah kata pencarian atau filter untuk menemukan aktivitas yang dicari.'
    : 'Belum ada aktivitas yang tercatat.'
))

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
    actionOptions.value = (data.data ?? []).map((a) => ({ value: a, label: a }))
  } catch {
    actionOptions.value = []
  }
}

watch(action, () => fetchLogs(1))

onMounted(() => {
  fetchLogs(1)
  fetchActions()
})
</script>

<template>
  <div class="sev-page">
    <PageHeader
      title="Aktivitas"
      hide-title
    />

    <div class="sev-toolbar" role="search">
      <SearchInput v-model="search" placeholder="Cari keterangan atau nama pengguna…" @search="fetchLogs(1)" @clear="fetchLogs(1)" />
      <AppSelect
        v-model="action"
        label="Filter aksi"
        hide-label
        placeholder="Semua aksi"
        :options="actionOptions"
      />
    </div>

    <div v-if="loading" class="sev-loading" aria-label="Memuat aktivitas">
      <AppSkeleton height="1rem" />
      <AppSkeleton height="1rem" width="80%" />
    </div>

    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="primary" @click="fetchLogs(meta.current_page)">Coba lagi</AppButton></template>
      </EmptyState>
    </div>

    <template v-else>
      <ol v-if="rows.length" class="sev-timeline" aria-label="Jurnal aktivitas">
        <li v-for="row in rows" :key="row.id" class="sev-timeline__item">
          <span class="sev-timeline__marker" aria-hidden="true" />
          <div class="sev-timeline__body">
            <p class="sev-timeline__action">{{ row.action }}</p>
            <p v-if="row.description" class="sev-timeline__desc">{{ row.description }}</p>
            <p class="sev-caption">{{ row.user?.name ?? 'Sistem' }} · {{ formatDateTime(row.created_at) }}</p>
          </div>
        </li>
      </ol>
      <div v-else>
        <EmptyState :title="emptyTitle" :description="emptyDescription" />
      </div>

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
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-timeline {
  list-style: none; margin: 0; padding: 0;
  background: var(--surface);
  border: 1px solid var(--border);
  border-left: 3px solid var(--ink);
  border-radius: var(--radius-doc);
  box-shadow: var(--shadow-sm);
}
.sev-timeline__item {
  position: relative;
  display: flex; gap: var(--space-sm);
  padding: var(--space-sm) var(--space-md) var(--space-sm) var(--space-lg);
}
.sev-timeline__item + .sev-timeline__item { border-top: 1px solid var(--divider); }
.sev-timeline__marker {
  position: absolute; left: var(--space-sm); top: 1.05rem;
  width: 0.625rem; height: 0.625rem; border-radius: var(--radius-doc);
  background: var(--ink);
  border-top: 2px solid var(--accent-tick);
  flex-shrink: 0;
}
.sev-timeline__body { min-width: 0; flex: 1; display: flex; flex-direction: column; gap: 0.125rem; }
.sev-timeline__action {
  margin: 0;
  font-size: 0.6875rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--text-primary); overflow-wrap: anywhere;
}
.sev-timeline__desc { margin: 0; font-size: var(--text-sm); color: var(--text-secondary); overflow-wrap: anywhere; }
.sev-pagination-wrap { margin-top: var(--space-sm); }
</style>
