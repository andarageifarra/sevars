<script setup>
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
import { LETTER_STATUS, formatDateId } from './labels'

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
const priority = ref('')

const confirmDelete = ref({ open: false, target: null, loading: false })

const columns = [
  { key: 'letter_number', label: 'Nomor Surat' },
  { key: 'letter_date', label: 'Tgl. Surat' },
  { key: 'received_date', label: 'Diterima' },
  { key: 'sender', label: 'Pengirim' },
  { key: 'subject', label: 'Perihal' },
  { key: 'status', label: 'Status', align: 'center' },
]

async function fetchLetters(page = 1) {
  loading.value = true
  loadError.value = ''
  try {
    const params = { page, per_page: 15 }
    if (search.value.trim()) params.search = search.value.trim()
    if (status.value) params.status = status.value
    if (priority.value) params.priority = priority.value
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

watch([status, priority], () => fetchLetters(1))

function goDetail(id) {
  router.push(`/app/surat-masuk/${id}`)
}

function askDelete(row) {
  confirmDelete.value = { open: true, target: row, loading: false }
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
  <div>
    <PageHeader
      title="Surat Masuk"
      description="Pencatatan, disposisi, pemrosesan, hingga pengarsipan surat yang diterima sekolah."
      :breadcrumb="[{ label: 'SEVARS', to: '/app/dashboard' }, { label: 'Surat Masuk' }]"
    >
      <template v-if="canManage" #actions>
        <AppButton variant="primary" to="/app/surat-masuk/baru">Catat Surat</AppButton>
      </template>
    </PageHeader>

    <div class="sev-toolbar">
      <SearchInput v-model="search" placeholder="Cari nomor, pengirim, perihal…" @search="onSearch" @clear="onSearch" />
      <AppSelect
        v-model="status"
        label="Filter status"
        hide-label
        :options="[
          { value: '', label: 'Semua status' },
          { value: 'registered', label: 'Tercatat' },
          { value: 'disposed', label: 'Didisposisi' },
          { value: 'in_progress', label: 'Diproses' },
          { value: 'archived', label: 'Diarsipkan' },
        ]"
      />
      <AppSelect
        v-model="priority"
        label="Filter prioritas"
        hide-label
        :options="[
          { value: '', label: 'Semua prioritas' },
          { value: 'normal', label: 'Biasa' },
          { value: 'important', label: 'Penting' },
          { value: 'urgent', label: 'Segera' },
        ]"
      />
    </div>

    <div v-if="loading" class="sev-card sev-loading" aria-label="Memuat daftar surat">
      <AppSkeleton height="1rem" />
      <AppSkeleton height="1rem" width="80%" />
      <AppSkeleton height="1rem" width="60%" />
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
        empty-title="Belum ada surat masuk"
        empty-description="Surat yang dicatat akan tampil di sini. Gunakan tombol Catat Surat untuk mencatat surat baru."
      >
        <template #cell-letter_date="{ row }">{{ formatDateId(row.letter_date) }}</template>
        <template #cell-received_date="{ row }">{{ formatDateId(row.received_date) }}</template>
        <template #cell-subject="{ row }">
          <span class="sev-subject">{{ row.subject }}</span>
        </template>
        <template #cell-status="{ row }">
          <StatusBadge :tone="LETTER_STATUS[row.status]?.tone ?? 'neutral'">
            {{ LETTER_STATUS[row.status]?.label ?? row.status }}
          </StatusBadge>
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
              { key: 'subject', label: 'Perihal', value: row.subject },
              { key: 'received', label: 'Diterima', value: formatDateId(row.received_date) },
              { key: 'status', label: 'Status', value: LETTER_STATUS[row.status]?.label ?? row.status },
            ]"
          >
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
.sev-toolbar {
  display: grid;
  grid-template-columns: 1fr 12rem 12rem;
  gap: var(--space-sm);
  margin-bottom: var(--space-md);
}
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-subject {
  display: inline-block; max-width: 22rem;
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: middle;
}
.sev-row-actions { display: inline-flex; gap: 0.125rem; }
.sev-pagination-wrap { margin-top: var(--space-md); }
@media (max-width: 1024px) {
  .sev-toolbar { grid-template-columns: 1fr 1fr; }
}
@media (max-width: 640px) {
  .sev-toolbar { grid-template-columns: 1fr; }
}
</style>
