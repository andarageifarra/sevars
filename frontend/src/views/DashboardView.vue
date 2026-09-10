<script setup>
import {
  Archive,
  ArrowRight,
  Check,
  Clock,
  FileText,
  Inbox,
  PenLine,
  Send,
  Users,
  X,
} from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'
import { listUsers, approveUser, rejectUser } from '@/api/users'
import { listMySignatures } from '@/api/outgoing'
import { listOutgoingLetters } from '@/api/outgoing'
import { toApiError } from '@/api/client'
import AppButton from '@/components/AppButton.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import DataTable from '@/components/DataTable.vue'
import EmptyState from '@/components/EmptyState.vue'
import MobileDataCard from '@/components/MobileDataCard.vue'
import PageHeader from '@/components/PageHeader.vue'
import StatCard from '@/components/StatCard.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const auth = useAuthStore()
const toast = useToastStore()

const loading = ref(true)
const loadError = ref('')
const totalUsers = ref(null)
const pendingTotal = ref(null)
const queue = ref([])
const approvalQueue = ref([])
const mySigs = ref([])

const confirmState = ref({ open: false, mode: null, target: null, loading: false })

const isAdmin = computed(() => auth.hasRole('admin'))
const isKepala = computed(() => auth.hasRole('kepala_sekolah'))

const firstName = computed(() => {
  const name = auth.user?.name ?? 'Pengguna'
  return name.split(',')[0].trim().split(' ')[0]
})

const roleLabels = { admin: 'Admin', staf_tu: 'Staf TU', kepala_sekolah: 'Kepala Sekolah' }
const roleLabel = computed(() => roleLabels[auth.roleSlug] ?? 'Pengguna')

const subtitle = computed(() => {
  if (isAdmin.value) return 'Kelola persetujuan akun dan pantau ringkasan pengguna sistem.'
  if (isKepala.value) return 'Tinjau antrean persetujuan dan tanda tangan yang menunggu Anda.'
  return 'Kelola surat masuk, surat keluar, dan pantau tanda tangan Anda.'
})

function statusTone(status) {
  const map = { active: 'success', pending: 'warning', suspended: 'danger', rejected: 'neutral' }
  return map[status] ?? 'neutral'
}

function statusLabel(status) {
  const map = { active: 'Aktif', pending: 'Menunggu', suspended: 'Ditangguhkan', rejected: 'Ditolak' }
  return map[status] ?? status
}

function formatDate(iso) {
  if (!iso) return '—'
  try {
    return new Date(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
  } catch {
    return '—'
  }
}

const queueColumns = [
  { key: 'name', label: 'Nama' },
  { key: 'email', label: 'Email' },
  { key: 'created_at', label: 'Mendaftar' },
  { key: 'status', label: 'Status', align: 'center' },
]

async function loadDashboard() {
  loading.value = true
  loadError.value = ''
  try {
    await auth.fetchUser()
    if (isAdmin.value) {
      const [all, pending] = await Promise.all([
        listUsers({ per_page: 1 }),
        listUsers({ status: 'pending', per_page: 5 }),
      ])
      totalUsers.value = all.data.meta?.total ?? null
      pendingTotal.value = pending.data.meta?.total ?? null
      queue.value = pending.data.data ?? []
    }
    if (isKepala.value) {
      const { data } = await listOutgoingLetters({ status: 'reviewed', per_page: 5 })
      approvalQueue.value = data.data ?? []
    }
    const { data: sigs } = await listMySignatures({ per_page: 5 })
    mySigs.value = sigs.data ?? []
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

function askConfirm(mode, target) {
  confirmState.value = { open: true, mode, target, loading: false }
}

async function handleConfirm() {
  const { mode, target } = confirmState.value
  if (!mode || !target) return
  confirmState.value.loading = true
  try {
    if (mode === 'approve') {
      await approveUser(target.id)
      toast.success(`Akun ${target.name} disetujui.`)
    } else {
      await rejectUser(target.id)
      toast.warning(`Pendaftaran ${target.name} ditolak.`)
    }
    confirmState.value = { open: false, mode: null, target: null, loading: false }
    await loadDashboard()
  } catch (error) {
    confirmState.value.loading = false
    toast.error(toApiError(error).message)
  }
}

const quickLinks = computed(() => {
  if (isAdmin.value) {
    return [
      { to: '/app/surat-masuk', label: 'Surat Masuk', desc: 'Pencatatan & disposisi', icon: Inbox },
      { to: '/app/surat-keluar', label: 'Surat Keluar', desc: 'Draf hingga arsip', icon: Send },
      { to: '/app/arsip', label: 'Arsip', desc: 'Kelola arsip', icon: Archive },
    ]
  }
  if (isKepala.value) {
    return [
      { to: '/app/surat-keluar', label: 'Surat Keluar', desc: 'Telaah & persetujuan', icon: Send },
      { to: '/app/arsip', label: 'Arsip', desc: 'Lihat arsip', icon: Archive },
    ]
  }
  return [
    { to: '/app/surat-masuk', label: 'Surat Masuk', desc: 'Catat & disposisi', icon: Inbox },
    { to: '/app/surat-keluar', label: 'Surat Keluar', desc: 'Draf surat', icon: Send },
    { to: '/app/template-surat', label: 'Template', desc: 'Pola surat', icon: FileText },
    { to: '/app/arsip', label: 'Arsip', desc: 'Kelola arsip', icon: Archive },
  ]
})

onMounted(loadDashboard)
</script>

<template>
  <div>
    <PageHeader
      :title="`Halo, ${firstName}`"
      :description="subtitle"
      :breadcrumb="[{ label: 'SEVARS' }, { label: 'Dashboard' }]"
    >
      <template #actions>
        <StatusBadge :tone="isAdmin ? 'primary' : 'info'" dot>{{ roleLabel }}</StatusBadge>
      </template>
    </PageHeader>

    <!-- Loading -->
    <div v-if="loading" class="sev-dash__grid" aria-label="Memuat dasbor">
      <div class="sev-card sev-dash__loading"><AppSkeleton height="1.25rem" width="40%" /><AppSkeleton height="2rem" width="60%" /></div>
      <div class="sev-card sev-dash__loading"><AppSkeleton height="1.25rem" width="40%" /><AppSkeleton height="2rem" width="60%" /></div>
    </div>

    <!-- Error -->
    <div v-else-if="loadError" class="sev-card">
      <EmptyState title="Gagal memuat dasbor" :description="loadError">
        <template #action><AppButton variant="primary" @click="loadDashboard">Coba lagi</AppButton></template>
      </EmptyState>
    </div>

    <template v-else>
      <!-- Account summary (all roles, real data from /me) -->
      <section class="sev-account sev-card" aria-label="Ringkasan akun">
        <span class="sev-account__avatar" aria-hidden="true">{{ firstName.charAt(0).toUpperCase() }}</span>
        <div class="sev-account__info">
          <h2 class="sev-card-title">{{ auth.user?.name }}</h2>
          <p class="sev-caption">{{ auth.user?.email }}</p>
          <div class="sev-account__badges">
            <StatusBadge tone="primary">{{ roleLabel }}</StatusBadge>
            <StatusBadge :tone="statusTone(auth.user?.status)">{{ statusLabel(auth.user?.status) }}</StatusBadge>
          </div>
        </div>
        <dl class="sev-account__meta">
          <div><dt>Jabatan</dt><dd>{{ auth.user?.position || '—' }}</dd></div>
          <div><dt>Terdaftar</dt><dd>{{ formatDate(auth.user?.created_at) }}</dd></div>
        </dl>
      </section>

      <!-- Admin: real user statistics -->
      <section v-if="isAdmin" class="sev-dash__grid" aria-label="Ringkasan pengguna">
        <StatCard label="Total pengguna" :value="totalUsers ?? '—'" tone="primary">
          <template #icon><Users /></template>
        </StatCard>
        <StatCard label="Menunggu persetujuan" :value="pendingTotal ?? '—'" tone="warning" hint="Antrean di bawah">
          <template #icon><Clock /></template>
        </StatCard>
      </section>

      <!-- Admin: real approval queue -->
      <section v-if="isAdmin" class="sev-queue" aria-label="Antrean persetujuan akun">
        <h2 class="sev-section-title">Antrean persetujuan akun</h2>
        <DataTable
          :columns="queueColumns"
          :rows="queue"
          empty-title="Tidak ada antrean"
          empty-description="Semua pendaftaran sudah diproses. Pendaftar baru akan muncul di sini."
          caption="Lima pendaftar terbaru yang menunggu persetujuan."
        >
          <template #cell-created_at="{ row }">{{ formatDate(row.created_at) }}</template>
          <template #cell-status="{ row }">
            <StatusBadge :tone="statusTone(row.status)">{{ statusLabel(row.status) }}</StatusBadge>
          </template>
          <template #actions="{ row }">
            <div class="sev-queue__actions">
              <AppButton variant="primary" size="sm" @click="askConfirm('approve', row)">
                <Check aria-hidden="true" /> Setujui
              </AppButton>
              <AppButton variant="secondary" size="sm" @click="askConfirm('reject', row)">
                <X aria-hidden="true" /> Tolak
              </AppButton>
            </div>
          </template>
          <template #card="{ rows: cardRows }">
            <MobileDataCard
              v-for="row in cardRows"
              :key="row.id"
              :title="row.name"
              :fields="[
                { key: 'email', label: 'Email', value: row.email },
                { key: 'created', label: 'Mendaftar', value: formatDate(row.created_at) },
              ]"
            >
              <template #actions>
                <AppButton variant="primary" size="sm" @click="askConfirm('approve', row)">
                  <Check aria-hidden="true" /> Setujui
                </AppButton>
                <AppButton variant="secondary" size="sm" @click="askConfirm('reject', row)">
                  <X aria-hidden="true" /> Tolak
                </AppButton>
              </template>
            </MobileDataCard>
          </template>
        </DataTable>
      </section>

      <!-- Kepala Sekolah: real approval queue -->
      <section v-if="isKepala" class="sev-queue" aria-label="Antrean persetujuan">
        <h2 class="sev-section-title">Perlu Persetujuan</h2>
        <div v-if="approvalQueue.length" class="sev-mini-list">
          <router-link
            v-for="item in approvalQueue"
            :key="item.id"
            :to="`/app/surat-keluar/${item.id}`"
            class="sev-mini-list__item sev-card"
          >
            <span class="sev-mini-list__text">
              <strong>{{ item.subject }}</strong>
              <small>{{ item.registration_number }}</small>
            </span>
            <ArrowRight class="sev-quick__arrow" aria-hidden="true" />
          </router-link>
        </div>
        <div v-else class="sev-card">
          <EmptyState
            title="Tidak ada antrean persetujuan"
            description="Surat yang lolos telaah dan menunggu keputusan Anda akan tampil di sini."
          />
        </div>
      </section>

      <!-- My pending signatures (any role) -->
      <section v-if="mySigs.length" class="sev-queue" aria-label="Menunggu tanda tangan saya">
        <h2 class="sev-section-title">Menunggu Tanda Tangan Saya</h2>
        <div class="sev-mini-list">
          <router-link
            v-for="sig in mySigs"
            :key="sig.id"
            :to="`/app/surat-keluar/${sig.outgoing_letter_id}`"
            class="sev-mini-list__item sev-card"
          >
            <PenLine class="sev-quick__icon" aria-hidden="true" />
            <span class="sev-mini-list__text">
              <strong>{{ sig.letter?.subject ?? 'Surat keluar' }}</strong>
              <small>{{ sig.mode === 'sequential' ? `Berurutan · urutan ${sig.sign_order}` : 'Paralel' }}</small>
            </span>
            <ArrowRight class="sev-quick__arrow" aria-hidden="true" />
          </router-link>
        </div>
      </section>

      <!-- Quick navigation (existing routes only) -->
      <nav class="sev-quick" aria-label="Akses cepat modul">
        <router-link
          v-for="link in quickLinks"
          :key="link.to"
          :to="link.to"
          class="sev-quick__card sev-card"
        >
          <component :is="link.icon" class="sev-quick__icon" aria-hidden="true" />
          <span class="sev-quick__text">
            <strong>{{ link.label }}</strong>
            <small>{{ link.desc }}</small>
          </span>
          <ArrowRight class="sev-quick__arrow" aria-hidden="true" />
        </router-link>
      </nav>
    </template>

    <ConfirmDialog
      :open="confirmState.open"
      :title="confirmState.mode === 'approve' ? 'Setujui akun?' : 'Tolak pendaftaran?'"
      :message="confirmState.mode === 'approve'
        ? `Akun ${confirmState.target?.name} akan diaktifkan dan dapat langsung digunakan.`
        : `Pendaftaran ${confirmState.target?.name} akan ditolak.`"
      :confirm-label="confirmState.mode === 'approve' ? 'Ya, setujui' : 'Ya, tolak'"
      :danger="confirmState.mode === 'reject'"
      :loading="confirmState.loading"
      @close="confirmState.open = false"
      @confirm="handleConfirm"
    />
  </div>
</template>

<style scoped>
.sev-dash__grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
  gap: var(--space-md);
  margin-bottom: var(--space-lg);
}
.sev-dash__loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }

.sev-account {
  display: flex; gap: var(--space-lg); align-items: center;
  padding: var(--space-lg);
  margin-bottom: var(--space-lg);
  flex-wrap: wrap;
}
.sev-account__avatar {
  display: inline-flex; align-items: center; justify-content: center;
  width: 3.5rem; height: 3.5rem; flex-shrink: 0;
  border-radius: 50%;
  background: var(--primary);
  color: #fff;
  font-size: var(--text-xl); font-weight: var(--font-bold);
}
.sev-account__info { flex: 1 1 12rem; min-width: 0; display: flex; flex-direction: column; gap: 0.25rem; }
.sev-account__badges { display: flex; gap: var(--space-xs); flex-wrap: wrap; margin-top: 0.25rem; }
.sev-account__meta { display: flex; gap: var(--space-xl); margin: 0; }
.sev-account__meta div { display: flex; flex-direction: column; gap: 0.125rem; }
.sev-account__meta dt { font-size: var(--text-xs); color: var(--text-muted); }
.sev-account__meta dd { margin: 0; font-size: var(--text-sm); font-weight: var(--font-medium); color: var(--text-primary); }

.sev-queue { margin-bottom: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-md); }
.sev-queue__actions { display: inline-flex; gap: var(--space-xs); }
.sev-mini-list { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-mini-list__item {
  display: flex; align-items: center; gap: var(--space-md);
  padding: var(--space-md) var(--space-lg);
  transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
}
.sev-mini-list__item:hover { border-color: var(--primary-border); box-shadow: var(--shadow-md); text-decoration: none; }
.sev-mini-list__text { display: flex; flex-direction: column; min-width: 0; flex: 1; }
.sev-mini-list__text strong { font-size: var(--text-sm); color: var(--text-primary); overflow-wrap: anywhere; }
.sev-mini-list__text small { font-size: var(--text-xs); color: var(--text-muted); }

.sev-quick {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(14rem, 1fr));
  gap: var(--space-md);
}
.sev-quick__card {
  display: flex; align-items: center; gap: var(--space-md);
  padding: var(--space-md) var(--space-lg);
  transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
}
.sev-quick__card:hover { border-color: var(--primary-border); box-shadow: var(--shadow-md); text-decoration: none; }
.sev-quick__icon { width: 1.5rem; height: 1.5rem; color: var(--primary); flex-shrink: 0; }
.sev-quick__text { display: flex; flex-direction: column; min-width: 0; flex: 1; }
.sev-quick__text strong { font-size: var(--text-sm); color: var(--text-primary); }
.sev-quick__text small { font-size: var(--text-xs); color: var(--text-muted); }
.sev-quick__arrow { width: 1rem; height: 1rem; color: var(--text-muted); flex-shrink: 0; }

@media (max-width: 480px) {
  .sev-account { gap: var(--space-md); }
  .sev-account__meta { width: 100%; gap: var(--space-lg); }
  .sev-queue__actions { flex-wrap: wrap; }
}
</style>
