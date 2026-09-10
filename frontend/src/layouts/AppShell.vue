<script setup>
import { ref } from 'vue'
import { RouterView } from 'vue-router'
import AppSidebar from './AppSidebar.vue'
import AppTopbar from './AppTopbar.vue'

const collapsed = ref(false)
const mobileOpen = ref(false)
</script>

<template>
  <div class="sev-shell" :class="{ 'is-collapsed': collapsed }">
    <AppSidebar
      :collapsed="collapsed"
      :mobile-open="mobileOpen"
      @close-mobile="mobileOpen = false"
      @toggle-collapse="collapsed = !collapsed"
    />
    <div class="sev-shell__main">
      <AppTopbar @open-mobile="mobileOpen = true" />
      <main class="sev-shell__content" id="main-content">
        <div class="sev-shell__inner">
          <RouterView />
        </div>
      </main>
    </div>
  </div>
</template>

<style scoped>
.sev-shell { display: flex; min-height: 100svh; }
.sev-shell__main {
  flex: 1 1 auto;
  min-width: 0;
  display: flex;
  flex-direction: column;
}
.sev-shell__content {
  flex: 1;
  padding: var(--space-lg);
  min-width: 0;
}
.sev-shell__inner {
  max-width: var(--content-max-width);
  margin: 0 auto;
  width: 100%;
}
@media (min-width: 768px) and (max-width: 1023.5px) {
  /* Sidebar is a fixed icon rail in this range — offset content. */
  .sev-shell__main { margin-left: var(--sidebar-collapsed-width); }
}
@media (max-width: 768px) {
  .sev-shell__content { padding: var(--space-md); }
}
@media (max-width: 480px) {
  .sev-shell__content { padding: var(--space-md) var(--space-sm); }
}
</style>
