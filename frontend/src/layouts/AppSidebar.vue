<script setup>
import {
  Archive,
  BarChart3,
  ChevronsLeft,
  FileText,
  History,
  Inbox,
  LayoutDashboard,
  Send,
  Settings,
  Users,
  X,
} from 'lucide-vue-next'
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

defineProps({
  collapsed: { type: Boolean, default: false },
  mobileOpen: { type: Boolean, default: false },
})

defineEmits(['close-mobile', 'toggle-collapse'])

const auth = useAuthStore()
const route = useRoute()

const sections = [
  {
    label: 'Utama',
    items: [{ to: '/app/dashboard', label: 'Dashboard', icon: LayoutDashboard, roles: ['admin', 'staf_tu', 'kepala_sekolah'] }],
  },
  {
    label: 'Manajemen Surat',
    items: [
      { to: '/app/surat-masuk', label: 'Surat Masuk', icon: Inbox, roles: ['admin', 'staf_tu'] },
      { to: '/app/surat-keluar', label: 'Surat Keluar', icon: Send, roles: ['admin', 'staf_tu', 'kepala_sekolah'] },
      { to: '/app/template-surat', label: 'Template Surat', icon: FileText, roles: ['admin', 'staf_tu'] },
    ],
  },
  {
    label: 'Arsip & Laporan',
    items: [
      { to: '/app/arsip', label: 'Arsip', icon: Archive, roles: ['admin', 'staf_tu', 'kepala_sekolah'] },
      { to: '/app/laporan', label: 'Laporan', icon: BarChart3, roles: ['admin', 'staf_tu', 'kepala_sekolah'] },
    ],
  },
  {
    label: 'Sistem',
    items: [
      { to: '/app/pengguna', label: 'Pengguna', icon: Users, roles: ['admin'] },
      { to: '/app/aktivitas', label: 'Aktivitas', icon: History, roles: ['admin'] },
      { to: '/app/pengaturan', label: 'Pengaturan', icon: Settings, roles: ['admin'] },
    ],
  },
]

const visibleSections = computed(() =>
  sections
    .map((section) => ({
      ...section,
      items: section.items.filter((item) => auth.hasRole(...item.roles)),
    }))
    .filter((section) => section.items.length > 0),
)

function isActive(to) {
  return route.path === to || route.path.startsWith(`${to}/`)
}
</script>

<template>
  <div
    v-if="mobileOpen"
    class="sev-sidebar-overlay"
    aria-hidden="true"
    @click="$emit('close-mobile')"
  />
  <aside
    class="sev-sidebar"
    :class="{ 'is-collapsed': collapsed, 'is-mobile-open': mobileOpen }"
    aria-label="Navigasi utama SEVARS"
  >
    <div class="sev-brand">
      <span class="sev-brand__mark" aria-hidden="true">
        <svg viewBox="0 0 32 32" width="26" height="26">
          <rect x="3" y="5" width="26" height="22" rx="4" fill="#2563eb" />
          <path d="M10 12h12M10 16h12M10 20h7" stroke="#fff" stroke-width="2" stroke-linecap="round" />
        </svg>
      </span>
      <span class="sev-brand__text">
        <strong>SEVARS</strong>
        <small>SMKN 11 Bandung</small>
      </span>
      <button
        type="button"
        class="sev-brand__close"
        aria-label="Tutup navigasi"
        @click="$emit('close-mobile')"
      >
        <X aria-hidden="true" />
      </button>
    </div>

    <nav class="sev-nav">
      <div v-for="section in visibleSections" :key="section.label" class="sev-nav__section">
        <p class="sev-nav__heading" aria-hidden="true">{{ section.label }}</p>
        <ul>
          <li v-for="item in section.items" :key="item.to">
            <router-link
              :to="item.to"
              class="sev-nav__link"
              :class="{ 'is-active': isActive(item.to) }"
              :aria-current="isActive(item.to) ? 'page' : undefined"
              :aria-label="item.label"
              :title="collapsed ? item.label : undefined"
              @click="$emit('close-mobile')"
            >
              <component :is="item.icon" class="sev-nav__icon" aria-hidden="true" />
              <span class="sev-nav__label">{{ item.label }}</span>
            </router-link>
          </li>
        </ul>
      </div>
    </nav>

    <div class="sev-sidebar__footer">
      <button
        type="button"
        class="sev-collapse-btn"
        :aria-label="collapsed ? 'Bentangkan navigasi' : 'Ciutkan navigasi'"
        :aria-expanded="(!collapsed).toString()"
        @click="$emit('toggle-collapse')"
      >
        <ChevronsLeft class="sev-collapse-btn__icon" :class="{ 'is-flipped': collapsed }" aria-hidden="true" />
        <span class="sev-nav__label">Ciutkan</span>
      </button>
    </div>
  </aside>
</template>

<style scoped>
.sev-sidebar-overlay {
  position: fixed; inset: 0; z-index: 40;
  background: rgb(15 23 42 / 0.5);
}
.sev-sidebar {
  position: fixed; inset: 0 auto 0 0; z-index: 41;
  width: var(--sidebar-width);
  background: var(--sidebar);
  color: var(--sidebar-text);
  display: flex; flex-direction: column;
  transform: translateX(-100%);
  transition: transform var(--transition-normal), width var(--transition-normal);
}
.sev-sidebar.is-mobile-open { transform: translateX(0); }

.sev-brand {
  display: flex; align-items: center; gap: var(--space-sm);
  padding: 0 var(--space-md);
  height: var(--topbar-height);
  border-bottom: 1px solid rgb(255 255 255 / 0.08);
  flex-shrink: 0;
}
.sev-brand__mark { display: inline-flex; flex-shrink: 0; }
.sev-brand__text { display: flex; flex-direction: column; line-height: var(--leading-tight); min-width: 0; }
.sev-brand__text strong { color: #fff; font-size: var(--text-base); letter-spacing: 0.06em; }
.sev-brand__text small { color: var(--sidebar-text-dim); font-size: var(--text-xs); }
.sev-brand__close {
  margin-left: auto;
  display: inline-flex; align-items: center; justify-content: center;
  width: 2.25rem; height: 2.25rem;
  border: 0; border-radius: var(--radius-md);
  background: transparent; color: var(--sidebar-text); cursor: pointer;
}
.sev-brand__close:hover { background: var(--sidebar-hover); }
.sev-brand__close svg { width: 1.125rem; height: 1.125rem; }

.sev-nav { flex: 1; overflow-y: auto; padding: var(--space-md) var(--space-sm); }
.sev-nav__section + .sev-nav__section { margin-top: var(--space-md); }
.sev-nav__heading {
  margin: 0 0 var(--space-xs); padding: 0 var(--space-sm);
  font-size: 0.6875rem; font-weight: var(--font-semibold);
  text-transform: uppercase; letter-spacing: 0.08em;
  color: var(--sidebar-text-dim);
}
.sev-nav ul { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 0.125rem; }
.sev-nav__link {
  display: flex; align-items: center; gap: var(--space-sm);
  padding: 0.625rem 0.75rem;
  border-radius: var(--radius-md);
  color: var(--sidebar-text);
  font-size: var(--text-sm); font-weight: var(--font-medium);
  min-height: 2.75rem;
  transition: background var(--transition-fast), color var(--transition-fast);
}
.sev-nav__link:hover { background: var(--sidebar-hover); color: #fff; text-decoration: none; }
.sev-nav__link.is-active { background: var(--sidebar-active); color: #fff; }
.sev-nav__icon { width: 1.25rem; height: 1.25rem; flex-shrink: 0; }
.sev-nav__label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.sev-sidebar__footer {
  padding: var(--space-sm);
  border-top: 1px solid rgb(255 255 255 / 0.08);
}
.sev-collapse-btn {
  display: none;
  align-items: center; gap: var(--space-sm);
  width: 100%;
  padding: 0.625rem 0.75rem;
  border: 0; border-radius: var(--radius-md);
  background: transparent; color: var(--sidebar-text-dim);
  font-size: var(--text-sm); cursor: pointer;
}
.sev-collapse-btn:hover { background: var(--sidebar-hover); color: #fff; }
.sev-collapse-btn__icon { width: 1.25rem; height: 1.25rem; transition: transform var(--transition-fast); }
.sev-collapse-btn__icon.is-flipped { transform: rotate(180deg); }

@media (min-width: 768px) and (max-width: 1023.5px) {
  /* Tablet: persistent compact icon rail; hamburger opens the full drawer. */
  .sev-sidebar { transform: none; width: var(--sidebar-collapsed-width); }
  .sev-sidebar .sev-brand { justify-content: center; padding: 0; }
  .sev-sidebar .sev-brand__text,
  .sev-sidebar .sev-nav__heading,
  .sev-sidebar .sev-nav__label,
  .sev-sidebar .sev-brand__close { display: none; }
  .sev-sidebar .sev-nav__link { justify-content: center; padding: 0.625rem 0; }
  .sev-sidebar .sev-sidebar__footer { display: none; }
  .sev-sidebar.is-mobile-open { width: var(--sidebar-width); }
  .sev-sidebar.is-mobile-open .sev-brand { justify-content: flex-start; padding: 0 var(--space-md); }
  .sev-sidebar.is-mobile-open .sev-brand__text,
  .sev-sidebar.is-mobile-open .sev-brand__close { display: flex; }
  .sev-sidebar.is-mobile-open .sev-nav__heading,
  .sev-sidebar.is-mobile-open .sev-nav__label { display: block; }
  .sev-sidebar.is-mobile-open .sev-brand__text { flex-direction: column; }
  .sev-sidebar.is-mobile-open .sev-nav__link { justify-content: flex-start; padding: 0.625rem 0.75rem; }
}

@media (min-width: 1024px) {
  .sev-sidebar { position: sticky; top: 0; height: 100svh; transform: none; }
  .sev-sidebar-overlay { display: none; }
  .sev-brand__close { display: none; }
  .sev-collapse-btn { display: inline-flex; }
  .sev-sidebar.is-collapsed { width: var(--sidebar-collapsed-width); }
  .sev-sidebar.is-collapsed .sev-brand__text,
  .sev-sidebar.is-collapsed .sev-nav__heading,
  .sev-sidebar.is-collapsed .sev-nav__label,
  .sev-sidebar.is-collapsed .sev-collapse-btn .sev-nav__label { display: none; }
  .sev-sidebar.is-collapsed .sev-brand { justify-content: center; padding: 0; }
  .sev-sidebar.is-collapsed .sev-nav__link { justify-content: center; }
  .sev-sidebar.is-collapsed .sev-collapse-btn { justify-content: center; }
}
</style>
