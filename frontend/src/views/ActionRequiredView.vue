<script setup>
import { onMounted, ref } from 'vue'
import { listLetters } from '@/api/letters'
import { listOutgoingLetters } from '@/api/outgoing'
import { toApiError } from '@/api/client'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
import AppButton from '@/components/AppButton.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { LETTER_STATUS, formatDateId } from '@/views/letters/labels'
import { OUTGOING_STATUS, formatDateId as formatOutgoingDate } from '@/views/outgoing/labels'

const loading = ref(true)
const error = ref('')
const incoming = ref([])
const outgoing = ref([])

async function loadActions() {
  loading.value = true
  error.value = ''
  try {
    const [incomingResponse, outgoingResponse] = await Promise.all([
      listLetters({ status: 'verified', per_page: 100 }),
      listOutgoingLetters({ status: 'reviewed', per_page: 100 }),
    ])
    incoming.value = incomingResponse.data.data ?? []
    outgoing.value = outgoingResponse.data.data ?? []
  } catch (requestError) {
    error.value = toApiError(requestError).message
  } finally {
    loading.value = false
  }
}

onMounted(loadActions)
</script>

<template>
  <div class="sev-page sev-actions">
    <PageHeader
      title="Perlu Tindakan"
      description="Surat yang membutuhkan disposisi atau keputusan Anda."
    />

    <div v-if="loading" class="sev-loading">Memuat daftar tindakan...</div>
    <EmptyState v-else-if="error" title="Gagal memuat tindakan" :description="error">
      <template #action><AppButton variant="primary" @click="loadActions">Coba lagi</AppButton></template>
    </EmptyState>
    <EmptyState
      v-else-if="!incoming.length && !outgoing.length"
      title="Tidak ada tindakan"
      description="Semua surat yang ditugaskan sudah ditindaklanjuti."
    />

    <template v-else>
      <section v-if="incoming.length" class="sev-actions__section" aria-labelledby="incoming-actions-title">
        <h2 id="incoming-actions-title" class="sev-section-title">Surat Masuk Membutuhkan Disposisi</h2>
        <ul class="sev-actions__list">
          <li v-for="item in incoming" :key="`incoming-${item.id}`" class="sev-actions__item">
            <div class="sev-actions__main">
              <span class="sev-doc-number">{{ item.letter_number }}</span>
              <strong>{{ item.subject }}</strong>
              <small>{{ item.sender }} · {{ formatDateId(item.received_date) }}</small>
            </div>
            <StatusBadge :tone="LETTER_STATUS[item.status]?.tone ?? 'neutral'">
              {{ LETTER_STATUS[item.status]?.label ?? item.status }}
            </StatusBadge>
            <AppButton variant="ghost" size="sm" :to="`/app/surat-masuk/${item.id}`">Buka</AppButton>
          </li>
        </ul>
      </section>

      <section v-if="outgoing.length" class="sev-actions__section" aria-labelledby="outgoing-actions-title">
        <h2 id="outgoing-actions-title" class="sev-section-title">Surat Keluar Menunggu Persetujuan</h2>
        <ul class="sev-actions__list">
          <li v-for="item in outgoing" :key="`outgoing-${item.id}`" class="sev-actions__item">
            <div class="sev-actions__main">
              <span class="sev-doc-number">{{ item.registration_number }}</span>
              <strong>{{ item.subject }}</strong>
              <small>{{ item.creator?.name ?? 'Pembuat tidak tersedia' }} · {{ formatOutgoingDate(item.created_at) }}</small>
            </div>
            <StatusBadge :tone="OUTGOING_STATUS[item.status]?.tone ?? 'neutral'">
              {{ OUTGOING_STATUS[item.status]?.label ?? item.status }}
            </StatusBadge>
            <AppButton variant="ghost" size="sm" :to="`/app/surat-keluar/${item.id}`">Buka</AppButton>
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>

<style scoped>
.sev-actions { gap: var(--space-lg); }
.sev-actions__section { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-actions__list { list-style: none; margin: 0; padding: 0; border: 1px solid var(--border); border-radius: var(--radius-doc); background: var(--surface); }
.sev-actions__item { display: flex; align-items: center; gap: var(--space-sm); padding: var(--space-sm) var(--space-md); }
.sev-actions__item + .sev-actions__item { border-top: 1px solid var(--divider); }
.sev-actions__main { display: flex; flex-direction: column; gap: 0.125rem; min-width: 0; flex: 1; }
.sev-actions__main strong { overflow-wrap: anywhere; }
.sev-actions__main small { color: var(--text-muted); }
.sev-loading { color: var(--text-muted); padding: var(--space-lg) 0; }
@media (max-width: 640px) {
  .sev-actions__item { align-items: flex-start; flex-wrap: wrap; }
  .sev-actions__item .sev-badge { margin-left: auto; }
  .sev-actions__item .sev-button { width: 100%; }
}
</style>
