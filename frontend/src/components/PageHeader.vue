<script setup>
import { ArrowLeft } from 'lucide-vue-next'

defineProps({
  title: { type: String, required: true },
  description: { type: String, default: '' },
  breadcrumb: { type: Array, default: () => [] },
  backTo: { type: [String, Object], default: null },
})
</script>

<template>
  <div class="sev-page-header">
    <div class="sev-page-header__main">
      <nav v-if="breadcrumb.length" class="sev-breadcrumb" aria-label="Breadcrumb">
        <ol>
          <li v-for="(item, i) in breadcrumb" :key="i">
            <router-link v-if="item.to && i < breadcrumb.length - 1" :to="item.to">{{ item.label }}</router-link>
            <span v-else aria-current="page">{{ item.label }}</span>
            <span v-if="i < breadcrumb.length - 1" class="sev-breadcrumb__sep" aria-hidden="true">/</span>
          </li>
        </ol>
      </nav>
      <div class="sev-page-header__title-row">
        <router-link v-if="backTo" :to="backTo" class="sev-back" aria-label="Kembali">
          <ArrowLeft aria-hidden="true" />
        </router-link>
        <h1 class="sev-page-title">{{ title }}</h1>
      </div>
      <p v-if="description" class="sev-body sev-page-header__desc">{{ description }}</p>
    </div>
    <div v-if="$slots.actions" class="sev-page-header__actions">
      <slot name="actions" />
    </div>
  </div>
</template>

<style scoped>
.sev-page-header {
  display: flex; align-items: flex-start; justify-content: space-between;
  gap: var(--space-md); flex-wrap: wrap;
  margin-bottom: var(--space-lg);
}
.sev-page-header__main { min-width: 0; flex: 1 1 16rem; }
.sev-breadcrumb ol {
  display: flex; align-items: center; gap: 0.375rem; flex-wrap: wrap;
  list-style: none; margin: 0 0 var(--space-xs); padding: 0;
  font-size: var(--text-xs); color: var(--text-muted);
}
.sev-breadcrumb li { display: inline-flex; align-items: center; gap: 0.375rem; }
.sev-breadcrumb a { color: var(--text-muted); }
.sev-breadcrumb a:hover { color: var(--primary); }
.sev-breadcrumb__sep { color: var(--border); }
.sev-page-header__title-row { display: flex; align-items: center; gap: var(--space-sm); }
.sev-back {
  display: inline-flex; align-items: center; justify-content: center;
  width: 2.25rem; height: 2.25rem; flex-shrink: 0;
  border: 1px solid var(--border); border-radius: var(--radius-md);
  background: var(--surface); color: var(--text-secondary);
}
.sev-back:hover { color: var(--primary); border-color: var(--primary-border); text-decoration: none; }
.sev-back svg { width: 1.125rem; height: 1.125rem; }
.sev-page-header__desc { margin-top: var(--space-xs); max-width: 46rem; }
.sev-page-header__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; align-items: center; }
@media (max-width: 480px) {
  .sev-page-header__actions { width: 100%; }
  .sev-page-header__actions > * { flex: 1 1 auto; }
}
</style>
