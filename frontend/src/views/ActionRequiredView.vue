<script setup>
import { computed, onMounted, ref } from 'vue'
import { listAssignedDispositions, listDispositionsForForwarding } from '@/api/letters'
import { listMySignatures, listOutgoingLetters, signSignature } from '@/api/outgoing'
import { toApiError } from '@/api/client'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
import AppButton from '@/components/AppButton.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { OUTGOING_STATUS, formatDateId as formatOutgoingDate } from '@/views/outgoing/labels'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const auth = useAuthStore()
const toast = useToastStore()
const loading = ref(true)
const error = ref('')
const outgoing = ref([])
const dispositions = ref([])
const dispositionsToForward = ref([])
const signatures = ref([])
const signingId = ref(null)
const isKepalaSekolah = computed(() => auth.hasRole('kepala_sekolah'))
const isKepalaTu = computed(() => auth.hasRole('kepala_tu'))
const hasActions = computed(() => outgoing.value.length
  || dispositions.value.length
  || dispositionsToForward.value.length
  || signatures.value.length)

async function loadAllPages(fetchPage, params = {}) {
  const items = []
  let page = 1
  let lastPage = 1
  do {
    const { data } = await fetchPage({ ...params, page, per_page: 100 })
    items.push(...(data.data ?? []))
    lastPage = data.meta?.last_page ?? 1
    page += 1
  } while (page <= lastPage)
  return items
}

async function loadActions() {
  loading.value = true
  error.value = ''
  try {
    const [outgoingItems, dispositionResponse, forwardResponse, signatureItems] = await Promise.all([
      isKepalaSekolah.value
        ? loadAllPages(listOutgoingLetters, { status: 'reviewed' })
        : auth.hasRole('staf_tu')
          ? Promise.all([
              loadAllPages(listOutgoingLetters, { status: 'draft' }),
              loadAllPages(listOutgoingLetters, { status: 'rejected' }),
          ]).then(([drafts, rejected]) => [...drafts, ...rejected])
          : Promise.resolve([]),
      listAssignedDispositions(),
      isKepalaTu.value ? listDispositionsForForwarding() : Promise.resolve({ data: { data: [] } }),
      loadAllPages(listMySignatures),
    ])
    outgoing.value = outgoingItems
    dispositions.value = dispositionResponse.data.data ?? []
    dispositionsToForward.value = forwardResponse.data.data ?? []
    signatures.value = signatureItems.filter((item) => item.is_turn && item.letter?.status === 'approved')
  } catch (requestError) {
    error.value = toApiError(requestError).message
  } finally {
    loading.value = false
  }
}

async function handleSign(signature) {
  if (signingId.value !== null) return
  signingId.value = signature.id
  try {
    const { data } = await signSignature(signature.id)
    toast.success(data.message ?? 'Tanda tangan internal dicatat.')
    await loadActions()
  } catch (requestError) {
    toast.error(toApiError(requestError).message)
  } finally {
    signingId.value = null
  }
}

onMounted(loadActions)
</script>

<template>
  <div class="sev-page sev-actions">
    <PageHeader
      title="Perlu Tindakan"
      hide-title
      :description="isKepalaSekolah
        ? 'Persetujuan surat keluar, disposisi, dan tanda tangan internal yang menjadi giliran Anda.'
        : isKepalaTu
          ? 'Disposisi yang harus diteruskan ke unit terkait dan tugas yang ditugaskan kepada Anda.'
          : 'Draf atau revisi surat keluar dan disposisi yang ditugaskan kepada Anda.'"
    />

    <div v-if="loading" class="sev-loading" role="status" aria-label="Memuat daftar tindakan" />
    <EmptyState v-else-if="error" title="Gagal memuat tindakan" :description="error">
      <template #action><AppButton variant="primary" @click="loadActions">Coba lagi</AppButton></template>
    </EmptyState>
    <EmptyState
      v-else-if="!hasActions"
      title="Tidak ada tindakan"
      description="Tidak ada tugas yang menunggu Anda saat ini."
    />

    <template v-else>
      <section v-if="outgoing.length" class="sev-actions__section" aria-labelledby="outgoing-actions-title">
        <h2 id="outgoing-actions-title" class="sev-section-title">
          {{ isKepalaSekolah ? 'Surat Keluar Menunggu Persetujuan' : 'Draf dan surat yang dikembalikan untuk perbaikan' }}
        </h2>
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
            <AppButton variant="ghost" size="sm" :to="`/app/surat-keluar/${item.id}`">Buka surat keluar</AppButton>
          </li>
        </ul>
      </section>

      <section v-if="dispositionsToForward.length" class="sev-actions__section" aria-labelledby="forward-actions-title">
        <h2 id="forward-actions-title" class="sev-section-title">Disposisi Menunggu Diteruskan</h2>
        <ul class="sev-actions__list">
          <li v-for="item in dispositionsToForward" :key="`forward-${item.id}`" class="sev-actions__item">
            <div class="sev-actions__main">
              <span class="sev-doc-number">{{ item.incoming_letter?.registration_number }}</span>
              <strong>{{ item.incoming_letter?.subject }}</strong>
              <small>{{ item.target_unit_label }} · {{ (item.instructions ?? [item.instruction]).join(', ') }}</small>
            </div>
            <StatusBadge tone="warning">Menunggu diteruskan</StatusBadge>
            <AppButton variant="ghost" size="sm" :to="`/app/surat-masuk/${item.incoming_letter_id}`">Teruskan</AppButton>
          </li>
        </ul>
      </section>

      <section v-if="dispositions.length" class="sev-actions__section" aria-labelledby="disposition-actions-title">
        <h2 id="disposition-actions-title" class="sev-section-title">Disposisi yang Ditugaskan kepada Anda</h2>
        <ul class="sev-actions__list">
          <li v-for="item in dispositions" :key="`disposition-${item.id}`" class="sev-actions__item">
            <div class="sev-actions__main">
              <span class="sev-doc-number">{{ item.incoming_letter?.registration_number }}</span>
              <strong>{{ item.incoming_letter?.subject }}</strong>
              <small>{{ item.target_unit_label }} · {{ (item.instructions ?? [item.instruction]).join(', ') }}</small>
            </div>
            <StatusBadge :tone="item.status === 'pending' ? 'warning' : 'info'">
              {{ item.status === 'pending' ? 'Menunggu' : 'Sedang diproses' }}
            </StatusBadge>
            <AppButton variant="ghost" size="sm" :to="`/app/surat-masuk/${item.incoming_letter_id}`">Buka surat masuk</AppButton>
          </li>
        </ul>
      </section>

      <section v-if="signatures.length" class="sev-actions__section" aria-labelledby="signature-actions-title">
        <h2 id="signature-actions-title" class="sev-section-title">Pencatatan Tanda Tangan</h2>
        <ul class="sev-actions__list">
          <li v-for="item in signatures" :key="`signature-${item.id}`" class="sev-actions__item">
            <div class="sev-actions__main">
              <span class="sev-doc-number">{{ item.letter?.registration_number }}</span>
              <strong>{{ item.letter?.subject }}</strong>
              <small>Tindakan ini mencatat persetujuan di aplikasi, bukan tanda tangan elektronik pada surat.</small>
            </div>
            <AppButton
              variant="primary"
              size="sm"
              :loading="signingId === item.id"
              :disabled="signingId !== null"
              @click="handleSign(item)"
            >
              Catat tanda tangan
            </AppButton>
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
