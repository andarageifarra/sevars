<script setup>
import {
  Archive,
  ArrowDownToLine,
  FileCheck2,
  Inbox,
  Send,
  Users,
} from 'lucide-vue-next'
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
import StatCard from '@/components/StatCard.vue'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { Bar, Doughnut } from 'vue-chartjs'

ChartJS.register(CategoryScale, LinearScale, BarElement, ArcElement, Title, Tooltip, Legend)

const auth = useAuthStore()
const toast = useToastStore()

const summary = ref(null)
const monthly = ref({ labels: [], series: [] })
const loading = ref(true)
const loadError = ref('')
const months = ref(6)
const exporting = ref(null)
const exportStatus = ref('')

const scope = computed(() => summary.value?.scope ?? null)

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
      backgroundColor: PALETTE,
    }],
  }
})

const doughnutOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: { legend: { position: 'bottom' } },
}

const statCards = computed(() => {
  if (!summary.value) return []
  const s = summary.value
  if (s.scope === 'admin') {
    return [
      { icon: Users, label: 'Total pengguna', value: s.users.total, tone: 'primary' },
      { icon: Users, label: 'Menunggu persetujuan akun', value: s.users.pending, tone: 'warning' },
      { icon: Inbox, label: 'Surat masuk', value: s.incoming_letters.total, tone: 'info' },
      { icon: Send, label: 'Surat keluar', value: s.outgoing_letters.total, tone: 'primary' },
      { icon: FileCheck2, label: 'Disposisi tertunda', value: s.dispositions.pending, tone: 'warning' },
      { icon: Archive, label: 'Arsip aktif', value: s.archives.active, tone: 'success' },
    ]
  }
  if (s.scope === 'kepala_sekolah') {
    return [
      { icon: FileCheck2, label: 'Perlu persetujuan', value: s.approval_queue, tone: 'warning' },
      { icon: Send, label: 'Telah disetujui', value: s.outgoing_letters.approved, tone: 'success' },
      { icon: Inbox, label: 'Disposisi menunggu saya', value: s.dispositions_to_me.pending, tone: 'info' },
      { icon: FileCheck2, label: 'Keputusan saya', value: (s.my_approvals.approved ?? 0) + (s.my_approvals.rejected ?? 0), tone: 'primary' },
    ]
  }
  return [
    { icon: Inbox, label: 'Surat masuk', value: s.incoming_letters.total, tone: 'info' },
    { icon: Send, label: 'Surat keluar', value: s.outgoing_letters.total, tone: 'primary' },
    { icon: FileCheck2, label: 'Disposisi saya terkirim', value: s.my_dispositions_sent.total, tone: 'primary' },
    { icon: Archive, label: 'Arsip aktif', value: s.archives.active, tone: 'success' },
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
  <div>
    <PageHeader
      title="Laporan"
      description="Rekapitulasi berbasis data aktual sesuai peran Anda."
      :breadcrumb="[{ label: 'SEVARS', to: '/app/dashboard' }, { label: 'Laporan' }]"
    />

    <div v-if="loading" class="sev-stats" aria-label="Memuat laporan">
      <div v-for="n in 4" :key="n" class="sev-card sev-loading">
        <AppSkeleton height="1.25rem" width="50%" />
        <AppSkeleton height="2rem" width="40%" />
      </div>
    </div>

    <div v-else-if="loadError" class="sev-card">
      <EmptyState title="Gagal memuat laporan" :description="loadError">
        <template #action><AppButton variant="primary" @click="fetchReports">Coba lagi</AppButton></template>
      </EmptyState>
    </div>

    <template v-else-if="summary">
      <div class="sev-stats" aria-label="Ringkasan">
        <StatCard
          v-for="card in statCards"
          :key="card.label"
          :label="card.label"
          :value="card.value"
          :tone="card.tone"
        >
          <template #icon><component :is="card.icon" /></template>
        </StatCard>
      </div>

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
            <Bar :data="barData" :options="barOptions" />
          </div>
        </section>

        <section class="sev-card sev-chart" :aria-label="doughnutSource?.title">
          <h2 class="sev-card-title">{{ doughnutSource?.title }}</h2>
          <div class="sev-chart__body sev-chart__body--short">
            <Doughnut :data="doughnutData" :options="doughnutOptions" />
          </div>
        </section>
      </div>

      <section class="sev-card sev-export" aria-label="Ekspor Excel">
        <div>
          <h2 class="sev-card-title">Ekspor Excel</h2>
          <p class="sev-caption">Unduh rekapitulasi sesuai data yang dapat Anda akses, dengan filter status opsional.</p>
        </div>
        <div class="sev-export__controls">
          <AppSelect
            v-model="exportStatus"
            label="Filter status ekspor"
            hide-label
            :options="[
              { value: '', label: 'Semua status' },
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
          <AppButton variant="secondary" :loading="exporting === 'incoming'" @click="download('incoming')">
            <ArrowDownToLine aria-hidden="true" /> Excel Surat Masuk
          </AppButton>
          <AppButton variant="secondary" :loading="exporting === 'outgoing'" @click="download('outgoing')">
            <ArrowDownToLine aria-hidden="true" /> Excel Surat Keluar
          </AppButton>
        </div>
      </section>
    </template>
  </div>
</template>

<style scoped>
.sev-stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
  gap: var(--space-md);
  margin-bottom: var(--space-lg);
}
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-charts { display: grid; grid-template-columns: 1.4fr 1fr; gap: var(--space-lg); margin-bottom: var(--space-lg); }
.sev-chart { padding: var(--space-lg); min-width: 0; }
.sev-chart__head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-md); margin-bottom: var(--space-md); }
.sev-chart__head .sev-card-title { margin: 0; }
.sev-chart__body { height: 18rem; position: relative; }
.sev-chart__body--short { height: 16rem; }
.sev-export { padding: var(--space-lg); display: flex; justify-content: space-between; gap: var(--space-lg); flex-wrap: wrap; align-items: center; }
.sev-export__controls { display: flex; gap: var(--space-sm); flex-wrap: wrap; align-items: center; }
@media (max-width: 1024px) {
  .sev-charts { grid-template-columns: 1fr; }
}
@media (max-width: 480px) {
  .sev-chart__body { height: 14rem; }
  .sev-export__controls > * { flex: 1 1 100%; }
}
</style>
