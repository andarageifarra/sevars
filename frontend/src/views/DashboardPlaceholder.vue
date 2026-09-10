<script setup>
import { Archive, FileText, Inbox, LayoutDashboard, Send } from 'lucide-vue-next'
import { computed } from 'vue'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

const roleLabel = computed(() => {
  const map = { admin: 'Admin', staf_tu: 'Staf TU', kepala_sekolah: 'Kepala Sekolah' }
  return map[auth.roleSlug] ?? 'Pengguna'
})

const tone = computed(() => {
  const map = { admin: 'primary', staf_tu: 'info', kepala_sekolah: 'success' }
  return map[auth.roleSlug] ?? 'neutral'
})

const quickLinks = computed(() => {
  const all = [
    { to: '/app/surat-masuk', label: 'Surat Masuk', desc: 'Catat dan disposisikan surat', icon: Inbox, roles: ['admin', 'staf_tu'] },
    { to: '/app/surat-keluar', label: 'Surat Keluar', desc: 'Draf hingga arsip', icon: Send, roles: ['admin', 'staf_tu', 'kepala_sekolah'] },
    { to: '/app/template-surat', label: 'Template Surat', desc: 'Pola surat resmi', icon: FileText, roles: ['admin', 'staf_tu'] },
    { to: '/app/arsip', label: 'Arsip', desc: 'Temukan kembali dokumen', icon: Archive, roles: ['admin', 'staf_tu', 'kepala_sekolah'] },
  ]
  return all.filter((link) => auth.hasRole(...link.roles))
})
</script>

<template>
  <div>
    <PageHeader
      :title="`Selamat datang, ${auth.user?.name ?? 'Pengguna'}`"
      description="Ringkasan dan statistik dasbor akan dibangun pada fase berikutnya menggunakan data aktual dari API."
      :breadcrumb="[{ label: 'SEVARS' }, { label: 'Dashboard' }]"
    >
      <template #actions>
        <StatusBadge :tone="tone" dot>{{ roleLabel }}</StatusBadge>
      </template>
    </PageHeader>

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
      </router-link>
    </nav>

    <div class="sev-card sev-dash-empty">
      <EmptyState
        title="Dasbor dalam persiapan"
        description="Fase 2 menyiapkan fondasi visual. Metrik, grafik, dan dokumen terkini akan terisi otomatis dari API nyata pada fase dasbor."
      >
        <template #icon><LayoutDashboard /></template>
      </EmptyState>
    </div>
  </div>
</template>

<style scoped>
.sev-quick {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(13rem, 1fr));
  gap: var(--space-md);
  margin-bottom: var(--space-lg);
}
.sev-quick__card {
  display: flex; align-items: center; gap: var(--space-md);
  padding: var(--space-md) var(--space-lg);
  transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
}
.sev-quick__card:hover { border-color: var(--primary-border); box-shadow: var(--shadow-md); text-decoration: none; }
.sev-quick__icon { width: 1.5rem; height: 1.5rem; color: var(--primary); flex-shrink: 0; }
.sev-quick__text { display: flex; flex-direction: column; min-width: 0; }
.sev-quick__text strong { font-size: var(--text-sm); color: var(--text-primary); }
.sev-quick__text small { font-size: var(--text-xs); color: var(--text-muted); }
.sev-dash-empty { margin-top: 0; }
</style>
