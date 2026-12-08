<script setup>
import { ArrowLeft, Download } from 'lucide-vue-next'
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { getArchive } from '@/api/archive'
import { toApiError } from '@/api/client'
import { downloadLetterFile, getLetter } from '@/api/letters'
import { getFinalOutgoingDocument } from '@/api/outgoing'
import AppButton from '@/components/AppButton.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import EmptyState from '@/components/EmptyState.vue'
import IconButton from '@/components/IconButton.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { useToastStore } from '@/stores/toast'
import { ARCHIVE_PHASE, ARCHIVE_TYPE, formatDateId } from './labels'

const route = useRoute()
const router = useRouter()
const toast = useToastStore()

const archive = ref(null)
const loading = ref(true)
const loadError = ref('')
const originalFile = ref(null)
const documentUrl = ref('')
const documentLoading = ref(false)

async function fetchArchive() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await getArchive(route.params.id)
    archive.value = data.data
    await loadArchivedDocument()
  } catch (error) {
    const apiError = toApiError(error)
    loadError.value = apiError.status === 404 ? 'Arsip ini tidak ditemukan. Periksa kembali tautannya.' : apiError.message
  } finally {
    loading.value = false
  }
}

async function loadArchivedDocument() {
  clearDocumentUrl()
  if (!archive.value?.letter?.id) return
  documentLoading.value = true
  try {
    if (archive.value.type === 'outgoing') {
      const { data } = await getFinalOutgoingDocument(archive.value.letter.id)
      documentUrl.value = URL.createObjectURL(new Blob([data], { type: 'application/pdf' }))
      return
    }

    const { data: letterResponse } = await getLetter(archive.value.letter.id)
    originalFile.value = letterResponse.data.file ?? null
    if (originalFile.value?.mime === 'application/pdf') {
      const { data } = await downloadLetterFile(archive.value.letter.id)
      documentUrl.value = URL.createObjectURL(new Blob([data], { type: 'application/pdf' }))
    }
  } catch {
    documentUrl.value = ''
  } finally {
    documentLoading.value = false
  }
}

function clearDocumentUrl() {
  if (documentUrl.value) URL.revokeObjectURL(documentUrl.value)
  documentUrl.value = ''
}

function letterLink() {
  if (!archive.value) return '/app/arsip'
  return archive.value.type === 'incoming'
    ? `/app/surat-masuk/${archive.value.letter?.id}`
    : `/app/surat-keluar/${archive.value.letter?.id}`
}

async function handleDownload() {
  try {
    const response = archive.value.type === 'outgoing'
      ? await getFinalOutgoingDocument(archive.value.letter.id, true)
      : await downloadLetterFile(archive.value.letter.id)
    const mime = archive.value.type === 'outgoing' ? 'application/pdf' : (originalFile.value?.mime || 'application/octet-stream')
    const filename = archive.value.type === 'outgoing'
      ? `surat-keluar-${archive.value.letter?.letter_number?.replace(/[^a-zA-Z0-9.-]+/g, '-')}.pdf`
      : (originalFile.value?.name || archive.value.letter?.subject || 'berkas')
    const url = URL.createObjectURL(new Blob([response.data], { type: mime }))
    const a = document.createElement('a')
    a.href = url
    a.download = filename
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
  } catch {
    toast.error('Dokumen arsip tidak dapat diunduh.')
  }
}

onMounted(fetchArchive)
onBeforeUnmount(clearDocumentUrl)
watch(
  () => route.params.id,
  () => {
    clearDocumentUrl()
    originalFile.value = null
    fetchArchive()
  },
)
</script>

<template>
  <div class="sev-page">
    <div v-if="loading" class="sev-loading" aria-label="Memuat detail arsip">
      <AppSkeleton height="1.5rem" width="50%" />
      <AppSkeleton height="1rem" />
      <AppSkeleton height="6rem" />
    </div>

    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="secondary" to="/app/arsip">Kembali</AppButton></template>
      </EmptyState>
    </div>

    <template v-else-if="archive">
      <nav class="ws-crumb" aria-label="Breadcrumb">
        <IconButton label="Kembali ke Arsip" @click="router.push('/app/arsip')">
          <ArrowLeft aria-hidden="true" />
        </IconButton>
        <router-link to="/app/arsip">Arsip</router-link>
      </nav>
      <header class="ws-context">
        <div class="ws-context__main">
          <h1 class="ws-title">{{ archive.letter?.subject ?? 'Arsip' }}</h1>
          <p class="sev-doc-number">{{ archive.letter?.registration_number }}</p>
          <div class="ws-badges">
            <StatusBadge :tone="ARCHIVE_PHASE[archive.phase]?.tone ?? 'neutral'">
              {{ ARCHIVE_PHASE[archive.phase]?.label ?? archive.phase }}
            </StatusBadge>
            <StatusBadge tone="neutral">
              {{ ARCHIVE_TYPE[archive.type]?.label ?? archive.type }}
            </StatusBadge>
          </div>
        </div>
        <div class="ws-context__actions">
          <AppButton variant="primary" :to="letterLink()">Buka surat asal</AppButton>
        </div>
      </header>

      <div class="ws-cols">
        <section class="ws-group" aria-label="Dokumen yang diarsipkan">
          <div class="ws-archive-document">
            <div v-if="documentLoading" class="ws-archive-document__loading"><AppSkeleton height="24rem" /></div>
            <iframe
              v-else-if="documentUrl"
              :src="documentUrl"
              class="ws-archive-document__frame"
              :title="archive.type === 'outgoing' ? 'Pratinjau PDF final surat keluar arsip' : 'Pratinjau berkas surat masuk arsip'"
            />
            <div v-else-if="archive.type === 'incoming' && originalFile" class="ws-archive-document__file">
              <span>{{ originalFile.name }} · Pratinjau tersedia untuk PDF</span>
            </div>
            <p v-else class="ws-archive-document__empty">Dokumen tidak tersedia untuk pratinjau.</p>
          </div>
          <div class="ws-meta__row">
            <p class="sev-meta-label">Nomor Surat</p>
            <p class="sev-doc-number">{{ archive.letter?.letter_number ?? '—' }}</p>
          </div>
          <div v-if="archive.letter?.sender" class="ws-meta__row">
            <p class="sev-meta-label">Pengirim</p>
            <p class="sev-meta-value">{{ archive.letter.sender }}</p>
          </div>
          <div v-if="archive.letter?.received_date" class="ws-meta__row">
            <p class="sev-meta-label">Diterima</p>
            <p class="sev-meta-value">{{ formatDateId(archive.letter.received_date) }}</p>
          </div>
          <div v-if="archive.letter?.signed_at" class="ws-meta__row">
            <p class="sev-meta-label">Ditandatangani</p>
            <p class="sev-meta-value">{{ formatDateId(archive.letter.signed_at) }}</p>
          </div>
          <div v-if="archive.notes" class="ws-meta__row">
            <p class="sev-meta-label">Catatan</p>
            <p class="sev-meta-value">{{ archive.notes }}</p>
          </div>
          <div class="ws-group__actions">
            <AppButton v-if="archive.type === 'incoming' ? originalFile : true" variant="secondary" @click="handleDownload">
              <Download aria-hidden="true" /> {{ archive.type === 'outgoing' ? 'Unduh dokumen final' : 'Unduh berkas asli' }}
            </AppButton>
          </div>
        </section>

        <section class="ws-group" aria-label="Penyimpanan dan retensi">
          <div class="ws-meta__row">
            <p class="sev-meta-label">Kategori dan klasifikasi</p>
            <p class="sev-meta-value">
              {{ archive.classification ? `${archive.classification.code}: ${archive.classification.title}` : archive.category?.name ?? '—' }}
            </p>
            <p v-if="archive.classification && archive.category" class="sev-caption">
              Kategori lama: {{ archive.category.name }}
            </p>
          </div>
          <div class="ws-meta__row">
            <p class="sev-meta-label">Jadwal Retensi</p>
            <p class="sev-meta-value">{{ archive.retention?.name ?? 'Tanpa jadwal' }}</p>
          </div>
          <div v-if="archive.schedule.active_years !== null" class="ws-meta__row">
            <p class="sev-meta-label">Masa Simpan</p>
            <p class="sev-meta-value">{{ archive.schedule.active_years }} tahun aktif dan {{ archive.schedule.inactive_years }} tahun inaktif</p>
          </div>
          <div class="ws-meta__row">
            <p class="sev-meta-label">Diarsipkan</p>
            <p class="sev-meta-value">{{ formatDateId(archive.archived_at) }} · {{ archive.archiver?.name ?? '—' }}</p>
          </div>
          <div class="ws-meta__row">
            <p class="sev-meta-label">Kedaluwarsa</p>
            <p class="sev-meta-value">{{ formatDateId(archive.expires_at) }}</p>
          </div>
        </section>
      </div>
    </template>
  </div>
</template>

<style scoped>
.sev-loading { padding: var(--space-xl); display: flex; flex-direction: column; gap: var(--space-md); }
.ws-crumb { display: flex; align-items: center; gap: var(--space-sm); font-size: var(--text-sm); color: var(--text-muted); }
.ws-crumb a { color: var(--text-muted); font-weight: var(--font-medium); }
.ws-context {
  display: flex; align-items: flex-start; justify-content: space-between;
  gap: var(--space-md); flex-wrap: wrap;
  padding-bottom: var(--space-md);
  border-bottom: 2px solid var(--ink);
  position: relative;
}
.ws-context::after { content: ''; position: absolute; left: 0; bottom: -2px; width: 5.5rem; border-bottom: 2px solid var(--accent-tick); }
.ws-context__main { min-width: 0; flex: 1 1 24rem; display: flex; flex-direction: column; gap: var(--space-xs); }
.ws-context__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; padding-top: 0.25rem; }
.ws-title {
  margin: 0;
  font-size: 1.5rem; font-weight: var(--font-extrabold);
  line-height: var(--leading-tight); letter-spacing: var(--tracking-tight);
  overflow-wrap: anywhere;
}
.ws-badges { display: flex; gap: var(--space-xs); flex-wrap: wrap; margin-top: var(--space-xs); }
.ws-cols { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-md); align-items: start; margin-top: var(--space-md); }
.ws-group {
  display: flex; flex-direction: column;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-doc);
  padding: var(--space-md) var(--space-lg);
}
.ws-group:first-child { border-top: 3px solid var(--ink); }
.ws-meta__row { padding: var(--space-sm) 0; border-bottom: 1px solid var(--divider); }
.ws-meta__row:last-child { border-bottom: 0; }
.ws-meta__row .sev-meta-label { margin-bottom: 0.125rem; }
.ws-group__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; padding-top: var(--space-md); }
.ws-archive-document { margin-bottom: var(--space-sm); }
.ws-archive-document__frame { display: block; width: 100%; height: clamp(24rem, 65svh, 48rem); border: 1px solid var(--border); background: #fff; }
.ws-archive-document__loading { padding: var(--space-sm); }
.ws-archive-document__file, .ws-archive-document__empty { margin: 0; padding: var(--space-sm); color: var(--text-muted); font-size: var(--text-sm); }
@media (max-width: 1024px) {
  .ws-cols { grid-template-columns: 1fr; }
}
@media (max-width: 480px) {
  .ws-title { font-size: var(--text-xl); }
}
@media (max-width: 767px) {
  .ws-context__actions { width: 100%; }
  .ws-context__actions > * { flex: 1 1 auto; }
  .ws-cols { gap: var(--space-sm); }
  .ws-group { padding: var(--space-sm) var(--space-md); min-width: 0; width: 100%; }
  .ws-archive-document__frame { width: 100%; max-width: 100%; height: min(62svh, 34rem); min-height: 22rem; }
  .ws-meta__row { overflow-wrap: anywhere; }
}
</style>
