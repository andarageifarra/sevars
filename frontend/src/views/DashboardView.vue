<script setup>
import { Archive, ArrowRight, Clock3, FileArchive, FileText, Inbox } from 'lucide-vue-next'
import { CategoryScale, Chart as ChartJS, Filler, LinearScale, LineElement, PointElement, Tooltip } from 'chart.js'
import { computed, onMounted, ref } from 'vue'
import { getMonthDetails, getMonthly, getSummary } from '@/api/reports'
import { toApiError } from '@/api/client'
import AppButton from '@/components/AppButton.vue'
import AppPagination from '@/components/AppPagination.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import EmptyState from '@/components/EmptyState.vue'
import StatCard from '@/components/StatCard.vue'
import { Line } from 'vue-chartjs'
import { useAuthStore } from '@/stores/auth'

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Filler, Tooltip)

const auth = useAuthStore()

const loading = ref(true)
const loadError = ref('')
const summary = ref(null)
const monthly = ref({ labels: [], series: [] })
const monthlyDetails = ref([])
const monthlyDetailsMeta = ref({ current_page: 1, last_page: 1, total: 0 })
const selectedMonth = ref('')
const selectedType = ref('')
const selectedClassFilter = ref('')
const monthlyDetailsLoading = ref(false)
const monthlyDetailsError = ref('')

const isAdmin = computed(() => auth.hasRole('admin'))
const isKepala = computed(() => auth.hasRole('kepala_sekolah'))

/** Unified "needs me" count for the section heading. */
const actionCount = computed(() => {
  if (summary.value?.scope === 'admin') return summary.value.users?.pending ?? 0
  if (summary.value?.scope === 'kepala_tu') {
    return (summary.value.dispositions_to_forward ?? 0)
      + (summary.value.dispositions_actionable_to_me ?? 0)
      + (summary.value.my_pending_signatures ?? 0)
  }
  if (summary.value?.scope === 'kepala_sekolah') {
    return (summary.value.dispositions_actionable_to_me ?? 0)
      + (summary.value.approval_queue ?? 0)
      + (summary.value.my_pending_signatures ?? 0)
  }
  if (summary.value?.scope === 'staf_tu') {
    return (summary.value.outgoing_letters?.draft ?? 0)
      + (summary.value.outgoing_letters?.rejected ?? 0)
      + (summary.value.dispositions_actionable_to_me ?? 0)
      + (summary.value.my_pending_signatures ?? 0)
  }
  return 0
})

const greeting = computed(() => {
  const hour = new Date().getHours()
  return hour < 11 ? 'Selamat pagi' : hour < 15 ? 'Selamat siang' : hour < 19 ? 'Selamat sore' : 'Selamat malam'
})
const incomingTotal = computed(() => summary.value?.incoming_letters?.total ?? 0)
const outgoingTotal = computed(() => summary.value?.outgoing_letters?.total ?? 0)
const processingTotal = computed(() => summary.value?.outgoing_letters?.in_review ?? 0)
const primaryAction = computed(() => isAdmin.value
  ? { label: 'Tinjau pengguna', to: '/app/pengguna' }
  : isKepala.value || auth.hasRole('kepala_tu', 'staf_tu')
    ? { label: 'Buka daftar tindakan', to: '/app/perlu-tindakan' }
    : { label: 'Lihat surat masuk', to: '/app/surat-masuk' })
const roleHint = computed(() => isAdmin.value
  ? 'Pantau akun, aktivitas, dan kelengkapan arsip sekolah.'
  : isKepala.value
    ? 'Tinjau surat yang menunggu arahan dan persetujuan Anda.'
    : auth.hasRole('kepala_tu')
      ? 'Teruskan disposisi kepada unit terkait dan tindak lanjuti tugas yang masuk.'
    : 'Catat surat, lanjutkan disposisi, dan rapikan dokumen sekolah.')

const monthlyChartData = computed(() => ({
  labels: monthly.value.labels,
  datasets: monthly.value.series.map((series, index) => {
    const colors = ['#3977e8', '#32a7c8', '#54b889']
    return {
      label: series.label,
      data: series.data,
      borderColor: colors[index % colors.length],
      backgroundColor: index === 0 ? 'rgba(57, 119, 232, 0.10)' : 'transparent',
      fill: index === 0,
      tension: 0.38,
      borderWidth: 2,
      pointRadius: 2,
      pointHoverRadius: 4,
    }
  }),
}))

const monthlyChartOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { display: true, position: 'bottom', labels: { usePointStyle: true, boxWidth: 7, padding: 16 } },
    tooltip: { intersect: false, mode: 'index' },
  },
  interaction: { intersect: false, mode: 'index' },
  onClick: (_event, elements) => {
    const point = elements[0]
    if (!point) return
    const series = monthly.value.series[point.datasetIndex]
    const month = monthly.value.month_keys?.[point.index]
    if (!month || !['surat-masuk', 'surat-keluar'].includes(series?.key)) return
    void loadMonthDetails(month, series.key === 'surat-masuk' ? 'incoming' : 'outgoing', 1)
  },
  onHover: (event, elements) => {
    if (event.native?.target) {
      event.native.target.style.cursor = elements.length ? 'pointer' : 'default'
    }
  },
  scales: {
    x: { grid: { display: false }, border: { display: false }, ticks: { color: '#8792a2', maxRotation: 0 } },
    y: { beginAtZero: true, ticks: { precision: 0, color: '#8792a2' }, grid: { color: '#edf0f3' }, border: { display: false } },
  },
}

const selectedMonthLabel = computed(() => {
  const index = monthly.value.month_keys?.indexOf(selectedMonth.value) ?? -1
  return index >= 0 ? monthly.value.labels[index] : selectedMonth.value
})
const classificationCounts = computed(() => {
  const counts = new Map()
  for (const item of monthlyDetails.value) {
    counts.set(item.classification, (counts.get(item.classification) ?? 0) + 1)
  }
  return [...counts.entries()].map(([label, count]) => ({ label, count }))
})
const filteredMonthlyDetails = computed(() => selectedClassFilter.value
  ? monthlyDetails.value.filter((item) => item.classification === selectedClassFilter.value)
  : monthlyDetails.value)

async function loadMonthDetails(month, type, page = 1) {
  if (month !== selectedMonth.value || type !== selectedType.value) selectedClassFilter.value = ''
  selectedMonth.value = month
  selectedType.value = type
  monthlyDetailsLoading.value = true
  monthlyDetailsError.value = ''
  try {
    const { data } = await getMonthDetails(month, type, page)
    monthlyDetails.value = data.data?.data ?? []
    monthlyDetailsMeta.value = data.data ?? { current_page: 1, last_page: 1, total: 0 }
  } catch (error) {
    monthlyDetails.value = []
    monthlyDetailsError.value = toApiError(error).message
  } finally {
    monthlyDetailsLoading.value = false
  }
}

function formatRecordedDate(value) {
  if (!value) return '—'
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  })
}

const archiveSummary = computed(() => summary.value?.archives ?? { active: 0, inactive: 0, expired: 0 })
const archiveTotal = computed(() => archiveSummary.value.active + archiveSummary.value.inactive + archiveSummary.value.expired)
const archiveBreakdown = computed(() => summary.value?.archive_breakdown ?? {})

async function loadDashboard() {
  loading.value = true
  loadError.value = ''
  try {
    await auth.fetchUser()
    const summaryResponse = await getSummary()
    summary.value = summaryResponse.data.data ?? null
    const monthlyResponse = await getMonthly(6).catch(() => null)
    monthly.value = monthlyResponse?.data?.data ?? { labels: [], series: [] }
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

onMounted(loadDashboard)
</script>

<template>
  <div class="sev-page sev-dash">
    <header class="sev-masthead">
      <div class="sev-masthead__main">
        <p class="sev-eyebrow sev-eyebrow--plain">Ruang kerja SEVARS <span aria-hidden="true">·</span> {{ new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) }}</p>
        <h1 class="sev-masthead__title">{{ greeting }}, {{ auth.user?.name?.split(' ')[0] ?? 'rekan' }}.</h1>
        <p class="sev-masthead__lead">{{ roleHint }}</p>
      </div>
      <router-link class="sev-masthead__focus" :to="primaryAction.to">
        <span class="sev-masthead__focus-label">Fokus hari ini</span>
        <span class="sev-masthead__focus-main"><strong>{{ primaryAction.label }}</strong><span class="sev-masthead__focus-count">{{ actionCount }}</span></span>
        <span class="sev-masthead__focus-link">Buka daftar <ArrowRight aria-hidden="true" /></span>
      </router-link>
    </header>

    <!-- Loading -->
    <div v-if="loading" class="sev-work__loading" aria-label="Memuat dasbor">
      <AppSkeleton height="1rem" width="30%" />
      <AppSkeleton height="3.5rem" />
      <AppSkeleton height="3.5rem" width="90%" />
    </div>

    <!-- Error -->
    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat dasbor" :description="loadError">
        <template #action><AppButton variant="primary" @click="loadDashboard">Coba lagi</AppButton></template>
      </EmptyState>
    </div>

    <template v-else>
      <section class="sev-dashboard-stats" aria-label="Ringkasan dokumen">
        <StatCard label="Surat Masuk" :value="incomingTotal" hint="Total semua tahap" tone="primary">
          <template #icon><Inbox aria-hidden="true" /></template>
        </StatCard>
        <StatCard label="Surat Keluar" :value="outgoingTotal" hint="Total semua tahap" tone="info">
          <template #icon><FileText aria-hidden="true" /></template>
        </StatCard>
        <StatCard label="Perlu Tindakan" :value="actionCount" hint="Tugas sesuai peran Anda" tone="warning">
          <template #icon><Clock3 aria-hidden="true" /></template>
        </StatCard>
        <StatCard label="Sedang Diproses" :value="processingTotal" hint="Dalam alur kerja" tone="success">
          <template #icon><FileArchive aria-hidden="true" /></template>
        </StatCard>
      </section>
      <div class="sev-dash__grid">


      <aside class="sev-dash__rail" aria-label="Ringkasan analitik">
        <section class="sev-card sev-dash-panel sev-dash-chart">
          <div class="sev-dash-panel__head">
            <div>
              <span class="sev-dash-panel__eyebrow">TREN DOKUMEN</span>
              <h2 class="sev-card-title">Aktivitas 6 bulan</h2>
            </div>
            <router-link to="/app/laporan" class="sev-dash-panel__link">Laporan <ArrowRight aria-hidden="true" /></router-link>
          </div>
          <div v-if="monthly.series.length" class="sev-dash-chart__body">
            <Line :data="monthlyChartData" :options="monthlyChartOptions" />
          </div>
          <p v-else class="sev-dash-chart__empty">Belum ada data tren untuk ditampilkan.</p>
          <p v-if="!isKepala && monthly.series.some((series) => ['surat-masuk', 'surat-keluar'].includes(series.key))" class="sev-caption">
            Klik titik grafik surat masuk atau surat keluar untuk melihat rincian bulan tersebut.
          </p>
        </section>

        <section v-if="selectedMonth" class="sev-card sev-dash-panel sev-dash-details" aria-live="polite">
          <div class="sev-dash-panel__head">
            <div>
              <span class="sev-dash-panel__eyebrow">RINCIAN TERBUKA</span>
              <h2 class="sev-card-title">{{ selectedType === 'incoming' ? 'Surat masuk' : 'Surat keluar' }} · {{ selectedMonthLabel }}</h2>
            </div>
            <AppButton variant="ghost" size="sm" @click="selectedMonth = ''; monthlyDetails = []">Tutup rincian</AppButton>
          </div>
          <div v-if="classificationCounts.length" class="sev-dash-detail-filters" aria-label="Filter klasifikasi pada halaman ini">
            <span>Klasifikasi pada halaman ini:</span>
            <button
              type="button"
              :class="{ 'is-active': selectedClassFilter === '' }"
              @click="selectedClassFilter = ''"
            >
              Semua
            </button>
            <button
              v-for="classification in classificationCounts"
              :key="classification.label"
              type="button"
              :class="{ 'is-active': selectedClassFilter === classification.label }"
              @click="selectedClassFilter = selectedClassFilter === classification.label ? '' : classification.label"
            >
              {{ classification.label }} ({{ classification.count }})
            </button>
          </div>
          <p v-if="monthlyDetailsError" class="sev-field__error" role="alert">{{ monthlyDetailsError }}</p>
          <div v-else-if="monthlyDetailsLoading" class="sev-work__loading" aria-label="Memuat rincian">
            <AppSkeleton height="1.5rem" />
            <AppSkeleton height="1.5rem" width="80%" />
          </div>
          <p v-else-if="!monthlyDetails.length" class="sev-dash-chart__empty">Tidak ada surat yang dapat ditampilkan pada bulan ini.</p>
          <ul v-else class="sev-dash-detail-list">
            <li v-for="item in filteredMonthlyDetails" :key="`${item.type}-${item.id}`">
              <router-link
                :to="`/app/${item.type === 'incoming' ? 'surat-masuk' : 'surat-keluar'}/${item.id}`"
                class="sev-dash-detail-list__item"
              >
                <span class="sev-dash-detail-list__main">
                  <strong>{{ item.subject }}</strong>
                  <small>{{ item.registration_number }} · {{ item.classification }} · {{ item.category }}</small>
                </span>
                <span class="sev-dash-detail-list__date">
                  {{ formatRecordedDate(item.recorded_at) }}
                  <small v-if="item.document_date">Tanggal surat: {{ formatRecordedDate(item.document_date) }}</small>
                </span>
              </router-link>
            </li>
          </ul>
          <AppPagination
            v-if="monthlyDetailsMeta.last_page > 1"
            :current-page="monthlyDetailsMeta.current_page"
            :last-page="monthlyDetailsMeta.last_page"
            :per-page="20"
            :total="monthlyDetailsMeta.total"
            @page="loadMonthDetails(selectedMonth, selectedType, $event)"
          />
        </section>

        <section class="sev-card sev-dash-panel sev-dash-archive">
          <div class="sev-dash-panel__head">
            <div>
              <span class="sev-dash-panel__eyebrow">PENYIMPANAN</span>
              <h2 class="sev-card-title">Arsip sekolah</h2>
            </div>
            <span class="sev-dash-archive__icon"><Archive aria-hidden="true" /></span>
          </div>
          <div class="sev-dash-archive__total"><strong>{{ archiveTotal }}</strong><span>dokumen terarsip</span></div>
          <div class="sev-dash-archive__rows">
            <div class="sev-dash-archive__row">
              <span><i class="is-active" />Aktif</span><strong>{{ archiveSummary.active }}</strong>
              <span class="sev-dash-archive__track"><i class="is-active" :style="{ width: `${archiveTotal ? archiveSummary.active / archiveTotal * 100 : 0}%` }" /></span>
            </div>
            <div class="sev-dash-archive__row">
              <span><i class="is-inactive" />Inaktif</span><strong>{{ archiveSummary.inactive }}</strong>
              <span class="sev-dash-archive__track"><i class="is-inactive" :style="{ width: `${archiveTotal ? archiveSummary.inactive / archiveTotal * 100 : 0}%` }" /></span>
            </div>
            <div class="sev-dash-archive__row">
              <span><i class="is-expired" />Kedaluwarsa</span><strong>{{ archiveSummary.expired }}</strong>
              <span class="sev-dash-archive__track"><i class="is-expired" :style="{ width: `${archiveTotal ? archiveSummary.expired / archiveTotal * 100 : 0}%` }" /></span>
            </div>
          </div>
          <details v-if="archiveBreakdown.incoming || archiveBreakdown.outgoing" class="sev-dash-archive__breakdown">
            <summary>Rincian menurut kategori dan klasifikasi</summary>
            <div v-for="(kind, key) in { incoming: 'Surat masuk', outgoing: 'Surat keluar' }" :key="key" class="sev-dash-archive__group">
              <strong>{{ kind }}</strong>
              <template v-for="item in archiveBreakdown[key]?.by_category ?? []" :key="`category-${key}-${item.category_id ?? 'none'}-${item.label}`">
                <router-link
                  v-if="item.category_id"
                  :to="{ path: '/app/arsip', query: { category_id: item.category_id } }"
                  class="sev-dash-archive__breakdown-link"
                  :style="{ paddingInlineStart: `${0.65 + item.depth * 0.8}rem` }"
                >
                  <span>{{ item.label }}</span><span>{{ item.count }}</span>
                </router-link>
                <div v-else class="sev-dash-archive__breakdown-link">
                  <span>{{ item.label }}</span><span>{{ item.count }}</span>
                </div>
              </template>
              <template v-for="item in archiveBreakdown[key]?.by_classification ?? []" :key="`classification-${key}-${item.classification_code_id ?? 'none'}`">
                <router-link
                  v-if="item.classification_code_id"
                  :to="{ path: '/app/arsip', query: { classification_code_id: item.classification_code_id } }"
                  class="sev-dash-archive__breakdown-link"
                  :style="{ paddingInlineStart: `${0.65 + item.depth * 0.8}rem` }"
                >
                  <span>{{ item.label }}</span><span>{{ item.count }}</span>
                </router-link>
                <div v-else class="sev-dash-archive__breakdown-link">
                  <span>{{ item.label }}</span><span>{{ item.count }}</span>
                </div>
              </template>
            </div>
          </details>
          <router-link to="/app/arsip" class="sev-dash-panel__link">Buka arsip <ArrowRight aria-hidden="true" /></router-link>
        </section>
      </aside>
      </div><!-- /.sev-dash__grid -->

    </template>


  </div>
</template>

<style scoped>
.sev-dash { gap: var(--space-lg); }
.sev-dash-archive__breakdown { margin: 0.75rem 0; border-top: 1px solid var(--divider); padding-top: 0.65rem; }
.sev-dash-archive__breakdown summary { cursor: pointer; color: var(--text-secondary); font-size: var(--text-xs); font-weight: var(--font-bold); }
.sev-dash-archive__group { display: flex; flex-direction: column; gap: 0.2rem; margin-top: 0.65rem; }
.sev-dash-archive__group > strong { color: var(--text-muted); font-size: var(--text-xs); }
.sev-dash-archive__breakdown-link { display: flex; justify-content: space-between; gap: 0.5rem; padding: 0.25rem 0.35rem; border-radius: var(--radius-sm); color: var(--text-secondary); font-size: var(--text-xs); text-decoration: none; }
.sev-dash-archive__breakdown-link:hover { background: var(--surface-muted); color: var(--text-primary); }
.sev-masthead { padding: 0.25rem 0 1rem; border-bottom: 0; }
.sev-masthead::after { display: none; }
.sev-masthead__title { margin-top: 0.2rem; font-size: clamp(1.55rem, 3vw, 2rem); }
.sev-masthead__lead { margin: 0.35rem 0 0; color: var(--text-secondary); font-size: var(--text-base); }
.sev-dashboard-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0.75rem; }
.sev-dashboard-stats .sev-stat { min-height: 7.25rem; padding: 0.875rem; }
.sev-dashboard-stats .sev-stat__icon { width: 2.35rem; height: 2.35rem; }
.sev-dashboard-stats .sev-stat__value { font-size: 1.5rem; }

/* Masthead — editorial control-center header, not a stat band. */
.sev-masthead {
  display: flex; align-items: center; justify-content: space-between;
  gap: var(--space-md); flex-wrap: wrap;
  padding-bottom: 0.625rem;
  border-bottom: 1px solid var(--border);
  position: relative;
}
.sev-masthead::after {
  content: '';
  position: absolute; left: 0; bottom: -2px;
  width: 3rem; border-bottom: 2px solid var(--primary);
}
.sev-masthead__main { flex: 1 1 24rem; min-width: 0; }
.sev-masthead__title {
  margin: 0;
  font-size: 1.55rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-tight); line-height: 1.1;
}
.sev-masthead__seal {
  flex-shrink: 0;
  min-width: 6.75rem;
  background: var(--ink);
  border-top: 2px solid var(--accent-tick);
  border-radius: var(--radius-doc);
  color: #fff;
  padding: 0.5rem 0.75rem;
  display: flex; flex-direction: column; gap: 0.125rem;
  box-shadow: var(--shadow-doc);
}
.sev-masthead__count { font-size: 1.5rem; font-weight: var(--font-extrabold); font-family: var(--font-mono); color: var(--accent-tick); line-height: 1; }
.sev-masthead__label {
  font-size: 0.625rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: #fff;
}

.sev-dash__grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.75rem;
  align-items: start;
}
.sev-dash__main { display: flex; flex-direction: column; gap: 1.25rem; min-width: 0; }
.sev-dash__rail { display: flex; flex-direction: column; gap: var(--space-sm); min-width: 0; position: sticky; top: calc(var(--topbar-height) + var(--space-sm)); }
.sev-dash__section { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-index-rule {
  display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-md);
  border-bottom: 1px solid var(--border);
  padding-bottom: 0.25rem;
}
.sev-work__loading { display: flex; flex-direction: column; gap: var(--space-md); padding: var(--space-lg) 0; }

.sev-work__meta {
  margin: 0;
  font-size: var(--text-sm);
  color: var(--text-muted);
}

/* Workspace list: ledger rows with brass tick, not cards. */
.sev-work__list {
  list-style: none; margin: 0; padding: 0;
  background: var(--surface);
  border: 1px solid var(--border);
  border-top: 1px solid var(--border);
  border-radius: var(--radius-doc);
  box-shadow: none;
}
.sev-work__list > li + li { border-top: 1px solid var(--divider); }
.sev-work__item {
  display: flex; align-items: center; gap: var(--space-sm);
  padding: 0.5rem 0.75rem;
  min-height: 2.85rem;
  transition: background var(--transition-fast);
}
.sev-work__item:hover { background: var(--surface-muted); text-decoration: none; }
.sev-work__item > .sev-badge { flex-shrink: 0; }
.sev-work__item:first-child { border-radius: 0; }
.sev-work__item:last-child { border-radius: 0 0 var(--radius-doc) var(--radius-doc); }
.sev-work__main { display: flex; flex-direction: column; gap: 0.125rem; min-width: 0; flex: 1; }
.sev-work__main strong {
  font-size: var(--text-sm); font-weight: var(--font-bold); letter-spacing: -0.01em;
  color: var(--text-primary); overflow-wrap: anywhere;
}
.sev-work__main small {
  font-size: var(--text-xs); color: var(--text-muted);
  display: inline-flex; align-items: center; gap: 0.25rem;
}
.sev-work__inline-icon { width: 0.75rem; height: 0.75rem; }
.sev-work__arrow { width: 1rem; height: 1rem; color: var(--text-muted); flex-shrink: 0; }
.sev-work__row-actions { display: inline-flex; gap: var(--space-xs); }

/* Running documents with real trails. */
.sev-work__list--trail { padding: var(--space-xs) 0; }
.sev-work__trail-item { padding: var(--space-sm) var(--space-md); }
.sev-more-link {
  font-size: var(--text-sm); font-weight: var(--font-semibold);
  align-self: flex-start;
}
.sev-work__trail-head {
  display: flex; align-items: center; gap: var(--space-sm);
  margin-bottom: var(--space-sm);
}
.sev-work__trail-head:hover { text-decoration: none; }
.sev-work__trail-head .sev-work__main strong { font-size: var(--text-base); }

@media (max-width: 1024px) {
  .sev-dashboard-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .sev-dash__grid { grid-template-columns: 1fr; }
  .sev-dash__rail { position: static; }
  .sev-masthead__title { font-size: 1.5rem; }
}
@media (max-width: 640px) {
  .sev-dashboard-stats { grid-template-columns: 1fr 1fr; gap: 0.5rem; }
  .sev-dashboard-stats .sev-stat { min-height: 6.5rem; padding: 0.7rem; gap: 0.5rem; }
  .sev-dashboard-stats .sev-stat__icon { width: 2rem; height: 2rem; }
  .sev-work__item { padding: var(--space-sm); }
  .sev-work__item .sev-doc-number { font-size: var(--text-xs); }
  .sev-work__trail-item { padding: var(--space-sm) var(--space-md); }
}
.sev-masthead { display: grid; grid-template-columns: minmax(0, 1fr) minmax(15rem, 0.7fr); align-items: center; gap: 1.5rem; border: 0; padding: 0 0 0.25rem; }
.sev-masthead::after { display: none; }
.sev-masthead__main { align-self: center; }
.sev-masthead__title { margin-top: 0.3rem; font-size: clamp(1.7rem, 2.7vw, 2.2rem); line-height: 1.1; letter-spacing: -0.05em; }
.sev-masthead__lead { margin-top: 0.5rem; max-width: 39rem; font-size: var(--text-sm); }
.sev-masthead__focus { display: flex; flex-direction: column; gap: 0.5rem; padding: 0.875rem 1rem; border: 1px solid var(--border); border-radius: var(--radius-lg); background: #fff; color: var(--text-primary); box-shadow: var(--shadow-sm); }
.sev-masthead__focus:hover { color: var(--text-primary); text-decoration: none; background: #fbfcfe; border-color: var(--primary-border); }
.sev-masthead__focus-label { color: var(--text-muted); font-size: var(--text-xs); font-weight: var(--font-semibold); letter-spacing: 0.02em; }
.sev-masthead__focus-main { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
.sev-masthead__focus-main strong { font-size: 1.05rem; }
.sev-masthead__focus-count { display: grid; place-items: center; min-width: 2.125rem; height: 2.125rem; padding: 0 0.5rem; border-radius: 0.75rem; background: var(--primary-soft); color: var(--primary); font-size: 1.125rem; font-weight: var(--font-bold); }
.sev-masthead__focus-link { display: inline-flex; align-items: center; gap: 0.375rem; color: var(--primary); font-size: var(--text-xs); }
.sev-masthead__focus-link svg { width: 0.9rem; height: 0.9rem; }
.sev-dashboard-stats { gap: 0.875rem; }
.sev-dashboard-stats .sev-stat { min-height: 6.75rem; padding: 0.875rem 1rem; border: 1px solid var(--border); border-radius: var(--radius-lg); background: #fff; box-shadow: 0 2px 8px rgb(24 39 58 / 0.035); }
.sev-dashboard-stats .sev-stat__icon { border-radius: 0.75rem; }
.sev-dash__grid { grid-template-columns: minmax(0, 1fr); gap: 1rem; }
.sev-dash__main { gap: 1rem; }
.sev-dash__rail { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; position: static; top: auto; }
.sev-dash__section { gap: 0.875rem; }
.sev-dash-panel { min-width: 0; padding: 1rem; border: 1px solid var(--border); border-radius: var(--radius-lg); background: #fff; box-shadow: 0 2px 8px rgb(24 39 58 / 0.035); }
.sev-dash-panel__head { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.75rem; }
.sev-dash-panel__head .sev-card-title { margin: 0.2rem 0 0; font-size: 0.95rem; }
.sev-dash-panel__eyebrow { color: var(--text-muted); font-size: 0.625rem; font-weight: var(--font-bold); letter-spacing: 0.08em; }
.sev-dash-panel__link { display: inline-flex; align-items: center; gap: 0.25rem; flex: 0 0 auto; color: var(--primary); font-size: var(--text-xs); font-weight: var(--font-semibold); }
.sev-dash-panel__link svg { width: 0.85rem; height: 0.85rem; }
.sev-dash-chart__body { position: relative; height: 13rem; }
.sev-dash-chart__empty { display: grid; height: 13rem; margin: 0; place-items: center; color: var(--text-muted); font-size: var(--text-sm); }
.sev-dash-detail-list { list-style: none; margin: 0; padding: 0; }
.sev-dash-detail-list > li + li { border-top: 1px solid var(--divider); }
.sev-dash-detail-list__item { display: flex; justify-content: space-between; gap: var(--space-md); padding: var(--space-sm) 0; color: inherit; text-decoration: none; }
.sev-dash-detail-list__item:hover { background: var(--surface-muted); }
.sev-dash-detail-list__main { display: flex; flex-direction: column; gap: 0.2rem; min-width: 0; }
.sev-dash-detail-list__main strong { overflow-wrap: anywhere; }
.sev-dash-detail-list__main small, .sev-dash-detail-list__date small { color: var(--text-muted); font-size: var(--text-xs); }
.sev-dash-detail-list__date { display: flex; flex-direction: column; flex-shrink: 0; text-align: right; font-size: var(--text-sm); }
.sev-dash-detail-filters { display: flex; align-items: center; gap: 0.375rem; flex-wrap: wrap; margin-bottom: var(--space-sm); color: var(--text-muted); font-size: var(--text-xs); }
.sev-dash-detail-filters button { padding: 0.25rem 0.45rem; border: 1px solid var(--border); border-radius: var(--radius-sm); background: #fff; color: var(--text-secondary); font: inherit; cursor: pointer; }
.sev-dash-detail-filters button.is-active { border-color: var(--primary); background: var(--primary-soft); color: var(--primary); }
.sev-dash-archive__icon { display: grid; width: 2rem; height: 2rem; place-items: center; border-radius: 0.625rem; background: var(--primary-soft); color: var(--primary); }
.sev-dash-archive__icon svg { width: 1rem; height: 1rem; }
.sev-dash-archive__total { display: flex; align-items: baseline; gap: 0.5rem; padding: 0.4rem 0 0.75rem; }
.sev-dash-archive__total strong { color: var(--text-primary); font-size: 1.65rem; line-height: 1; }
.sev-dash-archive__total span { color: var(--text-muted); font-size: var(--text-xs); }
.sev-dash-archive__rows { display: flex; flex-direction: column; gap: 0.7rem; padding: 0.75rem 0; border-top: 1px solid var(--divider); }
.sev-dash-archive__row { display: grid; grid-template-columns: 1fr auto; align-items: center; gap: 0.35rem 0.5rem; color: var(--text-secondary); font-size: var(--text-xs); }
.sev-dash-archive__row > span:first-child { display: inline-flex; align-items: center; gap: 0.4rem; }
.sev-dash-archive__row > span:first-child i { width: 0.45rem; height: 0.45rem; border-radius: 50%; }
.sev-dash-archive__row > span:first-child i.is-active { background: #38a879; }
.sev-dash-archive__row > span:first-child i.is-inactive { background: #7e9ce3; }
.sev-dash-archive__row > span:first-child i.is-expired { background: #e2a14b; }
.sev-dash-archive__row strong { color: var(--text-primary); font-weight: var(--font-semibold); }
.sev-dash-archive__track { grid-column: 1 / -1; display: block; height: 0.3rem; overflow: hidden; border-radius: 99px; background: #f0f2f5; }
.sev-dash-archive__track i { display: block; height: 100%; border-radius: inherit; }
.sev-dash-archive__track i.is-active { background: #38a879; }
.sev-dash-archive__track i.is-inactive { background: #7e9ce3; }
.sev-dash-archive__track i.is-expired { background: #e2a14b; }
.sev-index-rule { border-bottom-color: var(--border); padding-bottom: 0.625rem; }
.sev-work__list { border-radius: 0.75rem; box-shadow: none; overflow: hidden; }
.sev-work__item { min-height: 3.5rem; padding: 0.75rem 1rem; gap: 0.875rem; }
.sev-work__item:hover { background: #f7f9fc; }
.sev-work__row-actions { gap: 0.5rem; }
@media (max-width: 767px) {
  .sev-masthead { grid-template-columns: 1fr; gap: 0.75rem; }
  .sev-masthead__focus { padding: 1rem; }
  .sev-dashboard-stats .sev-stat { min-height: 6.5rem; }
  .sev-dash__grid { grid-template-columns: minmax(0, 1fr); }
  .sev-dash__rail { position: static; grid-template-columns: minmax(0, 1fr); }
  .sev-dash-chart__body, .sev-dash-chart__empty { height: 11rem; }
  .sev-dash-detail-list__item { flex-direction: column; }
  .sev-dash-detail-list__date { align-items: flex-start; text-align: left; }
  .sev-work__item { align-items: flex-start; padding: 0.8rem; }
  .sev-work__item > .sev-badge { align-self: center; }
}
@media (min-width: 768px) and (max-width: 1024px) {
  .sev-dash__grid { grid-template-columns: minmax(0, 1fr); }
  .sev-dash__rail { position: static; }
}
</style>
