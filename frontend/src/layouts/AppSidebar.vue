<script setup>
import { ChevronsLeft, X } from 'lucide-vue-next'
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import BrandMark from '@/components/BrandMark.vue'
import { useAuthStore } from '@/stores/auth'
import { NAV_SECTIONS, userInitials } from './nav'

defineProps({
  collapsed: { type: Boolean, default: false },
  mobileOpen: { type: Boolean, default: false },
})

defineEmits(['close-mobile', 'toggle-collapse'])

const auth = useAuthStore()
const route = useRoute()

const visibleSections = computed(() =>
  NAV_SECTIONS.map((section) => ({
    ...section,
    items: section.items.filter((item) => auth.hasRole(...item.roles)),
  })).filter((section) => section.items.length > 0),
)

const initials = computed(() => userInitials(auth.user?.name))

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
      <span class="sev-brand__rule" aria-hidden="true" />
      <BrandMark
        variant="lockup"
        theme="light"
        size="sm"
        to="/app/dashboard"
        :show-text="!collapsed || mobileOpen"
      />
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
        <p class="sev-nav__heading" aria-hidden="true">
          <span>{{ section.label }}</span>
        </p>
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
              <span class="sev-nav__tick" aria-hidden="true" />
              <component :is="item.icon" class="sev-nav__icon" aria-hidden="true" />
              <span class="sev-nav__label">{{ item.label }}</span>
              <span v-if="isActive(item.to)" class="sev-nav__here" aria-hidden="true">●</span>
            </router-link>
          </li>
        </ul>
      </div>
    </nav>

    <div class="sev-sidebar__footer">
      <router-link
        to="/app/profil"
        class="sev-profile"
        :aria-label="`Profil ${auth.user?.name ?? ''}`.trim()"
        :title="collapsed ? (auth.user?.name ?? 'Profil') : 'Profil saya'"
        @click="$emit('close-mobile')"
      >
        <img v-if="auth.user?.profile_photo_url" :src="auth.user.profile_photo_url" alt="" class="sev-profile__avatar sev-profile__avatar--photo" @error="$event.currentTarget.remove()" />
        <span v-else class="sev-profile__avatar" aria-hidden="true">{{ initials }}</span>
      </router-link>
      <button
        type="button"
        class="sev-collapse-btn"
        :aria-label="collapsed ? 'Bentangkan navigasi' : 'Ciutkan navigasi'"
        :aria-expanded="(!collapsed).toString()"
        @click="$emit('toggle-collapse')"
      >
        <ChevronsLeft class="sev-collapse-btn__icon" :class="{ 'is-flipped': collapsed }" aria-hidden="true" />
        <span class="sev-collapse-btn__label">Ciutkan</span>
      </button>
    </div>
  </aside>
</template>

<style scoped>
.sev-sidebar-overlay {
  position: fixed; inset: 0; z-index: 40;
  background: rgb(43 66 97 / 0.22);
}
.sev-sidebar {
  position: fixed; inset: 0 auto 0 0; z-index: 41;
  width: var(--sidebar-width);
  background: var(--sidebar);
  color: var(--sidebar-text);
  display: flex; flex-direction: column;
  transform: translateX(-100%);
  transition: transform var(--transition-normal), width var(--transition-normal);
  border-right: 1px solid var(--sidebar-rule);
  box-shadow: 8px 0 24px rgb(31 41 55 / 0.035);
}
.sev-sidebar.is-mobile-open { transform: translateX(0); }

.sev-brand {
  position: relative;
  display: flex; align-items: center; gap: var(--space-sm);
  padding: 0 0.75rem;
  min-height: 4rem;
  padding-inline: 1rem;
  border-bottom: 1px solid var(--sidebar-rule);
  flex-shrink: 0;
}
.sev-brand__rule {
  position: absolute;
  left: 0; top: 0; bottom: 0;
  width: 0;
  background: transparent;
}
.sev-brand .sev-brandmark {
  flex: 1 1 auto;
  min-width: 0;
}
.sev-brand__close {
  margin-left: auto;
  display: inline-flex; align-items: center; justify-content: center;
  width: 2.25rem; height: 2.25rem; flex-shrink: 0;
  border: 0; border-radius: var(--radius-md);
  background: transparent; color: var(--sidebar-text); cursor: pointer;
  transition: background var(--transition-fast), color var(--transition-fast);
}
.sev-brand__close:hover { background: var(--sidebar-hover); color: var(--sidebar-text); }
.sev-brand__close svg { width: 1.125rem; height: 1.125rem; }

.sev-nav { flex: 1; overflow-y: auto; padding: 1.125rem 0.75rem; }
.sev-nav__section + .sev-nav__section { margin-top: 1.25rem; }
.sev-nav__heading {
  margin: 0 0 0.5rem; padding: 0 0.75rem;
  display: flex; align-items: center; gap: var(--space-sm);
  font-size: 0.625rem; font-weight: var(--font-bold);
  text-transform: uppercase; letter-spacing: var(--tracking-ultra);
  color: #8792a2;
}
.sev-nav__heading::after {
  content: '';
  flex: 1;
  border-top: 1px solid var(--sidebar-rule);
}
.sev-nav ul { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 0.25rem; }
.sev-nav__link {
  position: relative;
  display: flex; align-items: center; gap: var(--space-sm);
  padding: 0.625rem 0.75rem;
  border-radius: 0.625rem;
  border: 1px solid transparent;
  color: var(--sidebar-text);
  font-size: var(--text-sm); font-weight: var(--font-medium);
  min-height: 2.75rem;
  transition: background var(--transition-fast), color var(--transition-fast), border-color var(--transition-fast);
}
.sev-nav__link:hover { background: var(--sidebar-hover); color: var(--sidebar-text); text-decoration: none; }
.sev-nav__tick {
  position: absolute;
  left: 0;
  top: 0.45rem;
  bottom: 0.45rem;
  width: 0;
  background: transparent;
}
.sev-nav__link.is-active {
  background: var(--sidebar-active-soft);
  border-color: var(--primary-border);
  color: var(--sidebar-active-text);
  font-weight: var(--font-bold);
}
.sev-nav__link.is-active .sev-nav__tick {
  background: transparent;
  box-shadow: none;
}
.sev-nav__icon { width: 1.125rem; height: 1.125rem; flex-shrink: 0; }
.sev-nav__link.is-active .sev-nav__icon { color: var(--sidebar-active-text); }
.sev-nav__label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; flex: 1; }
.sev-nav__here { display: none; }

.sev-sidebar__footer {
  padding: 0.875rem 0.625rem;
  border-top: 1px solid var(--sidebar-rule);
  display: flex;
  flex-direction: column;
  gap: var(--space-xs);
  background: var(--sidebar-deep);
}
.sev-profile {
  display: flex; align-items: center; justify-content: center;
  padding: var(--space-xs);
  border-radius: var(--radius-doc);
  border: 1px solid transparent;
  min-height: 2.375rem;
  transition: background var(--transition-fast), border-color var(--transition-fast);
}
.sev-profile:hover { background: var(--sidebar-hover); border-color: var(--border); text-decoration: none; }
.sev-profile__avatar {
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.75rem; height: 1.75rem; flex-shrink: 0;
  border-radius: var(--radius-doc);
  background: var(--accent-soft);
  border: 1px solid var(--accent-border);
  color: var(--accent-strong);
  font-size: var(--text-xs); font-weight: var(--font-extrabold);
}
.sev-profile__avatar--photo { object-fit: cover; }
.sev-collapse-btn {
  display: none;
  align-items: center; gap: var(--space-sm);
  width: 100%;
  padding: 0.375rem 0.75rem;
  border: 0; border-radius: var(--radius-md);
  background: transparent; color: var(--sidebar-text-dim);
  font-size: var(--text-xs); font-weight: var(--font-medium); cursor: pointer;
  transition: background var(--transition-fast), color var(--transition-fast);
}
.sev-collapse-btn:hover { background: var(--sidebar-hover); color: var(--sidebar-text); }
.sev-collapse-btn__icon { width: 1rem; height: 1rem; transition: transform var(--transition-fast); }
.sev-collapse-btn__icon.is-flipped { transform: rotate(180deg); }

@media (max-width: 767px), (hover: none) and (pointer: coarse) and (max-width: 1199px) {
  .sev-sidebar,
  .sev-sidebar-overlay { display: none; }
}

@media (min-width: 768px) and (max-width: 1199.5px) and (hover: hover) and (pointer: fine) {
  .sev-sidebar { transform: none; width: var(--sidebar-collapsed-width); }
  .sev-sidebar .sev-brand { justify-content: center; padding: 0 var(--space-xs); }
  .sev-sidebar .sev-brand .sev-brandmark { flex: 0 0 auto; }
  .sev-sidebar .sev-brand :deep(.sev-brandmark__text),
  .sev-sidebar .sev-nav__heading,
  .sev-sidebar .sev-nav__label,
  .sev-sidebar .sev-nav__here,
  .sev-sidebar .sev-collapse-btn__label,
  .sev-sidebar .sev-brand__close { display: none; }
  .sev-sidebar .sev-nav__link { justify-content: center; padding: 0.4375rem 0; }
  .sev-sidebar .sev-profile { justify-content: center; }
  .sev-sidebar .sev-sidebar__footer { align-items: stretch; }
  .sev-sidebar .sev-collapse-btn { display: none; }
  .sev-sidebar.is-mobile-open { width: var(--sidebar-width); }
  .sev-sidebar.is-mobile-open .sev-brand { justify-content: flex-start; padding: 0 var(--space-md); }
  .sev-sidebar.is-mobile-open .sev-brand .sev-brandmark { flex: 1 1 auto; }
  .sev-sidebar.is-mobile-open .sev-brand :deep(.sev-brandmark__text) { display: flex; }
  .sev-sidebar.is-mobile-open .sev-brand__close { display: inline-flex; }
  .sev-sidebar.is-mobile-open .sev-nav__heading { display: flex; }
  .sev-sidebar.is-mobile-open .sev-nav__label,
  .sev-sidebar.is-mobile-open .sev-nav__here { display: flex; }
  .sev-sidebar.is-mobile-open .sev-nav__link { justify-content: flex-start; padding: 0.4375rem 0.75rem 0.4375rem 0.875rem; }
  .sev-sidebar.is-mobile-open .sev-profile { justify-content: flex-start; }
}

@media (min-width: 1200px) {
  .sev-sidebar { position: sticky; top: 0; height: 100svh; transform: none; }
  .sev-sidebar-overlay { display: none; }
  .sev-brand__close { display: none; }
  .sev-collapse-btn { display: inline-flex; }
  .sev-sidebar.is-collapsed { width: var(--sidebar-collapsed-width); }
  .sev-sidebar.is-collapsed .sev-brand { justify-content: center; padding: 0 var(--space-xs); }
  .sev-sidebar.is-collapsed .sev-brand .sev-brandmark { flex: 0 0 auto; }
  .sev-sidebar.is-collapsed .sev-nav__heading,
  .sev-sidebar.is-collapsed .sev-nav__label,
  .sev-sidebar.is-collapsed .sev-nav__here,
  .sev-sidebar.is-collapsed .sev-collapse-btn__label { display: none; }
  .sev-sidebar.is-collapsed .sev-nav__link { justify-content: center; }
  .sev-sidebar.is-collapsed .sev-profile { justify-content: center; }
  .sev-sidebar.is-collapsed .sev-collapse-btn { justify-content: center; }
}
</style>
