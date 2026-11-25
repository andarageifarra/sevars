<script setup>
import { ArrowLeft } from 'lucide-vue-next'

defineProps({
  title: { type: String, required: true },
  description: { type: String, default: '' },
  eyebrow: { type: String, default: '' },
  meta: { type: Array, default: () => [] },
  breadcrumb: { type: Array, default: () => [] },
  backTo: { type: [String, Object], default: null },
  hideTitle: { type: Boolean, default: false },
})
</script>

<template>
  <div v-if="!hideTitle || description || eyebrow || meta.length || breadcrumb.length || $slots.actions" class="sev-page-header">
    <div v-if="!hideTitle || description || eyebrow || meta.length || breadcrumb.length" class="sev-page-header__main">
      <nav v-if="breadcrumb.length" class="sev-breadcrumb" aria-label="Breadcrumb">
        <ol>
          <li v-for="(item, i) in breadcrumb" :key="i">
            <router-link v-if="item.to && i < breadcrumb.length - 1" :to="item.to">{{ item.label }}</router-link>
            <span v-else aria-current="page">{{ item.label }}</span>
            <span v-if="i < breadcrumb.length - 1" class="sev-breadcrumb__sep" aria-hidden="true">›</span>
          </li>
        </ol>
      </nav>
      <p v-if="eyebrow || $slots.eyebrow" class="sev-eyebrow sev-page-header__eyebrow">
        <slot name="eyebrow">{{ eyebrow }}</slot>
      </p>
      <div v-if="!hideTitle" class="sev-page-header__title-row">
        <router-link v-if="backTo" :to="backTo" class="sev-back" aria-label="Kembali">
          <ArrowLeft aria-hidden="true" />
        </router-link>
        <h1 class="sev-page-title">{{ title }}</h1>
      </div>
      <p v-if="description" class="sev-lead sev-page-header__desc">{{ description }}</p>
      <dl v-if="meta.length" class="sev-page-header__meta">
        <div v-for="(m, i) in meta" :key="i" class="sev-page-header__meta-item">
          <dt>{{ m.label }}</dt>
          <dd>{{ m.value }}</dd>
        </div>
      </dl>
    </div>
    <div v-if="$slots.actions" class="sev-page-header__actions">
      <slot name="actions" />
    </div>
  </div>
  <h1 v-if="hideTitle" class="sev-visually-hidden">{{ title }}</h1>
</template>

<style scoped>
.sev-page-header {
  display: flex; align-items: flex-start; justify-content: space-between;
  gap: var(--space-md); flex-wrap: wrap;
  padding-bottom: 0.625rem;
  border-bottom: 1px solid var(--border);
  margin-bottom: 0.625rem;
  position: relative;
}
.sev-page-header::after { display: none; }
.sev-page-header__main { min-width: 0; flex: 1 1 20rem; }
.sev-breadcrumb ol {
  display: flex; align-items: center; gap: 0.375rem; flex-wrap: wrap;
  list-style: none; margin: 0 0 var(--space-xs); padding: 0;
  font-size: var(--text-xs); color: var(--text-muted);
}
.sev-breadcrumb li { display: inline-flex; align-items: center; gap: 0.375rem; }
.sev-breadcrumb a { color: var(--text-muted); font-weight: var(--font-medium); }
.sev-breadcrumb a:hover { color: var(--primary); }
.sev-breadcrumb__sep { color: var(--rule-strong); }
.sev-page-header__eyebrow { margin-bottom: var(--space-xs); }
.sev-page-header__title-row { display: flex; align-items: center; gap: var(--space-sm); }
.sev-back {
  display: inline-flex; align-items: center; justify-content: center;
  width: 2rem; height: 2rem; flex-shrink: 0;
  border: 1px solid var(--border); border-radius: var(--radius-doc);
  background: var(--surface); color: var(--text-secondary);
}
.sev-back:hover { color: var(--primary); border-color: var(--primary-border); text-decoration: none; }
.sev-back svg { width: 1rem; height: 1rem; }
.sev-page-header__desc { margin-top: var(--space-xs); }
.sev-page-header__meta {
  display: flex; flex-wrap: wrap; gap: var(--space-sm) var(--space-md);
  margin: var(--space-sm) 0 0; padding: 0;
}
.sev-page-header__meta-item { display: flex; flex-direction: column; gap: 0.125rem; margin: 0; }
.sev-page-header__meta-item dt {
  font-size: 0.625rem; font-weight: var(--font-bold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--text-muted);
}
.sev-page-header__meta-item dd {
  margin: 0; font-size: var(--text-sm); font-weight: var(--font-semibold); color: var(--text-primary);
  font-family: var(--font-mono);
}
.sev-page-header__actions {
  display: flex; gap: var(--space-sm); flex-wrap: wrap; align-items: center;
  padding-top: 0.25rem;
}
@media (max-width: 480px) {
  .sev-page-header__actions { width: 100%; }
  .sev-page-header__actions > * { flex: 1 1 auto; }
}
</style>
