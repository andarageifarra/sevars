<script setup>
import { FileText } from 'lucide-vue-next'

defineProps({
  title: { type: String, default: '' },
  refNumber: { type: String, default: '' },
  fileUrl: { type: String, default: '' },
  meta: { type: Array, default: () => [] },
  emptyText: { type: String, default: 'Pratinjau dokumen akan tampil di sini.' },
})
</script>

<template>
  <div class="sev-doc">
    <div class="sev-doc__head">
      <div class="sev-doc__seal" aria-hidden="true"><FileText /></div>
      <div class="sev-doc__head-text">
        <p class="sev-doc__kicker">Naskah dokumen</p>
        <h3 class="sev-doc__title">{{ title || 'Dokumen' }}</h3>
        <p v-if="refNumber" class="sev-doc-number">{{ refNumber }}</p>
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
      <p v-else class="sev-doc__empty">{{ emptyText }}</p>
      <div v-if="$slots.default" class="sev-doc__paper">
        <slot />
      </div>
    </div>
  </div>
</template>

<style scoped>
.sev-doc {
  overflow: hidden; min-width: 0;
  background: var(--paper);
  border: 1px solid var(--doc-frame);
  border-top: 3px solid var(--ink);
  border-radius: var(--radius-doc);
  box-shadow: var(--shadow-doc);
}
.sev-doc__head {
  display: flex; gap: var(--space-md); align-items: flex-start;
  padding: var(--space-lg);
  border-bottom: 1px solid var(--divider);
  background: var(--paper-muted);
}
.sev-doc__seal {
  display: inline-flex; align-items: center; justify-content: center;
  width: 2.5rem; height: 2.5rem; flex-shrink: 0;
  border-radius: var(--radius-doc);
  background: var(--ink); color: var(--accent-tick);
  border-top: 2px solid var(--accent-tick);
}
.sev-doc__seal svg { width: 1.25rem; height: 1.25rem; }
.sev-doc__head-text { flex: 1; min-width: 0; }
.sev-doc__kicker {
  margin: 0 0 0.125rem;
  font-size: 0.625rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--accent-strong);
}
.sev-doc__title {
  margin: 0;
  font-size: var(--text-lg); font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-tight); line-height: var(--leading-snug);
  color: var(--text-primary); overflow-wrap: anywhere;
}
.sev-doc__meta { margin: var(--space-sm) 0 0; display: flex; flex-direction: column; }
.sev-doc__meta-row { display: flex; gap: var(--space-md); font-size: var(--text-sm); padding: 0.25rem 0; border-top: 1px solid var(--divider); }
.sev-doc__meta-row dt {
  font-size: 0.625rem; font-weight: var(--font-bold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--text-muted); min-width: 8rem; padding-top: 0.1875rem;
}
.sev-doc__meta-row dd { margin: 0; color: var(--text-primary); font-weight: var(--font-medium); min-width: 0; overflow-wrap: anywhere; }
.sev-doc__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; }
.sev-doc__body { padding: var(--space-lg); background: var(--surface-muted); min-height: 12rem; }
.sev-doc__frame { width: 100%; height: 32rem; border: 1px solid var(--doc-frame); border-radius: var(--radius-doc); background: #fff; }
.sev-doc__empty { margin: 0 0 var(--space-md); font-size: var(--text-sm); color: var(--text-muted); }
.sev-doc__paper {
  background: #fff;
  border: 1px solid var(--doc-frame);
  border-radius: var(--radius-doc);
  padding: var(--space-xl);
  font-size: 0.9375rem;
  line-height: var(--leading-relaxed);
  color: var(--text-primary);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  box-shadow: var(--shadow-sm);
}
@media (max-width: 768px) {
  .sev-doc__frame { height: 24rem; }
  .sev-doc__body { padding: var(--space-md); }
  .sev-doc__paper { padding: var(--space-md); }
  .sev-doc__meta-row { flex-direction: column; gap: 0; }
  .sev-doc__meta-row dt { min-width: 0; }
}
</style>
