<script setup>
import { FileCheck, Inbox, Send } from 'lucide-vue-next'
import { ref } from 'vue'
import AppButton from '@/components/AppButton.vue'
import AppDropdown from '@/components/AppDropdown.vue'
import AppPagination from '@/components/AppPagination.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import AppTabs from '@/components/AppTabs.vue'
import AppTextarea from '@/components/AppTextarea.vue'
import AppTooltip from '@/components/AppTooltip.vue'
import BaseModal from '@/components/BaseModal.vue'
import BrandMark from '@/components/BrandMark.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import DataTable from '@/components/DataTable.vue'
import DocumentPreview from '@/components/DocumentPreview.vue'
import DocumentTrail from '@/components/DocumentTrail.vue'
import EmptyState from '@/components/EmptyState.vue'
import FileUploader from '@/components/FileUploader.vue'
import IconButton from '@/components/IconButton.vue'
import MobileDataCard from '@/components/MobileDataCard.vue'
import PageHeader from '@/components/PageHeader.vue'
import SearchInput from '@/components/SearchInput.vue'
import StatCard from '@/components/StatCard.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import TextInput from '@/components/TextInput.vue'
import WorkflowStepper from '@/components/WorkflowStepper.vue'
import {
  DOCUMENT_TRAIL_STEPS,
  INCOMING_TRAIL_STEPS,
  OUTGOING_TRAIL_STEPS,
  canonicalTrailIndexForOutgoing,
  incomingTrailIndex,
  outgoingTrailIndex,
} from '@/components/trails'
import { useToastStore } from '@/stores/toast'

const toast = useToastStore()

const modalOpen = ref(false)
const confirmOpen = ref(false)
const tab = ref('masuk')
const query = ref('')
const page = ref(2)
const demoFiles = ref(null)

const columns = [
  { key: 'nomor', label: 'Nomor' },
  { key: 'perihal', label: 'Perihal' },
  { key: 'status', label: 'Status', align: 'center' },
]

const rows = [
  { id: 1, nomor: '421/001/SMK11/I/2026', perihal: 'Undangan rapat dinas (contoh)', status: 'Baru' },
  { id: 2, nomor: '421/002/SMK11/I/2026', perihal: 'Permohonan data siswa (contoh)', status: 'Disposisi' },
]

const steps = [
  { label: 'Draf', description: 'Contoh' },
  { label: 'Review', description: 'Contoh' },
  { label: 'Persetujuan', description: 'Contoh' },
  { label: 'Arsip', description: 'Contoh' },
]
</script>

<template>
  <div>
    <PageHeader
      title="Pratinjau Komponen"
      description="Halaman internal untuk verifikasi visual fondasi desain. Seluruh data di bawah ini adalah contoh statis, bukan data aplikasi."
      :breadcrumb="[{ label: 'SEVARS', to: '/app/dashboard' }, { label: 'Pratinjau' }]"
    />

    <section class="sev-preview__section sev-card" aria-label="Contoh tombol dan lencana">
      <h2 class="sev-section-title">Tombol & Lencana</h2>
      <div class="sev-preview__row">
        <AppButton variant="primary">Primer</AppButton>
        <AppButton variant="secondary">Sekunder</AppButton>
        <AppButton variant="ghost">Ghost</AppButton>
        <AppButton variant="danger">Bahaya</AppButton>
        <AppButton variant="primary" loading>Memuat</AppButton>
        <IconButton label="Contoh tombol ikon"><Inbox /></IconButton>
      </div>
      <div class="sev-preview__row">
        <StatusBadge tone="primary">Draf</StatusBadge>
        <StatusBadge tone="success" dot>Aktif</StatusBadge>
        <StatusBadge tone="warning" dot>Menunggu</StatusBadge>
        <StatusBadge tone="danger">Ditolak</StatusBadge>
        <StatusBadge tone="info">Info</StatusBadge>
        <StatusBadge tone="neutral">Netral</StatusBadge>
      </div>
    </section>

    <section class="sev-preview__section sev-card" aria-label="Contoh formulir">
      <h2 class="sev-section-title">Formulir</h2>
      <div class="sev-preview__grid">
        <TextInput label="Nomor surat" placeholder="421/…/SMK11/…" required hint="Contoh isian teks." />
        <TextInput label="Dengan galat" value="salah" error="Contoh pesan galat validasi." />
        <AppSelect label="Kategori" :options="[{ value: 'a', label: 'Contoh A' }, { value: 'b', label: 'Contoh B' }]" />
        <SearchInput v-model="query" placeholder="Cari contoh…" />
      </div>
      <AppTextarea label="Keterangan" placeholder="Contoh area teks…" :rows="3" />
      <FileUploader label="Contoh pengunggah" @files-selected="demoFiles = $event" />
      <p v-if="demoFiles" class="sev-caption">Contoh berkas terpilih, belum diunggah ke mana pun.</p>
    </section>

    <section class="sev-preview__section sev-card" aria-label="Contoh tabel dan kartu">
      <h2 class="sev-section-title">Tabel & Kartu Seluler</h2>
      <DataTable :columns="columns" :rows="rows" caption="Contoh statis — ubah lebar layar untuk melihat mode kartu.">
        <template #cell-status="{ value }">
          <StatusBadge :tone="value === 'Baru' ? 'info' : 'warning'">{{ value }}</StatusBadge>
        </template>
        <template #actions>
          <AppButton variant="ghost" size="sm">Detail</AppButton>
        </template>
        <template #card="{ rows: cardRows }">
          <MobileDataCard
            v-for="row in cardRows"
            :key="row.id"
            :title="row.nomor"
            :fields="[{ key: 'perihal', label: 'Perihal', value: row.perihal }, { key: 'status', label: 'Status', value: row.status }]"
          />
        </template>
      </DataTable>
      <AppPagination :current-page="page" :last-page="5" :total="72" :from="16" :to="30" @page="page = $event" />
    </section>

    <section class="sev-preview__section sev-card" aria-label="Contoh umpan balik">
      <h2 class="sev-section-title">Umpan Balik</h2>
      <div class="sev-preview__row">
        <AppButton variant="secondary" @click="toast.success('Contoh notifikasi berhasil.')">Toast sukses</AppButton>
        <AppButton variant="secondary" @click="toast.error('Contoh notifikasi galat.')">Toast galat</AppButton>
        <AppButton variant="secondary" @click="modalOpen = true">Buka modal</AppButton>
        <AppButton variant="secondary" @click="confirmOpen = true">Buka konfirmasi</AppButton>
      </div>
      <div class="sev-preview__grid">
        <AppSkeleton height="1rem" />
        <AppSkeleton height="1rem" width="60%" />
      </div>
      <EmptyState title="Contoh keadaan kosong" description="Contoh deskripsi keadaan kosong." />
    </section>

    <section class="sev-preview__section sev-card" aria-label="Contoh navigasi kecil">
      <h2 class="sev-section-title">Tab, Dropdown & Tooltip</h2>
      <AppTabs v-model="tab" :tabs="[{ value: 'masuk', label: 'Masuk', count: 3 }, { value: 'keluar', label: 'Keluar' }]" />
      <div class="sev-preview__row">
        <AppDropdown label="Contoh menu">
          <template #trigger="{ toggle, open }">
            <AppButton variant="secondary" :aria-expanded="open" @click="toggle">Contoh dropdown</AppButton>
          </template>
          <template #default="{ close }">
            <button type="button" @click="close()">Contoh aksi satu</button>
            <button type="button" @click="close()">Contoh aksi dua</button>
          </template>
        </AppDropdown>
        <AppTooltip text="Contoh tooltip informatif.">
          <AppButton variant="ghost" size="sm">Arahkan saya</AppButton>
        </AppTooltip>
      </div>
    </section>

    <section class="sev-preview__section" aria-label="Contoh kartu statistik">
      <div class="sev-preview__stats">
        <StatCard label="Contoh metrik" value="128"><template #icon><Send /></template></StatCard>
        <StatCard label="Contoh tertunda" value="6" tone="warning"><template #icon><Inbox /></template></StatCard>
        <StatCard label="Contoh selesai" value="97" tone="success"><template #icon><FileCheck /></template></StatCard>
      </div>
    </section>

    <section class="sev-preview__section sev-card" aria-label="Contoh alur kerja dan dokumen">
      <h2 class="sev-section-title">Alur Kerja & Dokumen</h2>
      <WorkflowStepper :steps="steps" :active="1" />
      <hr class="sev-divider" />
      <DocumentPreview
        title="Contoh pratinjau dokumen"
        :meta="[{ label: 'Nomor', value: '421/000/SMK11/2026 (contoh)' }, { label: 'Status', value: 'Draf (contoh)' }]"
      />
    </section>

    <section class="sev-preview__section sev-card" aria-label="Contoh identitas SEVARS">
      <h2 class="sev-section-title">BrandMark — aset asli</h2>
      <div class="sev-preview__row sev-preview__row--marks">
        <BrandMark variant="sevars" size="lg" />
        <BrandMark variant="school" size="lg" />
        <BrandMark variant="lockup" size="lg" />
      </div>
      <div class="sev-preview__row sev-preview__row--marks sev-preview__row--dark">
        <BrandMark variant="sevars" size="md" theme="dark" />
        <BrandMark variant="lockup" size="md" theme="dark" />
      </div>
    </section>

    <section class="sev-preview__section sev-card" aria-label="Contoh document trail">
      <h2 class="sev-section-title">DocumentTrail — dari status asli</h2>
      <p class="sev-eyebrow">Surat keluar · in_review</p>
      <DocumentTrail :steps="OUTGOING_TRAIL_STEPS" :active="outgoingTrailIndex('in_review')" />
      <hr class="sev-divider" />
      <p class="sev-eyebrow">Surat masuk · disposed</p>
      <DocumentTrail :steps="INCOMING_TRAIL_STEPS" :active="incomingTrailIndex('disposed')" />
      <hr class="sev-divider" />
      <p class="sev-eyebrow">Kanonik · approved</p>
      <DocumentTrail :steps="DOCUMENT_TRAIL_STEPS" :active="canonicalTrailIndexForOutgoing('approved')" />
      <hr class="sev-divider" />
      <p class="sev-eyebrow">Vertikal · signed (semua selesai saat archived)</p>
      <div class="sev-preview__trail-grid">
        <DocumentTrail
          :steps="OUTGOING_TRAIL_STEPS"
          :active="outgoingTrailIndex('signed')"
          orientation="vertical"
        />
        <DocumentTrail
          :steps="OUTGOING_TRAIL_STEPS"
          :active="outgoingTrailIndex('archived')"
          orientation="vertical"
          compact
        />
      </div>
    </section>

    <BaseModal :open="modalOpen" title="Contoh modal" @close="modalOpen = false">
      <p class="sev-body">Contoh isi modal dengan perilaku backdrop, Escape, dan mode hampir-layar-penuh di seluler.</p>
      <template #footer>
        <AppButton variant="secondary" @click="modalOpen = false">Tutup</AppButton>
      </template>
    </BaseModal>

    <ConfirmDialog
      :open="confirmOpen"
      title="Contoh konfirmasi"
      message="Contoh dialog konfirmasi sebelum tindakan penting."
      @close="confirmOpen = false"
      @confirm="confirmOpen = false; toast.info('Contoh konfirmasi diterima.')"
    />
  </div>
</template>

<style scoped>
.sev-preview__section { padding: var(--space-lg); margin-bottom: var(--space-lg); }
section.sev-preview__section:not(.sev-card) { padding: 0; }
.sev-preview__section .sev-section-title { margin-bottom: var(--space-md); }
.sev-preview__row { display: flex; gap: var(--space-sm); flex-wrap: wrap; align-items: center; margin-bottom: var(--space-md); }
.sev-preview__row--marks { gap: var(--space-xl); }
.sev-preview__row--dark { background: var(--sidebar); border-radius: var(--radius-md); padding: var(--space-md); }
.sev-preview__trail-grid { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-xl); }
.sev-preview__section .sev-eyebrow { margin-bottom: var(--space-sm); }
@media (max-width: 640px) {
  .sev-preview__trail-grid { grid-template-columns: 1fr; }
}
.sev-preview__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: var(--space-md); margin-bottom: var(--space-md); }
.sev-preview__stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: var(--space-md); }
</style>
