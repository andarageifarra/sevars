<script setup>
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'
import { computed } from 'vue'

const props = defineProps({
  currentPage: { type: Number, default: 1 },
  lastPage: { type: Number, default: 1 },
  perPage: { type: Number, default: 15 },
  total: { type: Number, default: 0 },
  from: { type: Number, default: null },
  to: { type: Number, default: null },
})

defineEmits(['page'])

const pages = computed(() => {
  const { currentPage, lastPage } = props
  const delta = 1
  const items = new Set([1, lastPage])
  for (let i = currentPage - delta; i <= currentPage + delta; i++) {
    if (i > 1 && i < lastPage) items.add(i)
  }
  return [...items].sort((a, b) => a - b)
})

const rangeText = computed(() => {
  if (!props.total) return 'Tidak ada data'
  return `Menampilkan ${props.from ?? 0}–${props.to ?? 0} dari ${props.total} data`
})
</script>

<template>
  <nav class="sev-pagination" aria-label="Navigasi halaman">
    <p class="sev-pagination__info">{{ rangeText }}</p>
    <div class="sev-pagination__controls">
      <button
        type="button"
        class="sev-page-btn"
        :disabled="currentPage <= 1"
        aria-label="Halaman sebelumnya"
        @click="$emit('page', currentPage - 1)"
      >
        <ChevronLeft aria-hidden="true" />
      </button>
      <button
        v-for="p in pages"
        :key="p"
        type="button"
        class="sev-page-btn sev-page-btn--num"
        :class="{ 'is-current': p === currentPage }"
        :aria-label="`Halaman ${p}`"
        :aria-current="p === currentPage ? 'page' : undefined"
        @click="$emit('page', p)"
      >
        {{ p }}
      </button>
      <button
        type="button"
        class="sev-page-btn"
        :disabled="currentPage >= lastPage"
        aria-label="Halaman berikutnya"
        @click="$emit('page', currentPage + 1)"
      >
        <ChevronRight aria-hidden="true" />
      </button>
    </div>
  </nav>
</template>

<style scoped>
.sev-pagination {
  display: flex; align-items: center; justify-content: space-between;
  gap: var(--space-md); flex-wrap: wrap;
}
.sev-pagination__info { margin: 0; font-size: var(--text-sm); color: var(--text-muted); }
.sev-pagination__controls { display: flex; align-items: center; gap: var(--space-xs); }
.sev-page-btn {
  display: inline-flex; align-items: center; justify-content: center;
  min-width: 2.25rem; height: 2.25rem; padding: 0 0.5rem;
  font-size: var(--text-sm); font-weight: var(--font-medium);
  color: var(--text-secondary);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  cursor: pointer;
  transition: border-color var(--transition-fast), color var(--transition-fast);
}
.sev-page-btn svg { width: 1rem; height: 1rem; }
.sev-page-btn:hover:not(:disabled) { border-color: var(--primary); color: var(--primary); }
.sev-page-btn:disabled { opacity: 0.45; cursor: not-allowed; }
.sev-page-btn--num.is-current { background: var(--primary); border-color: var(--primary); color: #fff; }
@media (max-width: 480px) {
  .sev-page-btn--num:not(.is-current) { display: none; }
}
</style>
