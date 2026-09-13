<script setup>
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
  { key: 'registration_number', label: 'No. Registrasi' },
  { key: 'subject', label: 'Perihal' },
  { key: 'template_name', label: 'Template' },
  { key: 'created_at', label: 'Dibuat' },
  { key: 'status', label: 'Status', align: 'center' },
]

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

onMounted(() => fetchLetters(1))
</script>

<template>
  <div>
    <PageHeader
      title="Surat Keluar"
      description="Draf, telaah, persetujuan, penerbitan, hingga pengarsipan surat resmi sekolah."
      :breadcrumb="[{ label: 'SEVARS', to: '/app/dashboard' }, { label: 'Surat Keluar' }]"
    >
      <template v-if="canCreate" #actions>
        <AppButton variant="primary" to="/app/surat-keluar/baru">Buat Surat</AppButton>
      </template>
    </PageHeader>

    <div class="sev-toolbar">
      <SearchInput v-model="search" placeholder="Cari nomor registrasi, nomor surat, perihal…" @search="fetchLetters(1)" @clear="fetchLetters(1)" />
      <AppSelect
        v-model="status"
        label="Filter status"
        hide-label
        :options="[
          { value: '', label: 'Semua status' },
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

    <div v-if="loading" class="sev-card sev-loading" aria-label="Memuat surat keluar">
      <AppSkeleton height="1rem" />
      <AppSkeleton height="1rem" width="80%" />
    </div>

    <div v-else-if="loadError" class="sev-card">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="primary" @click="fetchLetters(meta.current_page)">Coba lagi</AppButton></template>
      </EmptyState>
    </div>

    <template v-else>
      <DataTable
        :columns="columns"
        :rows="rows"
        empty-title="Belum ada surat keluar"
        empty-description="Draf surat yang dibuat akan tampil di sini mengikuti alur hingga arsip."
      >
        <template #cell-subject="{ row }">
          <span class="sev-subject">{{ row.subject }}</span>
        </template>
        <template #cell-template_name="{ row }">{{ row.template_name || row.template?.name || '—' }}</template>
        <template #cell-created_at="{ row }">{{ formatDateId(row.created_at) }}</template>
        <template #cell-status="{ row }">
          <StatusBadge :tone="OUTGOING_STATUS[row.status]?.tone ?? 'neutral'">
            {{ OUTGOING_STATUS[row.status]?.label ?? row.status }}
          </StatusBadge>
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
            :title="row.subject"
            :fields="[
              { key: 'reg', label: 'Registrasi', value: row.registration_number },
              { key: 'date', label: 'Dibuat', value: formatDateId(row.created_at) },
              { key: 'status', label: 'Status', value: OUTGOING_STATUS[row.status]?.label ?? row.status },
            ]"
          >
            <template #actions>
              <AppButton variant="primary" size="sm" @click="goDetail(row.id)">Detail</AppButton>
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
.sev-toolbar { display: grid; grid-template-columns: 1fr 14rem; gap: var(--space-sm); margin-bottom: var(--space-md); }
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-subject {
  display: inline-block; max-width: 22rem;
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: middle;
}
.sev-row-actions { display: inline-flex; gap: 0.125rem; }
.sev-pagination-wrap { margin-top: var(--space-md); }
@media (max-width: 640px) {
  .sev-toolbar { grid-template-columns: 1fr; }
}
</style>
