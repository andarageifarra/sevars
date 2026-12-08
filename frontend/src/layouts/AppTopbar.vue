<script setup>
import { Bell, LogOut, UserRound } from 'lucide-vue-next'
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { getDisposition } from '@/api/letters'
import { toApiError } from '@/api/client'
import { listNotifications, markAllNotificationsRead, markNotificationRead } from '@/api/notifications'
import AuthenticatedImage from '@/components/AuthenticatedImage.vue'
import AppDropdown from '@/components/AppDropdown.vue'
import BrandMark from '@/components/BrandMark.vue'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { NAV_SECTIONS, roleLabel, userInitials } from './nav'

const auth = useAuthStore()
const toast = useToastStore()
const route = useRoute()
const router = useRouter()
const navElement = ref(null)
const userMenu = ref(null)
const notificationsOpen = ref(false)
const notifications = ref([])
const unreadCount = ref(0)
const notificationsLoading = ref(false)
const notificationsError = ref('')
const markingAllRead = ref(false)
let notificationsRequest = null
let notificationRefreshTimer

/* Single context line — the page H1 lives in PageHeader and is never repeated here. */
const navItems = computed(() => NAV_SECTIONS.flatMap((section) => section.items).filter((item) => auth.hasRole(...item.roles)))
const role = computed(() => roleLabel(auth.roleSlug))
const initials = computed(() => userInitials(auth.user?.name))
const userMenuLabel = computed(() => `Menu pengguna ${auth.user?.name ?? ''}`.trim())
const isNavActive = (path) => route.path === path || route.path.startsWith(`${path}/`)

function revealActiveNavItem() {
  const nav = navElement.value
  const activeLink = nav?.querySelector('.is-active')
  if (!nav || !activeLink || nav.scrollWidth <= nav.clientWidth) return
  const left = activeLink.offsetLeft - nav.offsetLeft - (nav.clientWidth - activeLink.offsetWidth) / 2
  nav.scrollTo({ left: Math.max(0, left), behavior: 'smooth' })
}

watch(() => route.path, () => nextTick(revealActiveNavItem), { immediate: true })

async function loadNotifications() {
  if (notificationsRequest) return notificationsRequest

  notificationsLoading.value = true
  notificationsError.value = ''
  notificationsRequest = listNotifications({ per_page: 8 }, { skipGlobalLoading: true })

  try {
    const { data } = await notificationsRequest
    notifications.value = Array.isArray(data.data) ? data.data : []
    unreadCount.value = data.meta?.unread ?? 0
  } catch (error) {
    notificationsError.value = toApiError(error).message
  } finally {
    notificationsRequest = null
    notificationsLoading.value = false
  }
}

function toggleNotifications() {
  notificationsOpen.value = !notificationsOpen.value
  if (notificationsOpen.value) void loadNotifications()
}

function refreshNotificationsWhenVisible() {
  if (document.visibilityState === 'visible') void loadNotifications()
}

async function notificationTarget(notification) {
  if (notification.related_type === 'incoming_letter') return `/app/surat-masuk/${notification.related_id}`
  if (notification.related_type === 'outgoing_letter') return `/app/surat-keluar/${notification.related_id}`
  if (notification.related_type === 'disposition') {
    try {
      const { data } = await getDisposition(notification.related_id)
      const incomingLetterId = data.data?.incoming_letter_id
      if (incomingLetterId) return `/app/surat-masuk/${incomingLetterId}`
    } catch {
      // Fall back to the dashboard when the related disposition is unavailable.
    }
  }
  return '/app/dashboard'
}

async function openNotification(notification) {
  if (!notification.read_at) {
    try {
      await markNotificationRead(notification.id)
      notification.read_at = new Date().toISOString()
      unreadCount.value = Math.max(0, unreadCount.value - 1)
    } catch (error) {
      toast.error(toApiError(error).message)
      void loadNotifications()
    }
  }
  notificationsOpen.value = false
  router.push(await notificationTarget(notification))
}

async function readAllNotifications() {
  if (!unreadCount.value || markingAllRead.value) return
  markingAllRead.value = true
  try {
    await markAllNotificationsRead()
    notifications.value = notifications.value.map((notification) => ({ ...notification, read_at: notification.read_at ?? new Date().toISOString() }))
    unreadCount.value = 0
  } catch (error) {
    toast.error(toApiError(error).message)
    void loadNotifications()
  } finally {
    markingAllRead.value = false
  }
}

async function handleLogout() {
  userMenu.value?.close()
  await auth.logout()
  router.push('/login')
}

onMounted(() => {
  void loadNotifications()
  notificationRefreshTimer = window.setInterval(refreshNotificationsWhenVisible, 60_000)
  document.addEventListener('visibilitychange', refreshNotificationsWhenVisible)
})

onUnmounted(() => {
  window.clearInterval(notificationRefreshTimer)
  document.removeEventListener('visibilitychange', refreshNotificationsWhenVisible)
})
</script>

<template>
  <header class="sev-topbar">
    <BrandMark class="sev-topbar__brand" variant="sevars" size="sm" to="/app/dashboard" />

    <nav ref="navElement" class="sev-topbar__nav" aria-label="Navigasi utama">
      <router-link
        v-for="item in navItems"
        :key="item.to"
        :to="item.to"
        class="sev-topbar__nav-link"
        :class="{ 'is-active': isNavActive(item.to) }"
        :aria-current="isNavActive(item.to) ? 'page' : undefined"
      >
        {{ item.label }}
      </router-link>
    </nav>

    <div class="sev-topbar__right">
      <div class="sev-notifications">
        <button type="button" class="sev-notification-btn" aria-label="Notifikasi" :aria-expanded="notificationsOpen.toString()" @click="toggleNotifications">
          <Bell aria-hidden="true" />
          <span v-if="unreadCount" class="sev-notification-btn__badge">{{ unreadCount }}</span>
        </button>
        <div v-if="notificationsOpen" class="sev-notifications__panel">
          <div class="sev-notifications__head"><strong>Notifikasi</strong><button type="button" :disabled="!unreadCount || markingAllRead" @click="readAllNotifications">Tandai dibaca</button></div>
          <button v-for="notification in notifications" :key="notification.id" type="button" class="sev-notification" :class="{ 'is-read': notification.read_at }" @click="openNotification(notification)">
            <span class="sev-notification__dot" aria-hidden="true" />
            <span><strong>{{ notification.title }}</strong><small>{{ notification.message }}</small></span>
          </button>
          <div v-if="notificationsError" class="sev-notifications__empty" role="alert">
            {{ notificationsError }}
            <button type="button" @click="loadNotifications">Coba lagi</button>
          </div>
          <p v-else-if="notificationsLoading && !notifications.length" class="sev-notifications__empty" role="status">Memuat notifikasi…</p>
          <p v-else-if="!notifications.length" class="sev-notifications__empty">Tidak ada notifikasi.</p>
        </div>
      </div>
      <AppDropdown ref="userMenu" align="right" :label="userMenuLabel">
        <template #trigger="{ toggle, open }">
          <button
            type="button"
            class="sev-user-btn"
            :aria-expanded="open"
            :aria-label="userMenuLabel"
            aria-haspopup="menu"
            @click="toggle"
          >
            <AuthenticatedImage v-if="auth.user?.profile_photo_url" :src="auth.user.profile_photo_url" alt="" class="sev-avatar sev-avatar--photo" />
            <span v-else class="sev-avatar" aria-hidden="true">{{ initials }}</span>
            <span class="sev-user-btn__text">
              <strong>{{ auth.user?.name ?? 'Memuat…' }}</strong>
              <small>{{ role }}</small>
            </span>
          </button>
        </template>
        <template #default="{ close }">
          <div class="sev-user-card" aria-hidden="false">
            <small>{{ auth.user?.email }}</small>
          </div>
          <button type="button" @click="close(); router.push('/app/profil')">
            <UserRound aria-hidden="true" /> Profil saya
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
  min-height: 3.75rem;
  background: rgb(255 255 255 / 0.94);
  border-bottom: 1px solid var(--border);
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  grid-template-areas: 'brand nav actions';
  align-items: center;
  gap: 1.5rem;
  padding: 0.45rem clamp(1rem, 3vw, 2.75rem);
  position: sticky; top: 0; z-index: 30;
  backdrop-filter: blur(18px);
}
.sev-topbar__brand { grid-area: brand; min-width: max-content; }
.sev-topbar__nav {
  grid-area: nav;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.25rem;
  min-width: 0;
  overflow-x: auto;
  scrollbar-width: none;
}
.sev-topbar__nav::-webkit-scrollbar { display: none; }
.sev-topbar__nav-link {
  display: inline-flex;
  align-items: center;
  min-height: 2rem;
  padding: 0.4rem 0.7rem;
  border-radius: 0.55rem;
  color: var(--text-secondary);
  font-size: var(--text-xs);
  font-weight: var(--font-semibold);
  white-space: nowrap;
  transition: background var(--transition-fast), color var(--transition-fast);
}
.sev-topbar__nav-link:hover { color: var(--text-primary); background: var(--surface-muted); text-decoration: none; }
.sev-topbar__nav-link.is-active { color: var(--primary); background: var(--primary-soft); }
.sev-topbar__right {
  grid-area: actions;
  display: flex;
  align-items: center;
  gap: var(--space-sm);
  flex-shrink: 0;
}
.sev-notifications { position: relative; }
.sev-notification-btn {
  position: relative; display: grid; place-items: center; width: 2.25rem; height: 2.25rem;
  border: 1px solid transparent; border-radius: 50%; background: transparent; color: var(--text-secondary); cursor: pointer;
}
.sev-notification-btn:hover { background: var(--primary-soft); color: var(--primary-ink); }
.sev-notification-btn svg { width: 1.125rem; height: 1.125rem; }
.sev-notification-btn__badge { position: absolute; top: -0.1rem; right: -0.1rem; min-width: 1rem; height: 1rem; padding: 0 0.2rem; border-radius: 999px; background: var(--primary); color: #fff; font-size: 0.6rem; font-weight: 800; display: grid; place-items: center; }
.sev-notifications__panel { position: absolute; right: 0; top: calc(100% + 0.5rem); z-index: 50; width: min(19rem, calc(100vw - 2rem)); padding: 0.75rem; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); }
.sev-notifications__head { display: flex; justify-content: space-between; gap: 1rem; padding: 0.125rem 0.25rem 0.625rem; border-bottom: 1px solid var(--divider); }
.sev-notifications__head strong { font-size: var(--text-sm); }
.sev-notifications__head button { border: 0; background: transparent; color: var(--primary-ink); font: inherit; font-size: var(--text-xs); cursor: pointer; }
.sev-notifications__head button:disabled { color: var(--text-muted); cursor: default; }
.sev-notification { display: flex; gap: 0.625rem; width: 100%; padding: 0.7rem 0.25rem; border: 0; border-bottom: 1px solid var(--divider); background: transparent; text-align: left; cursor: pointer; }
.sev-notification:hover { background: var(--primary-soft); }
.sev-notification.is-read { opacity: .62; }
.sev-notification__dot { width: 0.45rem; height: 0.45rem; margin-top: 0.3rem; flex: 0 0 0.45rem; border-radius: 50%; background: var(--primary); }
.sev-notification strong, .sev-notification small { display: block; }
.sev-notification strong { font-size: var(--text-xs); color: var(--text-primary); }
.sev-notification small { margin-top: 0.15rem; color: var(--text-muted); font-size: 0.68rem; line-height: 1.4; }
.sev-notifications__empty { margin: 0; padding: .75rem .25rem .25rem; color: var(--text-muted); font-size: var(--text-xs); }

.sev-user-btn {
  display: inline-flex; align-items: center; gap: var(--space-sm);
  background: transparent; border: 1px solid var(--border);
  border-radius: var(--radius-doc);
  padding: 0.125rem 0.5rem 0.125rem 0.125rem;
  cursor: pointer; min-height: 2.375rem;
  font-family: var(--font-sans);
  transition: border-color var(--transition-fast), box-shadow var(--transition-fast), background var(--transition-fast);
}
.sev-user-btn:hover { border-color: var(--rule-strong); background: var(--surface-muted); }
.sev-user-btn__text {
  display: flex; flex-direction: column; align-items: flex-start;
  line-height: 1.2; min-width: 0; text-align: left;
}
.sev-user-btn__text strong {
  font-size: var(--text-sm); font-weight: var(--font-semibold); color: var(--text-primary);
  max-width: 9rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.sev-user-btn__text small { font-size: 0.6875rem; color: var(--text-muted); }
.sev-avatar {
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.75rem; height: 1.75rem; flex-shrink: 0;
  border-radius: var(--radius-doc);
  background: var(--primary);
  color: #fff;
  font-size: var(--text-xs); font-weight: var(--font-extrabold);
}
.sev-avatar--photo { object-fit: cover; }

.sev-user-card {
  padding: 0.5rem 0.75rem;
  border-bottom: 1px solid var(--divider);
  margin-bottom: var(--space-xs);
}
.sev-user-card small { font-size: var(--text-xs); color: var(--text-muted); overflow-wrap: anywhere; }

@media (max-width: 760px) {
  .sev-topbar {
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas: 'brand actions' 'nav nav';
    gap: 0.35rem 0.65rem;
    padding: 0.55rem 0.75rem 0.45rem;
  }
  .sev-topbar__brand { min-width: 0; overflow: hidden; }
  .sev-topbar__brand :deep(.sev-brandmark__text) { min-width: 0; }
  .sev-topbar__brand :deep(.sev-brandmark__title),
  .sev-topbar__brand :deep(.sev-brandmark__subtitle) { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .sev-topbar__nav {
    justify-content: flex-start;
    gap: 0.25rem;
    margin: 0 -0.75rem;
    padding: 0.15rem 0.75rem 0.25rem;
    scroll-padding-inline: 0.75rem;
    overscroll-behavior-inline: contain;
    -webkit-overflow-scrolling: touch;
  }
  .sev-topbar__nav-link { min-height: 2.25rem; padding-inline: 0.7rem; }
  .sev-notification-btn { color: var(--text-secondary); }
  .sev-notification-btn:hover { background: var(--primary-soft); color: var(--primary); }
  .sev-user-btn__text { display: none; }
  .sev-user-btn { width: 2.75rem; height: 2.75rem; justify-content: center; border-color: transparent; padding: 0.125rem; background: transparent; }
}

@media (max-width: 380px) {
  .sev-topbar { padding-inline: 0.55rem; }
  .sev-topbar__right { gap: 0.25rem; }
  .sev-topbar__nav { margin-inline: -0.55rem; padding-inline: 0.55rem; }
}
</style>
