<script setup>
import { ChevronDown, LogOut, Menu, Settings, UserRound } from 'lucide-vue-next'
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppDropdown from '@/components/AppDropdown.vue'
import IconButton from '@/components/IconButton.vue'
import { useAuthStore } from '@/stores/auth'

defineEmits(['open-mobile'])

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const userMenu = ref(null)

const pageTitle = computed(() => route.meta.title || 'SEVARS')

const roleLabel = computed(() => {
  const map = { admin: 'Admin', staf_tu: 'Staf TU', kepala_sekolah: 'Kepala Sekolah' }
  return map[auth.roleSlug] ?? 'Pengguna'
})

const initials = computed(() => {
  const name = auth.user?.name ?? '?'
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('')
})

async function handleLogout() {
  userMenu.value?.close()
  await auth.logout()
  router.push('/login')
}
</script>

<template>
  <header class="sev-topbar">
    <div class="sev-topbar__left">
      <IconButton label="Buka navigasi" class="sev-topbar__menu" @click="$emit('open-mobile')">
        <Menu aria-hidden="true" />
      </IconButton>
      <div class="sev-topbar__context">
        <h1 class="sev-topbar__title">{{ pageTitle }}</h1>
        <p v-if="route.meta.subtitle" class="sev-topbar__subtitle">{{ route.meta.subtitle }}</p>
      </div>
    </div>

    <div class="sev-topbar__right">
      <AppDropdown ref="userMenu" align="right" label="Menu pengguna">
        <template #trigger="{ toggle, open }">
          <button
            type="button"
            class="sev-user-btn"
            :aria-expanded="open"
            aria-haspopup="menu"
            @click="toggle"
          >
            <span class="sev-avatar" aria-hidden="true">{{ initials }}</span>
            <span class="sev-user-btn__text">
              <strong>{{ auth.user?.name ?? 'Memuat…' }}</strong>
              <small>{{ roleLabel }}</small>
            </span>
            <ChevronDown class="sev-user-btn__chevron" aria-hidden="true" />
          </button>
        </template>
        <template #default="{ close }">
          <div class="sev-user-card" aria-hidden="false">
            <strong>{{ auth.user?.name }}</strong>
            <small>{{ auth.user?.email }} · {{ roleLabel }}</small>
          </div>
          <button type="button" @click="close(); router.push('/app/profil')">
            <UserRound aria-hidden="true" /> Profil saya
          </button>
          <button v-if="auth.hasRole('admin')" type="button" @click="close(); router.push('/app/pengaturan')">
            <Settings aria-hidden="true" /> Pengaturan
          </button>
          <button type="button" @click="handleLogout">
            <LogOut aria-hidden="true" /> Keluar
          </button>
        </template>
      </AppDropdown>
    </div>
  </header>
</template>

<style scoped>
.sev-topbar {
  height: var(--topbar-height);
  background: var(--surface);
  border-bottom: 1px solid var(--border);
  display: flex; align-items: center; justify-content: space-between;
  gap: var(--space-md);
  padding: 0 var(--space-lg);
  position: sticky; top: 0; z-index: 30;
}
.sev-topbar__left { display: flex; align-items: center; gap: var(--space-sm); min-width: 0; }
.sev-topbar__menu { display: inline-flex; }
.sev-topbar__context { min-width: 0; }
.sev-topbar__title {
  margin: 0; font-size: var(--text-lg); font-weight: var(--font-semibold);
  color: var(--text-primary); line-height: var(--leading-tight);
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.sev-topbar__subtitle { margin: 0; font-size: var(--text-xs); color: var(--text-muted); }
.sev-topbar__right { display: flex; align-items: center; gap: var(--space-sm); flex-shrink: 0; }

.sev-user-btn {
  display: inline-flex; align-items: center; gap: var(--space-sm);
  background: transparent; border: 1px solid transparent;
  border-radius: var(--radius-md);
  padding: 0.375rem 0.5rem;
  cursor: pointer; min-height: 2.75rem; max-width: 16rem;
  font-family: var(--font-sans);
}
.sev-user-btn:hover { background: var(--surface-muted); border-color: var(--border); }
.sev-avatar {
  display: inline-flex; align-items: center; justify-content: center;
  width: 2.25rem; height: 2.25rem; flex-shrink: 0;
  border-radius: 50%;
  background: var(--primary);
  color: #fff;
  font-size: var(--text-sm); font-weight: var(--font-semibold);
}
.sev-user-btn__text { display: flex; flex-direction: column; align-items: flex-start; min-width: 0; }
.sev-user-btn__text strong {
  font-size: var(--text-sm); font-weight: var(--font-medium);
  color: var(--text-primary); max-width: 10rem;
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.sev-user-btn__text small { font-size: var(--text-xs); color: var(--text-muted); }
.sev-user-btn__chevron { width: 1rem; height: 1rem; color: var(--text-muted); flex-shrink: 0; }

.sev-user-card {
  display: flex; flex-direction: column; gap: 0.125rem;
  padding: 0.625rem 0.75rem;
  border-bottom: 1px solid var(--divider);
  margin-bottom: var(--space-xs);
}
.sev-user-card strong { font-size: var(--text-sm); color: var(--text-primary); overflow-wrap: anywhere; }
.sev-user-card small { font-size: var(--text-xs); color: var(--text-muted); overflow-wrap: anywhere; }

@media (min-width: 1024px) {
  .sev-topbar__menu { display: none; }
}
@media (max-width: 480px) {
  .sev-topbar { padding: 0 var(--space-md); }
  .sev-topbar__subtitle { display: none; }
  .sev-user-btn__text { display: none; }
  .sev-user-btn__chevron { display: none; }
}
</style>
