<script setup>
import { Inbox, Plus, Send } from 'lucide-vue-next'
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const quickActionsOpen = ref(false)
const visible = computed(() => auth.hasRole('staf_tu') && !['surat-masuk-detail', 'surat-keluar-detail'].includes(route.name))
</script>

<template>
  <div v-if="visible" class="sev-quick-actions" :class="{ 'is-open': quickActionsOpen }">
    <Transition name="sev-quick-menu">
      <nav v-if="quickActionsOpen" id="quick-actions-menu" class="sev-quick-actions__menu" aria-label="Aksi cepat">
        <router-link v-if="!['surat-keluar', 'surat-keluar-baru'].includes(route.name)" to="/app/surat-keluar/baru" class="sev-quick-actions__option" @click="quickActionsOpen = false">
          <Send class="sev-quick-actions__icon" aria-hidden="true" />
          <span>Buat Surat Keluar</span>
        </router-link>
        <router-link v-if="!['surat-masuk', 'surat-masuk-baru'].includes(route.name)" to="/app/surat-masuk/baru" class="sev-quick-actions__option" @click="quickActionsOpen = false">
          <Inbox class="sev-quick-actions__icon" aria-hidden="true" />
          <span>Catat Surat Masuk</span>
        </router-link>
      </nav>
    </Transition>
    <button
      type="button"
      class="sev-quick-actions__toggle"
      :aria-expanded="quickActionsOpen.toString()"
      aria-controls="quick-actions-menu"
      aria-label="Buka aksi cepat"
      @click="quickActionsOpen = !quickActionsOpen"
    >
      <Plus aria-hidden="true" />
    </button>
  </div>
</template>

<style scoped>
.sev-quick-actions {
  position: fixed;
  right: 1.5rem;
  bottom: 1.5rem;
  z-index: 20;
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 0.75rem;
}
.sev-quick-actions__menu { display: flex; flex-direction: column; align-items: flex-end; gap: 0.5rem; }
.sev-quick-actions__option {
  display: inline-flex;
  align-items: center;
  gap: 0.625rem;
  min-height: 2.625rem;
  padding: 0.625rem 0.875rem;
  border: 1px solid var(--primary-border);
  border-radius: 999px;
  background: var(--surface);
  color: var(--text-primary);
  box-shadow: var(--shadow-doc);
  font-size: var(--text-sm);
  font-weight: var(--font-bold);
  text-decoration: none;
  white-space: nowrap;
}
.sev-quick-actions__option:hover { border-color: var(--primary); background: var(--primary-soft); color: var(--primary-ink); text-decoration: none; }
.sev-quick-actions__icon { width: 1rem; height: 1rem; color: var(--primary); }
.sev-quick-actions__toggle {
  display: grid;
  place-items: center;
  width: 3.5rem;
  height: 3.5rem;
  border: 2px solid var(--surface);
  border-radius: 50%;
  background: #8bb5e8;
  color: #244a7d;
  box-shadow: 0 0.5rem 1.25rem rgb(79 127 206 / 0.3);
  cursor: pointer;
  transition: background var(--transition-fast), transform var(--transition-fast), box-shadow var(--transition-fast);
}
.sev-quick-actions__toggle:hover { background: #79a6df; box-shadow: 0 0.625rem 1.5rem rgb(79 127 206 / 0.36); }
.sev-quick-actions__toggle svg { width: 1.5rem; height: 1.5rem; transition: transform var(--transition-fast); }
.sev-quick-actions.is-open .sev-quick-actions__toggle svg { transform: rotate(45deg); }
.sev-quick-menu-enter-active, .sev-quick-menu-leave-active { transition: opacity 160ms ease, transform 160ms ease; transform-origin: bottom right; }
.sev-quick-menu-enter-from, .sev-quick-menu-leave-to { opacity: 0; transform: translateY(0.5rem) scale(0.96); }
@media (max-width: 640px) {
  .sev-quick-actions { right: 1rem; bottom: 1rem; }
  .sev-quick-actions__toggle { width: 3.25rem; height: 3.25rem; }
}
</style>
