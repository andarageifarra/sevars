<script setup>
import AppSkeleton from './AppSkeleton.vue'
import EmptyState from './EmptyState.vue'
import MobileDataCard from './MobileDataCard.vue'

defineProps({
  columns: { type: Array, default: () => [] },
  rows: { type: Array, default: () => [] },
  rowKey: { type: String, default: 'id' },
  loading: { type: Boolean, default: false },
  emptyTitle: { type: String, default: 'Belum ada data' },
  emptyDescription: { type: String, default: 'Data akan tampil di sini setelah tersedia.' },
  cardTitleKey: { type: String, default: '' },
  caption: { type: String, default: '' },
})
</script>

<template>
  <div class="sev-table-wrap">
    <p v-if="caption" class="sev-caption">{{ caption }}</p>

    <!-- Desktop / tablet: ledger table -->
    <div class="sev-table-scroll" :class="{ 'sev-table-scroll--cards': $slots.card }">
      <table class="sev-table">
        <caption v-if="caption" class="sr-only">{{ caption }}</caption>
        <thead>
          <tr>
            <th
              v-for="col in columns"
              :key="col.key"
              scope="col"
              :class="`is-${col.align || 'left'}`"
            >
              {{ col.label }}
            </th>
            <th v-if="$slots.actions" scope="col" class="is-right">Aksi</th>
          </tr>
        </thead>
        <tbody v-if="loading">
          <tr v-for="n in 4" :key="n">
            <td :colspan="columns.length + ($slots.actions ? 1 : 0)">
              <AppSkeleton height="0.875rem" />
            </td>
          </tr>
        </tbody>
        <tbody v-else-if="rows.length">
          <tr v-for="row in rows" :key="row[rowKey]">
            <td v-for="col in columns" :key="col.key" :class="`is-${col.align || 'left'}`">
              <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                {{ row[col.key] }}
              </slot>
            </td>
            <td v-if="$slots.actions" class="is-right">
              <slot name="actions" :row="row" />
            </td>
          </tr>
        </tbody>
      </table>
      <div v-if="!loading && !rows.length" class="sev-table__empty">
        <EmptyState :title="emptyTitle" :description="emptyDescription">
          <template v-if="$slots.emptyAction" #action><slot name="emptyAction" /></template>
        </EmptyState>
      </div>
    </div>

    <!-- Mobile: cards -->
    <div v-if="$slots.card && !loading && rows.length" class="sev-table-cards">
      <slot name="card" :rows="rows" />
    </div>
    <div v-if="$slots.card && loading" class="sev-table-cards">
      <MobileDataCard
        v-for="n in 3"
        :key="n"
        title="Memuat…"
        :fields="[{ label: 'Memuat', value: '' }]"
      />
    </div>
  </div>
</template>

<style scoped>
.sr-only {
  position: absolute; width: 1px; height: 1px;
  clip-path: inset(50%); overflow: hidden; white-space: nowrap;
}
.sev-table-wrap { display: flex; flex-direction: column; gap: var(--space-xs); min-width: 0; }
.sev-caption { margin: 0; font-size: var(--text-sm); color: var(--text-muted); }
.sev-table-scroll {
  overflow-x: auto;
  background: var(--surface);
  border: 1px solid var(--border);
  border-top: 1px solid var(--border);
  border-radius: var(--radius-doc);
  box-shadow: var(--shadow-sm);
}
.sev-table { width: 100%; min-width: 44rem; border-collapse: collapse; font-size: var(--text-sm); }
.sev-table th {
  text-align: left;
  font-size: 0.625rem;
  font-weight: var(--font-extrabold);
  text-transform: uppercase;
  letter-spacing: var(--tracking-ultra);
  color: var(--text-secondary);
  background: #f8fafc;
  padding: 0.5rem 0.75rem;
  border-bottom: 1px solid var(--border);
  white-space: nowrap;
}
.sev-table td {
  padding: 0.5625rem 0.75rem;
  border-bottom: 1px solid var(--divider);
  color: var(--text-primary);
  vertical-align: middle;
}
.sev-table tbody tr:last-child td { border-bottom: 0; }
.sev-table tbody tr { position: relative; }
.sev-table tbody tr:hover { background: var(--primary-soft); }
.sev-table tbody tr:hover td:first-child { box-shadow: inset 3px 0 0 var(--accent-tick); }
.sev-table .is-right { text-align: right; }
.sev-table .is-center { text-align: center; }
.sev-table__empty { padding: var(--space-md); }
.sev-table-cards { display: none; flex-direction: column; gap: var(--space-sm); }

@media (max-width: 767px) {
  .sev-table-scroll--cards { display: none; }
  .sev-table-cards { display: flex; }
}
</style>
