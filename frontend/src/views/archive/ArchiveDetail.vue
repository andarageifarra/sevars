<script setup>
import { Download, FileText } from 'lucide-vue-next'
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { getArchive } from '@/api/archive'
import { toApiError } from '@/api/client'
import { downloadLetterFile } from '@/api/letters'
import AppButton from '@/components/AppButton.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { useToastStore } from '@/stores/toast'
import { ARCHIVE_PHASE, ARCHIVE_TYPE, formatDateId } from './labels'

const route = useRoute()
const toast = useToastStore()

const archive = ref(null)
const loading = ref(true)
const loadError = ref('')

async function fetchArchive() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await getArchive(route.params.id)
    archive.value = data.data
  } catch (error) {
    const apiError = toApiError(error)
    loadError.value = apiError.status === 404 ? 'Data tidak ditemukan. Periksa kembali alamat.' : apiError.message
  } finally {
    loading.value = false
  }
}

function letterLink() {
  if (!archive.value) return '/app/arsip'
  return archive.value.type === 'incoming'
    ? `/app/surat-masuk/${archive.value.letter?.id}`
    : `/app/surat-keluar/${archive.value.letter?.id}`
}

async function handleDownload() {
  try {
    const response = await downloadLetterFile(archive.value.letter.id)
    const url = URL.createObjectURL(new Blob([response.data], { type: 'application/octet-stream' }))
    const a = document.createElement('a')
    a.href = url
    a.download = archive.value.letter?.subject ?? 'berkas'
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
  } catch {
    toast.error('Berkas tidak dapat diunduh.')
  }
}

onMounted(fetchArchive)
watch(
  () => route.params.id,
  () => fetchArchive(),
)
</script>

<template>
  <div>
    <PageHeader
      title="Detail Arsip"
      description="Metadata penyimpanan, jadwal retensi, dan tautan ke surat asal."
      :breadcrumb="[
        { label: 'SEVARS', to: '/app/dashboard' },
        { label: 'Arsip', to: '/app/arsip' },
        { label: 'Detail' },
      ]"
      back-to="/app/arsip"
    >
      <template v-if="archive" #actions>
        <StatusBadge :tone="ARCHIVE_PHASE[archive.phase]?.tone ?? 'neutral'">
          {{ ARCHIVE_PHASE[archive.phase]?.label ?? archive.phase }}
        </StatusBadge>
      </template>
    </PageHeader>

    <div v-if="loading" class="sev-card sev-loading" aria-label="Memuat detail arsip">
      <AppSkeleton height="1.5rem" width="50%" />
      <AppSkeleton height="1rem" />
      <AppSkeleton height="6rem" />
    </div>

    <div v-else-if="loadError" class="sev-card">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="secondary" to="/app/arsip">Kembali</AppButton></template>
      </EmptyState>
    </div>

    <div v-else-if="archive" class="sev-detail-grid">
      <section class="sev-card sev-meta" aria-label="Dokumen yang diarsipkan">
        <div class="sev-meta__head">
          <FileText class="sev-meta__icon" aria-hidden="true" />
          <div>
            <h2 class="sev-card-title">{{ archive.letter?.subject ?? 'Arsip' }}</h2>
            <p class="sev-caption">
              {{ ARCHIVE_TYPE[archive.type]?.label }} · {{ archive.letter?.registration_number }}
            </p>
          </div>
        </div>
        <dl class="sev-meta__list">
          <div><dt>Nomor Surat</dt><dd>{{ archive.letter?.letter_number ?? '—' }}</dd></div>
          <div v-if="archive.letter?.sender"><dt>Pengirim</dt><dd>{{ archive.letter.sender }}</dd></div>
          <div v-if="archive.letter?.received_date"><dt>Diterima</dt><dd>{{ formatDateId(archive.letter.received_date) }}</dd></div>
          <div v-if="archive.letter?.signed_at"><dt>Ditandatangani</dt><dd>{{ formatDateId(archive.letter.signed_at) }}</dd></div>
          <div v-if="archive.notes"><dt>Catatan</dt><dd>{{ archive.notes }}</dd></div>
        </dl>
        <div class="sev-meta__actions">
          <AppButton variant="primary" :to="letterLink()">Buka surat asal</AppButton>
          <AppButton v-if="archive.type === 'incoming'" variant="secondary" @click="handleDownload">
            <Download aria-hidden="true" /> Unduh berkas
          </AppButton>
        </div>
      </section>

      <section class="sev-card sev-meta" aria-label="Jadwal retensi">
        <h2 class="sev-section-title">Penyimpanan & Retensi</h2>
        <dl class="sev-meta__list">
          <div><dt>Kategori</dt><dd>{{ archive.category?.name ?? '—' }}</dd></div>
          <div>
            <dt>Klasifikasi</dt>
            <dd>{{ archive.classification ? `${archive.classification.code} — ${archive.classification.title}` : '—' }}</dd>
          </div>
          <div><dt>Jadwal Retensi</dt><dd>{{ archive.retention?.name ?? 'Tanpa jadwal' }}</dd></div>
          <div v-if="archive.schedule.active_years !== null">
            <dt>Masa Simpan</dt>
            <dd>{{ archive.schedule.active_years }} th aktif / {{ archive.schedule.inactive_years }} th inaktif</dd>
          </div>
          <div><dt>Diarsipkan</dt><dd>{{ formatDateId(archive.archived_at) }}</dd></div>
          <div><dt>Kedaluwarsa</dt><dd>{{ formatDateId(archive.expires_at) }}</dd></div>
          <div><dt>Pengarsip</dt><dd>{{ archive.archiver?.name ?? '—' }}</dd></div>
        </dl>
      </section>
    </div>
  </div>
</template>

<style scoped>
.sev-loading { padding: var(--space-xl); display: flex; flex-direction: column; gap: var(--space-md); }
.sev-detail-grid { display: grid; grid-template-columns: 1.1fr 1fr; gap: var(--space-lg); align-items: start; }
.sev-meta { padding: var(--space-xl); }
.sev-meta__head { display: flex; gap: var(--space-md); align-items: flex-start; margin-bottom: var(--space-md); }
.sev-meta__icon { width: 2rem; height: 2rem; color: var(--primary); flex-shrink: 0; }
.sev-meta .sev-section-title { margin-bottom: var(--space-md); }
.sev-meta__list { margin: 0; display: flex; flex-direction: column; }
.sev-meta__list > div {
  display: grid; grid-template-columns: 9rem 1fr; gap: var(--space-md);
  padding: var(--space-sm) 0; border-bottom: 1px solid var(--divider);
  font-size: var(--text-sm);
}
.sev-meta__list > div:last-child { border-bottom: 0; }
.sev-meta__list dt { color: var(--text-muted); }
.sev-meta__list dd { margin: 0; color: var(--text-primary); overflow-wrap: anywhere; }
.sev-meta__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; margin-top: var(--space-md); }
@media (max-width: 1024px) {
  .sev-detail-grid { grid-template-columns: 1fr; }
}
@media (max-width: 480px) {
  .sev-meta { padding: var(--space-lg); }
  .sev-meta__list > div { grid-template-columns: 1fr; gap: 0; }
}
</style>
