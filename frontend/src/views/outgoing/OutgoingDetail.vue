<script setup>
import { Pencil, Send, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import { deleteOutgoingLetter, getOutgoingLetter, reviewOutgoingLetter, submitOutgoingLetter } from '@/api/outgoing'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import AppTextarea from '@/components/AppTextarea.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import WorkflowStepper from '@/components/WorkflowStepper.vue'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { FLOW_STEPS, OUTGOING_PRIORITY, OUTGOING_STATUS, flowActiveIndex, formatDateId } from './labels'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toast = useToastStore()

const letter = ref(null)
const loading = ref(true)
const loadError = ref('')

const reviewForm = ref({ decision: 'approve', note: '', errors: {}, saving: false })
const confirmSubmit = ref({ open: false, loading: false })
const confirmDelete = ref({ open: false, loading: false })

const myId = computed(() => auth.user?.id ?? null)
const isStaf = auth.hasRole('staf_tu')
const isEditable = computed(() => ['draft', 'rejected'].includes(letter.value?.status))
const canEdit = computed(() => isStaf && isEditable.value)
const canSubmit = computed(() => isStaf && isEditable.value)
const canReview = computed(() => {
  if (!letter.value || letter.value.status !== 'in_review') return false
  if (!auth.hasRole('admin', 'staf_tu')) return false
  return letter.value.creator?.id !== myId.value
})

async function fetchLetter() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await getOutgoingLetter(route.params.id)
    letter.value = data.data
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

async function handleSubmit() {
  confirmSubmit.value.loading = true
  try {
    await submitOutgoingLetter(letter.value.id)
    toast.success('Surat diajukan untuk telaah.')
    confirmSubmit.value = { open: false, loading: false }
    await fetchLetter()
  } catch (error) {
    confirmSubmit.value = { open: false, loading: false }
    toast.error(toApiError(error).message)
  }
}

async function handleReview() {
  reviewForm.value.saving = true
  reviewForm.value.errors = {}
  try {
    await reviewOutgoingLetter(letter.value.id, {
      decision: reviewForm.value.decision,
      note: reviewForm.value.note || null,
    })
    toast.success(reviewForm.value.decision === 'approve' ? 'Telaah disetujui.' : 'Surat dikembalikan untuk revisi.')
    reviewForm.value = { decision: 'approve', note: '', errors: {}, saving: false }
    await fetchLetter()
  } catch (error) {
    const apiError = toApiError(error)
    reviewForm.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
    reviewForm.value.saving = false
  }
}

async function handleDelete() {
  confirmDelete.value.loading = true
  try {
    await deleteOutgoingLetter(letter.value.id)
    toast.success('Surat keluar dihapus.')
    router.push('/app/surat-keluar')
  } catch (error) {
    confirmDelete.value.loading = false
    toast.error(toApiError(error).message)
  }
}

function reviewError(key) {
  const messages = reviewForm.value.errors?.[key]
  return Array.isArray(messages) ? messages[0] : messages ?? ''
}

onMounted(fetchLetter)
</script>

<template>
  <div>
    <PageHeader
      :title="letter?.subject ?? 'Surat Keluar'"
      description="Ruang telaah: baca naskah, pantau alur, dan lakukan aksi sesuai kewenangan."
      :breadcrumb="[
        { label: 'SEVARS', to: '/app/dashboard' },
        { label: 'Surat Keluar', to: '/app/surat-keluar' },
        { label: 'Telaah' },
      ]"
      back-to="/app/surat-keluar"
    >
      <template v-if="letter" #actions>
        <StatusBadge :tone="OUTGOING_STATUS[letter.status]?.tone ?? 'neutral'">
          {{ OUTGOING_STATUS[letter.status]?.label ?? letter.status }}
        </StatusBadge>
      </template>
    </PageHeader>

    <div v-if="loading" class="sev-workspace" aria-label="Memuat ruang telaah">
      <div class="sev-card sev-loading"><AppSkeleton height="1.5rem" width="60%" /><AppSkeleton height="12rem" /></div>
      <div class="sev-card sev-loading"><AppSkeleton height="1rem" /><AppSkeleton height="1rem" width="70%" /></div>
    </div>

    <div v-else-if="loadError" class="sev-card">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="secondary" to="/app/surat-keluar">Kembali</AppButton></template>
      </EmptyState>
    </div>

    <template v-else-if="letter">
      <div class="sev-workspace">
        <!-- Document pane -->
        <article class="sev-paper sev-card" aria-label="Naskah surat">
          <header class="sev-paper__head">
            <p class="sev-paper__reg">{{ letter.registration_number }}</p>
            <h2 class="sev-paper__subject">{{ letter.subject }}</h2>
            <p class="sev-caption">
              {{ letter.template_name ? `Dari template: ${letter.template_name} (snapshot)` : 'Naskah bebas' }}
              · {{ formatDateId(letter.created_at) }}
            </p>
          </header>
          <div class="sev-paper__body">{{ letter.content }}</div>
          <footer class="sev-paper__foot">
            <span>Dibuat oleh {{ letter.creator?.name ?? '—' }}</span>
            <StatusBadge :tone="OUTGOING_PRIORITY[letter.priority]?.tone ?? 'neutral'">
              {{ OUTGOING_PRIORITY[letter.priority]?.label ?? letter.priority }}
            </StatusBadge>
          </footer>
        </article>

        <!-- Action panel -->
        <aside class="sev-panel" aria-label="Panel alur dan aksi">
          <section class="sev-card sev-panel__card" aria-label="Status alur">
            <h3 class="sev-card-title">Alur Surat</h3>
            <WorkflowStepper :steps="FLOW_STEPS" :active="flowActiveIndex(letter.status)" />
            <dl v-if="letter.letter_number" class="sev-mini-meta">
              <div><dt>No. Surat</dt><dd>{{ letter.letter_number }}</dd></div>
            </dl>
            <p v-if="letter.status === 'reviewed'" class="sev-caption">
              Lolos telaah. Menunggu persetujuan Kepala Sekolah pada fase berikutnya.
            </p>
          </section>

          <section v-if="canEdit || canSubmit" class="sev-card sev-panel__card" aria-label="Aksi draf">
            <h3 class="sev-card-title">Kelola Draf</h3>
            <div class="sev-panel__actions">
              <AppButton v-if="canEdit" variant="secondary" :to="`/app/surat-keluar/${letter.id}/ubah`">
                <Pencil aria-hidden="true" /> Ubah draf
              </AppButton>
              <AppButton v-if="canSubmit" variant="primary" @click="confirmSubmit.open = true">
                <Send aria-hidden="true" /> Ajukan telaah
              </AppButton>
              <AppButton v-if="canEdit" variant="danger" @click="confirmDelete.open = true">
                <Trash2 aria-hidden="true" /> Hapus
              </AppButton>
            </div>
          </section>

          <section v-if="canReview" class="sev-card sev-panel__card" aria-label="Formulir telaah">
            <h3 class="sev-card-title">Telaah Naskah</h3>
            <form class="sev-review-form" @submit.prevent="handleReview">
              <AppSelect
                v-model="reviewForm.decision"
                label="Keputusan"
                :options="[
                  { value: 'approve', label: 'Setujui — teruskan ke persetujuan' },
                  { value: 'reject', label: 'Tolak — kembalikan untuk revisi' },
                ]"
                :error="reviewError('decision')"
              />
              <AppTextarea
                v-model="reviewForm.note"
                label="Catatan telaah"
                placeholder="Wajib diisi bila menolak…"
                :rows="3"
                :error="reviewError('note')"
              />
              <AppButton type="submit" variant="primary" :loading="reviewForm.saving">Kirim telaah</AppButton>
            </form>
          </section>

          <section class="sev-card sev-panel__card" aria-label="Riwayat telaah">
            <h3 class="sev-card-title">Riwayat Telaah</h3>
            <ol v-if="letter.reviews?.length" class="sev-reviews">
              <li v-for="review in letter.reviews" :key="review.id">
                <p>
                  <strong>{{ review.reviewer?.name }}</strong>
                  —
                  <StatusBadge :tone="review.decision === 'approve' ? 'success' : 'danger'">
                    {{ review.decision === 'approve' ? 'Disetujui' : 'Ditolak' }}
                  </StatusBadge>
                </p>
                <p v-if="review.note" class="sev-caption">{{ review.note }}</p>
                <p class="sev-caption">{{ formatDateId(review.created_at) }}</p>
              </li>
            </ol>
            <EmptyState
              v-else
              title="Belum ada telaah"
              description="Setiap keputusan telaah akan tercatat di sini dan tidak dapat diubah."
            />
          </section>
        </aside>
      </div>
    </template>

    <ConfirmDialog
      :open="confirmSubmit.open"
      title="Ajukan untuk telaah?"
      message="Draf akan dikunci dan masuk antrean telaah. Anda tidak dapat mengubahnya selama ditelaah."
      confirm-label="Ya, ajukan"
      :loading="confirmSubmit.loading"
      @close="confirmSubmit.open = false"
      @confirm="handleSubmit"
    />

    <ConfirmDialog
      :open="confirmDelete.open"
      title="Hapus surat keluar?"
      message="Draf beserta riwayat telaahnya akan dihapus permanen."
      confirm-label="Ya, hapus"
      danger
      :loading="confirmDelete.loading"
      @close="confirmDelete.open = false"
      @confirm="handleDelete"
    />
  </div>
</template>

<style scoped>
.sev-workspace { display: grid; grid-template-columns: 1.25fr 1fr; gap: var(--space-lg); align-items: start; }
.sev-loading { padding: var(--space-xl); display: flex; flex-direction: column; gap: var(--space-md); }
.sev-paper { padding: var(--space-2xl); }
.sev-paper__reg { margin: 0; font-family: var(--font-mono); font-size: var(--text-xs); color: var(--text-muted); }
.sev-paper__subject { margin: var(--space-xs) 0; font-size: var(--text-xl); font-weight: var(--font-bold); }
.sev-paper__body {
  margin: var(--space-lg) 0;
  padding: var(--space-lg) 0;
  border-top: 1px solid var(--divider);
  border-bottom: 1px solid var(--divider);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  font-size: var(--text-base);
  line-height: var(--leading-relaxed);
}
.sev-paper__foot { display: flex; align-items: center; justify-content: space-between; gap: var(--space-sm); font-size: var(--text-sm); color: var(--text-secondary); flex-wrap: wrap; }
.sev-panel { display: flex; flex-direction: column; gap: var(--space-lg); min-width: 0; }
.sev-panel__card { padding: var(--space-lg); }
.sev-panel__card .sev-card-title { margin-bottom: var(--space-md); }
.sev-panel__actions { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-mini-meta { margin: var(--space-md) 0 0; }
.sev-mini-meta > div { display: flex; justify-content: space-between; gap: var(--space-md); font-size: var(--text-sm); }
.sev-mini-meta dt { color: var(--text-muted); }
.sev-mini-meta dd { margin: 0; font-weight: var(--font-medium); }
.sev-review-form { display: flex; flex-direction: column; gap: var(--space-md); }
.sev-reviews { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-md); }
.sev-reviews li { border-left: 3px solid var(--primary); padding-left: var(--space-md); display: flex; flex-direction: column; gap: 0.25rem; }
.sev-reviews p { margin: 0; font-size: var(--text-sm); }
@media (max-width: 1024px) {
  .sev-workspace { grid-template-columns: 1fr; }
  .sev-paper { padding: var(--space-xl); }
}
</style>
