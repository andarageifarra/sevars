<script setup>
import { DatabaseBackup, Download, Plus, RefreshCw, Trash2 } from 'lucide-vue-next'
import { onMounted, ref } from 'vue'
import { toApiError } from '@/api/client'
import { createBackup, deleteBackup, downloadBackup, listBackups } from '@/api/system'
import AppButton from '@/components/AppButton.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import DataTable from '@/components/DataTable.vue'
import EmptyState from '@/components/EmptyState.vue'
import MobileDataCard from '@/components/MobileDataCard.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useToastStore } from '@/stores/toast'

const toast = useToastStore()

const backups = ref([])
const loading = ref(true)
const loadError = ref('')
const creating = ref(false)
const confirmDelete = ref({ open: false, target: null, loading: false })

const columns = [
  { key: 'filename', label: 'Berkas' },
  { key: 'size', label: 'Ukuran', align: 'right' },
  { key: 'created_at', label: 'Dibuat' },
]

function formatSize(bytes) {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / 1024 / 1024).toFixed(2)} MB`
}

function formatDateTime(iso) {
  if (!iso) return '—'
  try {
    return new Date(iso).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
  } catch {
    return '—'
  }
}

async function fetchBackups() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await listBackups()
    backups.value = data.data ?? []
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

async function handleCreate() {
  creating.value = true
  try {
    await createBackup()
    toast.success('Backup database dibuat.')
    await fetchBackups()
  } catch (error) {
    toast.error(toApiError(error).message)
  } finally {
    creating.value = false
  }
}

async function handleDownload(row) {
  try {
    const response = await downloadBackup(row.filename)
    const url = URL.createObjectURL(new Blob([response.data], { type: 'application/sql' }))
    const a = document.createElement('a')
    a.href = url
    a.download = row.filename
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
  } catch {
    toast.error('Berkas tidak dapat diunduh.')
  }
}

async function handleDelete() {
  const target = confirmDelete.value.target
  if (!target) return
  confirmDelete.value.loading = true
  try {
    await deleteBackup(target.filename)
    toast.success('Backup dihapus.')
    confirmDelete.value = { open: false, target: null, loading: false }
    await fetchBackups()
  } catch (error) {
    confirmDelete.value.loading = false
    toast.error(toApiError(error).message)
  }
}

onMounted(fetchBackups)
</script>

<template>
  <div>
    <PageHeader
      title="Pengaturan"
      description="Konfigurasi sistem dan pemeliharaan data SEVARS."
      :breadcrumb="[{ label: 'SEVARS', to: '/app/dashboard' }, { label: 'Pengaturan' }]"
    />

    <section class="sev-card sev-section" aria-label="Informasi aplikasi">
      <h2 class="sev-section-title">Informasi Aplikasi</h2>
      <dl class="sev-info">
        <div><dt>Aplikasi</dt><dd>SEVARS — Sebelas Archive System</dd></div>
        <div><dt>Instansi</dt><dd>SMKN 11 Bandung</dd></div>
        <div><dt>Basis data</dt><dd>db_sevars_asli (MySQL)</dd></div>
      </dl>
    </section>

    <section class="sev-card sev-section" aria-label="Backup database">
      <div class="sev-section__head">
        <div>
          <h2 class="sev-section-title">Backup Database</h2>
          <p class="sev-caption">Salinan utuh basis data dalam format SQL. Unduh dan simpan di lokasi aman.</p>
        </div>
        <div class="sev-section__actions">
          <AppButton variant="secondary" size="sm" :disabled="loading" @click="fetchBackups">
            <RefreshCw aria-hidden="true" /> Muat ulang
          </AppButton>
          <AppButton variant="primary" size="sm" :loading="creating" @click="handleCreate">
            <Plus aria-hidden="true" /> Buat backup
          </AppButton>
        </div>
      </div>

      <div v-if="loading" class="sev-loading" aria-label="Memuat backup">
        <AppSkeleton height="1rem" />
        <AppSkeleton height="1rem" width="70%" />
      </div>

      <div v-else-if="loadError">
        <EmptyState title="Gagal memuat backup" :description="loadError">
          <template #action><AppButton variant="primary" @click="fetchBackups">Coba lagi</AppButton></template>
        </EmptyState>
      </div>

      <DataTable
        v-else
        :columns="columns"
        :rows="backups"
        empty-title="Belum ada backup"
        empty-description="Buat salinan pertama basis data dengan tombol di atas."
      >
        <template #cell-filename="{ row }"><span class="sev-mono">{{ row.filename }}</span></template>
        <template #cell-size="{ row }">{{ formatSize(row.size) }}</template>
        <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at) }}</template>
        <template #actions="{ row }">
          <div class="sev-row-actions">
            <AppButton variant="ghost" size="sm" @click="handleDownload(row)">
              <Download aria-hidden="true" /> Unduh
            </AppButton>
            <AppButton variant="ghost" size="sm" @click="confirmDelete = { open: true, target: row, loading: false }">
              <Trash2 aria-hidden="true" /> Hapus
            </AppButton>
          </div>
        </template>
        <template #card="{ rows: cardRows }">
          <MobileDataCard
            v-for="row in cardRows"
            :key="row.filename"
            :title="row.filename"
            :fields="[
              { key: 'size', label: 'Ukuran', value: formatSize(row.size) },
              { key: 'date', label: 'Dibuat', value: formatDateTime(row.created_at) },
            ]"
          >
            <template #actions>
              <AppButton variant="secondary" size="sm" @click="handleDownload(row)">
                <Download aria-hidden="true" /> Unduh
              </AppButton>
              <AppButton variant="secondary" size="sm" @click="confirmDelete = { open: true, target: row, loading: false }">
                <Trash2 aria-hidden="true" /> Hapus
              </AppButton>
            </template>
          </MobileDataCard>
        </template>
      </DataTable>
    </section>

    <ConfirmDialog
      :open="confirmDelete.open"
      :title="`Hapus ${confirmDelete.target?.filename}?`"
      message="Berkas backup dihapus dari server dan tidak dapat dikembalikan."
      confirm-label="Ya, hapus"
      danger
      :loading="confirmDelete.loading"
      @close="confirmDelete.open = false"
      @confirm="handleDelete"
    />
  </div>
</template>

<style scoped>
.sev-section { padding: var(--space-xl); margin-bottom: var(--space-lg); }
.sev-section .sev-section-title { margin-bottom: var(--space-md); }
.sev-info { margin: 0; display: flex; flex-direction: column; }
.sev-info > div {
  display: grid; grid-template-columns: 10rem 1fr; gap: var(--space-md);
  padding: var(--space-sm) 0; border-bottom: 1px solid var(--divider);
  font-size: var(--text-sm);
}
.sev-info > div:last-child { border-bottom: 0; }
.sev-info dt { color: var(--text-muted); }
.sev-info dd { margin: 0; font-weight: var(--font-medium); }
.sev-section__head { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-md); flex-wrap: wrap; margin-bottom: var(--space-md); }
.sev-section__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; }
.sev-loading { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-mono { font-family: var(--font-mono); font-size: var(--text-xs); overflow-wrap: anywhere; }
.sev-row-actions { display: inline-flex; gap: 0.125rem; }
.sev-row-actions svg, .sev-section__actions svg { width: 1rem; height: 1rem; }
@media (max-width: 480px) {
  .sev-info > div { grid-template-columns: 1fr; gap: 0; }
}
</style>
