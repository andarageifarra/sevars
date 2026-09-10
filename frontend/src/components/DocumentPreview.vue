<script setup>
import { FileText } from 'lucide-vue-next'

defineProps({
  title: { type: String, default: '' },
  fileUrl: { type: String, default: '' },
  meta: { type: Array, default: () => [] },
  emptyText: { type: String, default: 'Pratinjau dokumen akan tampil di sini.' },
})
</script>

<template>
  <div class="sev-doc sev-card">
    <div class="sev-doc__head">
      <div class="sev-doc__icon" aria-hidden="true"><FileText /></div>
      <div class="sev-doc__head-text">
        <h3 class="sev-card-title">{{ title || 'Dokumen' }}</h3>
        <dl v-if="meta.length" class="sev-doc__meta">
          <div v-for="(item, i) in meta" :key="i" class="sev-doc__meta-row">
            <dt>{{ item.label }}</dt>
            <dd>{{ item.value }}</dd>
          </div>
        </dl>
      </div>
      <div v-if="$slots.actions" class="sev-doc__actions">
        <slot name="actions" />
      </div>
    </div>
    <div class="sev-doc__body">
      <iframe
        v-if="fileUrl"
        :src="fileUrl"
        class="sev-doc__frame"
        title="Pratinjau dokumen"
      />
      <p v-else class="sev-caption">{{ emptyText }}</p>
    </div>
  </div>
</template>

<style scoped>
.sev-doc { overflow: hidden; min-width: 0; }
.sev-doc__head {
  display: flex; gap: var(--space-md); align-items: flex-start;
  padding: var(--space-lg);
  border-bottom: 1px solid var(--divider);
}
.sev-doc__icon {
  display: inline-flex; align-items: center; justify-content: center;
  width: 2.75rem; height: 2.75rem; flex-shrink: 0;
  border-radius: var(--radius-lg);
  background: var(--primary-soft); color: var(--primary);
}
.sev-doc__icon svg { width: 1.375rem; height: 1.375rem; }
.sev-doc__head-text { flex: 1; min-width: 0; }
.sev-doc__meta { margin: var(--space-sm) 0 0; display: flex; flex-direction: column; gap: 0.25rem; }
.sev-doc__meta-row { display: flex; gap: var(--space-sm); font-size: var(--text-sm); }
.sev-doc__meta-row dt { color: var(--text-muted); min-width: 7rem; }
.sev-doc__meta-row dd { margin: 0; color: var(--text-primary); min-width: 0; overflow-wrap: anywhere; }
.sev-doc__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; }
.sev-doc__body { padding: var(--space-lg); background: var(--surface-muted); min-height: 12rem; }
.sev-doc__frame { width: 100%; height: 32rem; border: 1px solid var(--border); border-radius: var(--radius-md); background: #fff; }
@media (max-width: 768px) {
  .sev-doc__frame { height: 24rem; }
  .sev-doc__meta-row { flex-direction: column; gap: 0; }
  .sev-doc__meta-row dt { min-width: 0; }
}
</style>
