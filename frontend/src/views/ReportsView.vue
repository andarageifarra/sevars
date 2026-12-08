<script setup>
import { ArrowDownToLine } from 'lucide-vue-next'
import {
  ArcElement,
  BarElement,
  CategoryScale,
  Chart as ChartJS,
  Legend,
  LinearScale,
  Title,
  Tooltip,
} from 'chart.js'
import { computed, onMounted, ref } from 'vue'
import { toApiError } from '@/api/client'
import { exportIncoming, exportOutgoing, getMonthly, getSummary } from '@/api/reports'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useToastStore } from '@/stores/toast'
import { Bar, Doughnut } from 'vue-chartjs'

ChartJS.register(CategoryScale, LinearScale, BarElement, ArcElement, Title, Tooltip, Legend)

const toast = useToastStore()

const summary = ref(null)
const monthly = ref({ labels: [], series: [] })
const loading = ref(true)
const loadError = ref('')
const months = ref(6)
const exporting = ref(null)
const exportStatus = ref('')
const exportIncomingNature = ref('')

const scope = computed(() => summary.value?.scope ?? null)
const archiveBreakdown = computed(() => summary.value?.archive_breakdown ?? null)
const archiveKinds = [
  { key: 'incoming', label: 'Surat masuk' },
  { key: 'outgoing', label: 'Surat keluar' },
]

const PALETTE = ['#2563eb', '#16a34a', '#d97706', '#0891b2', '#dc2626', '#94a3b8', '#1e40af', '#475569']

const barData = computed(() => ({
  labels: monthly.value.labels,
  datasets: monthly.value.series.map((s, i) => ({
    label: s.label,
    data: s.data,
    backgroundColor: PALETTE[i % PALETTE.length],
    borderRadius: 4,
  })),
}))

const barOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: { legend: { position: 'bottom' } },
  scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
}

const doughnutSource = computed(() => {
  if (!summary.value) return null
  if (scope.value === 'kepala_sekolah') {
    const d = summary.value.dispositions_to_me ?? {}
    return { title: 'Disposisi diterima saya', entries: [['Menunggu', d.pending ?? 0], ['Diproses', d.in_progress ?? 0], ['Selesai', d.completed ?? 0]] }
  }
  const incoming = summary.value.incoming_letters ?? {}
  return {
    title: 'Status surat masuk',
    entries: [
      ['Tercatat', incoming.registered ?? 0],
      ['Didisposisi', incoming.disposed ?? 0],
      ['Diproses', incoming.in_progress ?? 0],
      ['Diarsipkan', incoming.archived ?? 0],
    ],
  }
})

const doughnutData = computed(() => {
  const source = doughnutSource.value
  if (!source) return { labels: [], datasets: [] }
  return {
    labels: source.entries.map(([label]) => label),
    datasets: [{
      data: source.entries.map(([, value]) => value),
      backgroundColor: source.entries.map((_, index) => PALETTE[index % PALETTE.length]),
    }],
  }
})

const hasMonthlyActivity = computed(() => monthly.value.series
  .some((series) => series.data.some((value) => Number(value) > 0)))
const doughnutEntries = computed(() => doughnutSource.value?.entries.map(([label, value], index) => ({
  label,
  value,
  color: PALETTE[index % PALETTE.length],
})) ?? [])
const hasDoughnutActivity = computed(() => doughnutEntries.value
  .some((entry) => Number(entry.value) > 0))

const doughnutOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: { legend: { display: false } },
}

const archiveGroups = [
  { key: 'by_category', label: 'Kategori' },
  { key: 'by_classification', label: 'Klasifikasi' },
]

function hasArchiveData(kind) {
  return archiveGroups.some((group) => archiveBreakdown.value?.[kind.key]?.[group.key]?.length)
}

const metrics = computed(() => {
  if (!summary.value) return []
  const s = summary.value
  if (s.scope === 'admin') {
    return [
      { label: 'Total pengguna', value: s.users.total },
      { label: 'Menunggu persetujuan akun', value: s.users.pending },
      { label: 'Surat masuk', value: s.incoming_letters.total },
      { label: 'Surat keluar', value: s.outgoing_letters.total },
      { label: 'Disposisi tertunda', value: s.dispositions.pending },
      { label: 'Arsip aktif', value: s.archives.active },
    ]
  }
  if (s.scope === 'kepala_sekolah') {
    return [
      { label: 'Perlu persetujuan', value: s.approval_queue },
      { label: 'Telah disetujui', value: s.outgoing_letters.approved },
      { label: 'Disposisi menunggu saya', value: s.dispositions_to_me.pending },
      { label: 'Keputusan saya', value: (s.my_approvals.approved ?? 0) + (s.my_approvals.rejected ?? 0) },
    ]
  }
  if (s.scope === 'kepala_tu') {
    return [
      { label: 'Surat masuk', value: s.incoming_letters.total },
      { label: 'Disposisi perlu diteruskan', value: s.dispositions_to_forward },
      { label: 'Perlu tindakan', value: s.dispositions_actionable_to_me },
      { label: 'Tanda tangan menunggu', value: s.my_pending_signatures },
    ]
  }
  return [
    { label: 'Surat masuk', value: s.incoming_letters.total },
    { label: 'Surat keluar', value: s.outgoing_letters.total },
    { label: 'Disposisi saya terkirim', value: s.my_dispositions_sent.total },
    { label: 'Arsip aktif', value: s.archives.active },
  ]
})

async function fetchReports() {
  loading.value = true
  loadError.value = ''
  try {
    const [summaryRes, monthlyRes] = await Promise.all([
      getSummary(),
      getMonthly(months.value),
    ])
    summary.value = summaryRes.data.data
    monthly.value = monthlyRes.data.data
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

async function download(which) {
  exporting.value = which
  try {
    const params = {}
    if (exportStatus.value) params.status = exportStatus.value
    if (which === 'incoming' && exportIncomingNature.value) {
      params.letter_nature = exportIncomingNature.value
    }
    const response = which === 'incoming' ? await exportIncoming(params) : await exportOutgoing(params)
    if (!response.data || response.data.size === 0) {
      toast.error('Ekspor gagal. Berkas kosong.')
      return
    }
    const blob = new Blob([response.data], {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = which === 'incoming' ? 'laporan-surat-masuk.xlsx' : 'laporan-surat-keluar.xlsx'
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
    toast.success('Berkas Excel diunduh.')
  } catch {
    toast.error('Ekspor gagal. Silakan coba lagi.')
  } finally {
    exporting.value = null
  }
}

onMounted(fetchReports)
</script>

<template>
  <div class="sev-page sev-reports">
    <PageHeader
      title="Laporan"
      hide-title
    />

    <section class="sev-export sev-card" aria-label="Filter dan ekspor laporan">
      <div class="sev-export__text">
        <h2 class="sev-card-title">Filter ekspor</h2>
        <p class="sev-caption">Pilih data yang ingin disertakan dalam berkas Excel.</p>
      </div>
      <div class="sev-export__controls">
        <AppSelect
          v-model="exportStatus"
          class="sev-export__status"
          label="Filter status ekspor"
          hide-label
          placeholder="Semua status"
          :options="[
            { value: 'registered', label: 'Tercatat (masuk)' },
            { value: 'disposed', label: 'Didisposisi' },
            { value: 'in_progress', label: 'Diproses' },
            { value: 'draft', label: 'Draf (keluar)' },
            { value: 'reviewed', label: 'Siap Persetujuan' },
            { value: 'approved', label: 'Disetujui' },
            { value: 'issued', label: 'Terbit' },
            { value: 'signed', label: 'Ditandatangani' },
            { value: 'archived', label: 'Diarsipkan' },
          ]"
        />
        <AppSelect
          v-model="exportIncomingNature"
          class="sev-export__nature"
          label="Filter sifat surat masuk"
          hide-label
          placeholder="Semua sifat surat masuk"
          :options="[
            { value: 'normal', label: 'Biasa' },
            { value: 'very_urgent', label: 'Sangat segera (SS)' },
            { value: 'urgent', label: 'Segera (S)' },
            { value: 'confidential', label: 'Rahasia (R)' },
          ]"
        />
        <div class="sev-report-actions">
          <AppButton variant="secondary" size="sm" :loading="exporting === 'incoming'" aria-label="Unduh Excel surat masuk" title="Unduh Excel surat masuk" @click="download('incoming')">
            <ArrowDownToLine aria-hidden="true" /> <span>Masuk</span>
          </AppButton>
          <AppButton variant="secondary" size="sm" :loading="exporting === 'outgoing'" aria-label="Unduh Excel surat keluar" title="Unduh Excel surat keluar" @click="download('outgoing')">
            <ArrowDownToLine aria-hidden="true" /> <span>Keluar</span>
          </AppButton>
        </div>
      </div>
    </section>

    <div v-if="loading" class="sev-strip" aria-label="Memuat laporan">
      <div v-for="n in 4" :key="n" class="sev-strip__loading">
        <AppSkeleton height="1rem" width="50%" />
        <AppSkeleton height="1.75rem" width="40%" />
      </div>
    </div>

    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat laporan" :description="loadError">
        <template #action><AppButton variant="primary" @click="fetchReports">Coba lagi</AppButton></template>
      </EmptyState>
    </div>

    <template v-else-if="summary">
      <dl class="sev-strip" aria-label="Ringkasan">
        <div v-for="metric in metrics" :key="metric.label" class="sev-strip__item">
          <dt>{{ metric.label }}</dt>
          <dd>{{ metric.value ?? '—' }}</dd>
        </div>
      </dl>

      <div class="sev-charts">
        <section class="sev-card sev-chart" aria-label="Grafik volume bulanan">
          <div class="sev-chart__head">
            <h2 class="sev-card-title">Volume per bulan</h2>
            <AppSelect
              v-model="months"
              label="Rentang bulan"
              hide-label
              :options="[
                { value: 3, label: '3 bulan' },
                { value: 6, label: '6 bulan' },
                { value: 12, label: '12 bulan' },
              ]"
              @change="fetchReports"
            />
          </div>
          <div class="sev-chart__body">
            <Bar v-if="hasMonthlyActivity" :data="barData" :options="barOptions" />
            <p v-else class="sev-chart__empty" role="status">
              Belum ada surat pada periode ini.
            </p>
          </div>
        </section>

        <section class="sev-card sev-chart" :aria-label="doughnutSource?.title">
          <h2 class="sev-card-title">{{ doughnutSource?.title }}</h2>
          <div class="sev-chart__body sev-chart__body--short">
            <div v-if="hasDoughnutActivity" class="sev-chart__plot">
              <Doughnut :data="doughnutData" :options="doughnutOptions" />
            </div>
            <p v-else class="sev-chart__empty" role="status">
              Belum ada data status surat masuk.
            </p>
            <ul class="sev-doughnut-legend" aria-label="Rincian status">
              <li v-for="entry in doughnutEntries" :key="entry.label">
                <span class="sev-doughnut-legend__marker" :style="{ backgroundColor: entry.color }" />
                <span>{{ entry.label }}</span>
                <strong>{{ entry.value }}</strong>
              </li>
            </ul>
          </div>
        </section>
      </div>

      <section v-if="archiveBreakdown && scope !== 'kepala_sekolah'" class="sev-archive-recap">
        <h2 class="sev-card-title">Rekap arsip berdasarkan kategori dan klasifikasi</h2>
        <div class="sev-archive-recap__grid">
          <article v-for="kind in archiveKinds" :key="kind.key" class="sev-card sev-archive-recap__card">
            <h3 class="sev-card-title">{{ kind.label }}</h3>
            <p v-if="!hasArchiveData(kind)" class="sev-archive-recap__empty" role="status">
              Belum ada arsip {{ kind.label.toLowerCase() }}.
            </p>
            <div v-else class="sev-archive-recap__columns">
              <div v-for="group in archiveGroups" :key="group.key">
                <h4>{{ group.label }}</h4>
                <dl v-if="archiveBreakdown[kind.key]?.[group.key]?.length" class="sev-archive-recap__list">
                  <div v-for="row in archiveBreakdown[kind.key][group.key]" :key="row.label">
                    <dt>{{ row.label }}</dt>
                    <dd>{{ row.count }}</dd>
                  </div>
                </dl>
                <p v-else class="sev-archive-recap__empty">Belum ada data {{ group.label.toLowerCase() }}.</p>
              </div>
            </div>
          </article>
        </div>
      </section>
    </template>
  </div>
</template>

<style scoped>
.sev-reports { background: var(--workspace-background); }
.sev-strip {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
  margin: 0;
  background: var(--surface);
  border: 1px solid var(--border);
  border-top: 3px solid var(--ink);
  border-radius: var(--radius-doc);
  box-shadow: var(--shadow-sm);
}
.sev-strip__item { padding: var(--space-sm) var(--space-md); min-width: 0; }
.sev-strip__item + .sev-strip__item { border-left: 1px solid var(--divider); }
.sev-strip__item dt {
  margin: 0;
  font-size: 0.625rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--text-muted);
}
.sev-strip__item dd {
  margin: 0.125rem 0 0;
  font-size: var(--text-xl); font-weight: var(--font-extrabold); font-family: var(--font-mono);
  letter-spacing: -0.02em;
  color: var(--text-primary); overflow-wrap: anywhere;
}
.sev-strip__loading { padding: var(--space-sm) var(--space-md); display: flex; flex-direction: column; gap: var(--space-xs); }
.sev-charts { display: grid; grid-template-columns: 1.4fr 1fr; gap: var(--space-md); align-items: stretch; }
.sev-archive-recap { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-archive-recap > .sev-card-title { margin: 0; }
.sev-archive-recap__grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-md); }
.sev-archive-recap__card { padding: var(--space-md); min-width: 0; }
.sev-archive-recap__card > .sev-card-title { margin: 0 0 var(--space-sm); }
.sev-archive-recap__columns { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: clamp(1.5rem, 4vw, 3rem); }
.sev-archive-recap__columns h4 { margin: 0 0 var(--space-xs); font-size: var(--text-sm); }
.sev-archive-recap__empty { margin: 0; color: var(--text-muted); font-size: var(--text-sm); }
.sev-archive-recap__columns .sev-archive-recap__empty { padding: 0.3rem 0; }
.sev-archive-recap__list { margin: 0; }
.sev-archive-recap__list > div { display: flex; justify-content: space-between; gap: var(--space-sm); padding: 0.3rem 0; border-bottom: 1px solid var(--divider); }
.sev-archive-recap__list dt { overflow-wrap: anywhere; color: var(--text-secondary); }
.sev-archive-recap__list dd { margin: 0; font-family: var(--font-mono); font-weight: var(--font-bold); }
.sev-chart {
  padding: var(--space-md); min-width: 0;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-doc);
}
.sev-chart:first-child { border-top: 2px solid var(--ink); }
.sev-chart > .sev-card-title { margin: 0; }
.sev-chart__head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-sm); margin-bottom: var(--space-sm); }
.sev-chart__head .sev-card-title { margin: 0; }
.sev-chart__body { height: 15rem; position: relative; }
.sev-chart__body--short { height: 13.75rem; display: flex; flex-direction: column; gap: 0.5rem; }
.sev-chart__plot { min-height: 0; flex: 1 1 auto; position: relative; }
.sev-chart__empty { display: grid; min-height: 0; flex: 1 1 auto; place-items: center; margin: 0; padding: var(--space-md); color: var(--text-muted); font-size: var(--text-sm); text-align: center; }
.sev-doughnut-legend { display: flex; flex-wrap: wrap; justify-content: center; gap: 0.375rem 0.875rem; list-style: none; margin: 0; padding: 0; }
.sev-doughnut-legend li { display: inline-flex; align-items: center; gap: 0.375rem; color: var(--text-secondary); font-size: var(--text-xs); }
.sev-doughnut-legend__marker { width: 0.625rem; height: 0.625rem; flex: 0 0 0.625rem; border-radius: 2px; }
.sev-doughnut-legend strong { color: var(--text-primary); font-family: var(--font-mono); }
.sev-export {
  display: grid; grid-template-columns: minmax(12rem, 0.7fr) minmax(0, 1.6fr); align-items: center; gap: var(--space-md);
  padding: var(--space-md); min-width: 0;
  background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-doc);
}
.sev-export__text { min-width: 0; }
.sev-export__text .sev-card-title { margin: 0; }
.sev-export__text .sev-caption { margin-top: 0.25rem; }
.sev-export__controls { display: grid; grid-template-columns: minmax(11rem, 0.9fr) minmax(14rem, 1.2fr) auto; gap: var(--space-sm); align-items: center; min-width: 0; }
.sev-export__controls :deep(.sev-field) { width: 100%; min-width: 0; }
.sev-export__controls :deep(.sev-select__wrap),
.sev-export__controls :deep(.sev-field__control) { width: 100%; min-width: 0; }
.sev-report-actions { display: flex; align-items: center; gap: 0.375rem; }
.sev-report-actions :deep(.sev-btn) { min-height: 2.25rem; padding-inline: 0.625rem; }
.sev-report-actions :deep(.sev-btn svg) { width: 0.9rem; height: 0.9rem; }
@media (max-width: 1024px) {
  .sev-charts { grid-template-columns: 1fr; }
  .sev-archive-recap__grid { grid-template-columns: 1fr; }
  .sev-strip { grid-template-columns: repeat(auto-fit, minmax(8.5rem, 1fr)); }
  .sev-strip__item + .sev-strip__item { border-left: 0; }
  .sev-export { grid-template-columns: minmax(0, 1fr); }
  .sev-export__controls { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .sev-report-actions { grid-column: 1 / -1; }
}
@media (max-width: 640px) {
  .sev-export { grid-template-columns: minmax(0, 1fr); gap: var(--space-sm); }
  .sev-export__controls { grid-template-columns: minmax(0, 1fr); }
  .sev-report-actions { flex-wrap: wrap; }
  .sev-report-actions :deep(.sev-btn) { min-height: 2.125rem; padding-inline: 0.5rem; font-size: var(--text-xs); }
}
@media (max-width: 480px) {
  .sev-chart__body { height: 12.5rem; }
  .sev-chart__body--short { height: 14rem; }
  .sev-export__controls { grid-template-columns: minmax(0, 1fr); }
  .sev-report-actions { grid-column: auto; }
  .sev-report-actions :deep(.sev-btn) { flex: 1 1 auto; }
}
</style>
