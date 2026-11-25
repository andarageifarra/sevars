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
  <div class="sev-page">
    <PageHeader
      title="Backup"
      hide-title
    />

    <section class="sev-group" aria-label="Backup database">
      <div class="sev-group__head">
        <div>
          <h2 class="sev-card-title">Backup Database</h2>
          <p class="sev-caption">Salinan basis data (SQL). Simpan di lokasi aman.</p>
        </div>
        <div class="sev-group__actions">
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
        empty-description="Backup baru dapat dibuat dengan tombol di atas."
      >
        <template #cell-filename="{ row }"><span class="sev-doc-number">{{ row.filename }}</span></template>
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
.sev-group {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  padding: var(--space-md) var(--space-lg);
}
.sev-group__row { padding: var(--space-sm) 0; border-bottom: 1px solid var(--divider); }
.sev-group__row:last-child { border-bottom: 0; }
.sev-group__row .sev-meta-label { margin-bottom: 0.125rem; }
.sev-group__head { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-md); flex-wrap: wrap; margin-bottom: var(--space-md); }
.sev-group__head .sev-caption { margin-top: 0.25rem; }
.sev-group__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; }
.sev-loading { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-row-actions { display: inline-flex; gap: 0.125rem; }
.sev-row-actions svg, .sev-group__actions svg { width: 1rem; height: 1rem; }
</style>
