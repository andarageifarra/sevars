<script setup>
import { Archive as ArchiveIcon, Check, Copy, Pencil, PenLine, Send, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import {
  approveOutgoingLetter,
  deleteOutgoingLetter,
  getLetterQr,
  getOutgoingLetter,
  initiateSigning,
  issueOutgoingLetter,
  rejectOutgoingLetter,
  reviewOutgoingLetter,
  signSignature,
  submitOutgoingLetter,
} from '@/api/outgoing'
import { listRecipients } from '@/api/letters'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import AppTextarea from '@/components/AppTextarea.vue'
import BaseModal from '@/components/BaseModal.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import TextInput from '@/components/TextInput.vue'
import WorkflowStepper from '@/components/WorkflowStepper.vue'
import ArchiveLetterModal from '@/views/archive/ArchiveLetterModal.vue'
import { archiveOutgoingLetter } from '@/api/archive'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { FLOW_STEPS, OUTGOING_PRIORITY, OUTGOING_STATUS, SIGNATURE_STATUS, SIGNING_MODE, flowActiveIndex, formatDateId } from './labels'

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

// Phase 7: approval, issue, signing, QR.
const confirmApprove = ref({ open: false, loading: false })
const rejectModal = ref({ open: false, note: '', errors: {}, saving: false })
const issueModal = ref({ open: false, letter_number: '', errors: {}, saving: false })
const signingModal = ref({ open: false, mode: 'sequential', picked: {}, errors: {}, saving: false })
const confirmSign = ref({ open: false, target: null, loading: false })
const recipients = ref([])
const qr = ref({ loading: false, data: null, error: '' })
const qrImageSrc = computed(() =>
  qr.value.data?.svg ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(qr.value.data.svg)}` : '',
)

const myId = computed(() => auth.user?.id ?? null)
const isStaf = auth.hasRole('staf_tu')
const isKepala = auth.hasRole('kepala_sekolah')
const isEditable = computed(() => ['draft', 'rejected'].includes(letter.value?.status))
const canEdit = computed(() => isStaf && isEditable.value)
const canSubmit = computed(() => isStaf && isEditable.value)
const canReview = computed(() => {
  if (!letter.value || letter.value.status !== 'in_review') return false
  if (!auth.hasRole('admin', 'staf_tu')) return false
  return letter.value.creator?.id !== myId.value
})
const canApprove = computed(() => isKepala && letter.value?.status === 'reviewed')
const canIssue = computed(() => isStaf && letter.value?.status === 'approved')
const canInitiateSigning = computed(
  () => isStaf && letter.value?.status === 'issued' && !(letter.value?.signatures?.length),
)
const myTurnSignature = computed(
  () => letter.value?.signatures?.find((s) => s.is_turn) ?? null,
)
const canArchiveLetter = computed(
  () => isStaf && letter.value?.status === 'signed' && !letter.value?.archive,
)
const archiveModal = ref({ open: false, saving: false, errors: {} })

async function handleArchive(payload) {
  archiveModal.value.saving = true
  archiveModal.value.errors = {}
  try {
    await archiveOutgoingLetter(letter.value.id, payload)
    toast.success('Surat keluar diarsipkan.')
    archiveModal.value.open = false
    await fetchLetter()
  } catch (error) {
    const apiError = toApiError(error)
    archiveModal.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    archiveModal.value.saving = false
  }
}

async function fetchLetter() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await getOutgoingLetter(route.params.id)
    letter.value = data.data
    if (['issued', 'signed', 'archived'].includes(letter.value?.status)) {
      qr.value = { loading: false, data: null, error: '' }
      await fetchQr()
    } else {
      qr.value = { loading: false, data: null, error: '' }
    }
  } catch (error) {
    loadError.value = toApiError(error).message
    if (toApiError(error).status === 404) loadError.value = 'Data tidak ditemukan. Periksa kembali alamat.'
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
  if (reviewForm.value.saving) return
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

async function handleApprove() {
  confirmApprove.value.loading = true
  try {
    await approveOutgoingLetter(letter.value.id, {})
    toast.success('Surat disetujui Kepala Sekolah.')
    confirmApprove.value = { open: false, loading: false }
    await fetchLetter()
  } catch (error) {
    confirmApprove.value = { open: false, loading: false }
    toast.error(toApiError(error).message)
  }
}

async function handleReject() {
  if (rejectModal.value.saving) return
  rejectModal.value.saving = true
  rejectModal.value.errors = {}
  try {
    await rejectOutgoingLetter(letter.value.id, { note: rejectModal.value.note })
    toast.success('Surat ditolak dan dikembalikan untuk revisi.')
    rejectModal.value = { open: false, note: '', errors: {}, saving: false }
    await fetchLetter()
  } catch (error) {
    const apiError = toApiError(error)
    rejectModal.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
    rejectModal.value.saving = false
  }
}

async function handleIssue() {
  if (issueModal.value.saving) return
  issueModal.value.saving = true
  issueModal.value.errors = {}
  try {
    await issueOutgoingLetter(letter.value.id, { letter_number: issueModal.value.letter_number })
    toast.success('Surat diterbitkan dengan nomor resmi.')
    issueModal.value = { open: false, letter_number: '', errors: {}, saving: false }
    await fetchLetter()
  } catch (error) {
    const apiError = toApiError(error)
    issueModal.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
    issueModal.value.saving = false
  }
}

async function ensureRecipients() {
  if (recipients.value.length) return
  try {
    const { data } = await listRecipients()
    recipients.value = data.data ?? []
  } catch (error) {
    toast.error(toApiError(error).message)
  }
}

function openSigning() {
  signingModal.value = { open: true, mode: 'sequential', picked: {}, errors: {}, saving: false }
  ensureRecipients()
}

function togglePick(id) {
  const picked = { ...signingModal.value.picked }
  if (picked[id]) delete picked[id]
  else picked[id] = Math.max(0, ...Object.values(picked)) + 1
  signingModal.value.picked = picked
}

async function handleInitiate() {
  if (signingModal.value.saving) return
  signingModal.value.saving = true
  signingModal.value.errors = {}
  const signers = Object.entries(signingModal.value.picked).map(([user_id, order]) => ({
    user_id: Number(user_id),
    order: signingModal.value.mode === 'sequential' ? Number(order) || 1 : 1,
  }))
  try {
    await initiateSigning(letter.value.id, { mode: signingModal.value.mode, signers })
    toast.success('Putaran tanda tangan internal dimulai.')
    signingModal.value.open = false
    await fetchLetter()
  } catch (error) {
    const apiError = toApiError(error)
    signingModal.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    signingModal.value.saving = false
  }
}

async function handleSign() {
  const target = confirmSign.value.target
  if (!target) return
  confirmSign.value.loading = true
  try {
    const { data } = await signSignature(target.id)
    toast.success(data?.message ?? 'Dokumen ditandatangani.')
    confirmSign.value = { open: false, target: null, loading: false }
    await fetchLetter()
  } catch (error) {
    confirmSign.value = { open: false, target: null, loading: false }
    toast.error(toApiError(error).message)
  }
}

async function fetchQr() {
  if (qr.value.data || qr.value.loading) return
  qr.value.loading = true
  qr.value.error = ''
  try {
    const { data } = await getLetterQr(letter.value.id)
    qr.value.data = data.data
  } catch (error) {
    qr.value.data = null
    if (toApiError(error).status !== 404) qr.value.error = toApiError(error).message
  } finally {
    qr.value.loading = false
  }
}

async function copyCode() {
  try {
    await navigator.clipboard.writeText(qr.value.data?.code ?? '')
    toast.success('Kode verifikasi disalin.')
  } catch {
    toast.error('Gagal menyalin kode.')
  }
}

function reviewError(key) {
  const messages = reviewForm.value.errors?.[key]
  return Array.isArray(messages) ? messages[0] : messages ?? ''
}

function fieldError(errors, key) {
  const messages = errors?.[key]
  return Array.isArray(messages) ? messages[0] : messages ?? ''
}

onMounted(fetchLetter)
watch(
  () => route.params.id,
  () => {
    qr.value = { loading: false, data: null, error: '' }
    fetchLetter()
  },
)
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

          <section v-if="canApprove" class="sev-card sev-panel__card" aria-label="Persetujuan Kepala Sekolah">
            <h3 class="sev-card-title">Persetujuan Kepala Sekolah</h3>
            <p class="sev-caption">Naskah telah lolos telaah. Keputusan Anda tercatat permanen.</p>
            <div class="sev-panel__actions">
              <AppButton variant="primary" @click="confirmApprove.open = true">
                <Check aria-hidden="true" /> Setujui
              </AppButton>
              <AppButton variant="danger" @click="rejectModal.open = true">Tolak</AppButton>
            </div>
          </section>

          <section v-if="letter.approvals?.length" class="sev-card sev-panel__card" aria-label="Riwayat persetujuan">
            <h3 class="sev-card-title">Riwayat Persetujuan</h3>
            <ol class="sev-reviews">
              <li v-for="approval in letter.approvals" :key="approval.id">
                <p>
                  <strong>{{ approval.approver?.name }}</strong>
                  —
                  <StatusBadge :tone="approval.decision === 'approved' ? 'success' : 'danger'">
                    {{ approval.decision === 'approved' ? 'Disetujui' : 'Ditolak' }}
                  </StatusBadge>
                </p>
                <p v-if="approval.note" class="sev-caption">{{ approval.note }}</p>
                <p class="sev-caption">{{ formatDateId(approval.created_at) }}</p>
              </li>
            </ol>
          </section>

          <section v-if="canIssue" class="sev-card sev-panel__card" aria-label="Penerbitan surat">
            <h3 class="sev-card-title">Penerbitan Surat</h3>
            <p class="sev-caption">Tetapkan nomor surat resmi untuk menerbitkan naskah yang disetujui.</p>
            <div class="sev-panel__actions">
              <AppButton variant="primary" @click="issueModal.open = true">Terbitkan surat</AppButton>
            </div>
          </section>

          <section
            v-if="letter.signatures?.length || canInitiateSigning"
            class="sev-card sev-panel__card"
            aria-label="Internal Signature (Demo)"
          >
            <h3 class="sev-card-title">Internal Signature (Demo)</h3>
            <p class="sev-caption">Tanda tangan internal lingkup demo di dalam sistem.</p>

            <ol v-if="letter.signatures?.length" class="sev-signers">
              <li v-for="sig in letter.signatures" :key="sig.id" class="sev-signer">
                <span class="sev-signer__order" aria-hidden="true">{{ sig.sign_order }}</span>
                <span class="sev-signer__info">
                  <strong>{{ sig.signer?.name }}</strong>
                  <small>
                    {{ SIGNING_MODE[letter.signing_mode]?.label ?? letter.signing_mode }}
                    · {{ sig.signed_at ? formatDateId(sig.signed_at) : 'Belum menandatangani' }}
                  </small>
                </span>
                <StatusBadge :tone="SIGNATURE_STATUS[sig.status]?.tone ?? 'neutral'">
                  {{ SIGNATURE_STATUS[sig.status]?.label ?? sig.status }}
                </StatusBadge>
              </li>
            </ol>

            <div class="sev-panel__actions">
              <AppButton v-if="canInitiateSigning" variant="primary" @click="openSigning">
                <PenLine aria-hidden="true" /> Mulai tanda tangan
              </AppButton>
              <AppButton
                v-if="myTurnSignature"
                variant="primary"
                @click="confirmSign = { open: true, target: myTurnSignature, loading: false }"
              >
                <PenLine aria-hidden="true" /> Tanda tangani sekarang
              </AppButton>
            </div>
          </section>

          <section v-if="qr.data" class="sev-card sev-panel__card" aria-label="QR verifikasi">
            <h3 class="sev-card-title">QR Verifikasi</h3>
            <div class="sev-qr">
              <div class="sev-qr__image" role="img" aria-label="Kode QR verifikasi dokumen">
                <img v-if="qrImageSrc" :src="qrImageSrc" alt="Kode QR verifikasi dokumen" />
              </div>
              <div class="sev-qr__info">
                <p class="sev-qr__code">{{ qr.data.code }}</p>
                <StatusBadge :tone="qr.data.is_active ? 'success' : 'warning'">
                  {{ qr.data.is_active ? 'Aktif — dapat diverifikasi' : 'Belum aktif' }}
                </StatusBadge>
                <p v-if="!qr.data.is_active" class="sev-caption">
                  QR aktif setelah seluruh penandatangan selesai.
                </p>
                <div class="sev-qr__actions">
                  <AppButton variant="secondary" size="sm" @click="copyCode">
                    <Copy aria-hidden="true" /> Salin kode
                  </AppButton>
                  <AppButton variant="ghost" size="sm" :to="`/verifikasi/${qr.data.code}`">
                    Buka halaman verifikasi
                  </AppButton>
                </div>
              </div>
            </div>
          </section>
          <section v-else-if="qr.error" class="sev-card sev-panel__card" aria-label="QR verifikasi">
            <h3 class="sev-card-title">QR Verifikasi</h3>
            <p class="sev-caption">{{ qr.error }}</p>
            <AppButton variant="ghost" size="sm" @click="fetchQr">Coba lagi</AppButton>
          </section>
          <section v-if="canArchiveLetter || letter.archive" class="sev-card sev-panel__card" aria-label="Pengarsipan">
            <h3 class="sev-card-title">Pengarsipan</h3>
            <p class="sev-caption">Pengarsipan bersifat final. Surat keluar dari alur operasional.</p>
            <div class="sev-panel__actions">
              <AppButton v-if="canArchiveLetter" variant="primary" @click="archiveModal.open = true">
                <ArchiveIcon aria-hidden="true" /> Arsipkan
              </AppButton>
              <AppButton v-if="letter.archive" variant="ghost" :to="`/app/arsip/${letter.archive.id}`">
                Lihat arsip
              </AppButton>
            </div>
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

    <ConfirmDialog
      :open="confirmApprove.open"
      title="Setujui surat?"
      message="Persetujuan Kepala Sekolah tercatat permanen dan surat dapat diterbitkan."
      confirm-label="Ya, setujui"
      :loading="confirmApprove.loading"
      @close="confirmApprove.open = false"
      @confirm="handleApprove"
    />

    <BaseModal :open="rejectModal.open" title="Tolak Surat" @close="rejectModal.open = false">
      <form class="sev-modal-form" @submit.prevent="handleReject">
        <AppTextarea
          v-model="rejectModal.note"
          label="Alasan penolakan"
          placeholder="Tulis alasan agar draf dapat direvisi…"
          required
          :rows="4"
          :error="fieldError(rejectModal.errors, 'note')"
        />
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="rejectModal.open = false">Batal</AppButton>
        <AppButton variant="danger" :loading="rejectModal.saving" @click="handleReject">Tolak surat</AppButton>
      </template>
    </BaseModal>

    <BaseModal :open="issueModal.open" title="Terbitkan Surat" @close="issueModal.open = false">
      <form class="sev-modal-form" @submit.prevent="handleIssue">
        <TextInput
          v-model="issueModal.letter_number"
          label="Nomor surat resmi"
          placeholder="mis. 421/114/SMK11/II/2026"
          required
          :error="fieldError(issueModal.errors, 'letter_number')"
        />
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="issueModal.open = false">Batal</AppButton>
        <AppButton variant="primary" :loading="issueModal.saving" @click="handleIssue">Terbitkan</AppButton>
      </template>
    </BaseModal>

    <BaseModal :open="signingModal.open" title="Mulai Internal Signature (Demo)" size="lg" @close="signingModal.open = false">
      <form class="sev-modal-form" @submit.prevent="handleInitiate">
        <AppSelect
          v-model="signingModal.mode"
          label="Mode penandatanganan"
          :options="[
            { value: 'sequential', label: 'Berurutan — sesuai urutan' },
            { value: 'parallel', label: 'Paralel — bersamaan' },
          ]"
        />
        <p class="sev-caption">{{ SIGNING_MODE[signingModal.mode]?.hint }}</p>
        <div class="sev-picklist" role="group" aria-label="Pilih penandatangan">
          <label v-for="person in recipients" :key="person.id" class="sev-pick">
            <input
              type="checkbox"
              :checked="!!signingModal.picked[person.id]"
              @change="togglePick(person.id)"
            />
            <span class="sev-pick__name">{{ person.name }} <small>{{ person.role_name }}</small></span>
            <input
              v-if="signingModal.mode === 'sequential' && signingModal.picked[person.id]"
              type="number"
              min="1"
              max="10"
              class="sev-pick__order"
              :value="signingModal.picked[person.id]"
              aria-label="Urutan tanda tangan"
              @input="signingModal.picked[person.id] = Number($event.target.value) || 1"
            />
          </label>
        </div>
        <p v-if="fieldError(signingModal.errors, 'signers')" class="sev-field__error" role="alert">
          {{ fieldError(signingModal.errors, 'signers') }}
        </p>
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="signingModal.open = false">Batal</AppButton>
        <AppButton variant="primary" :loading="signingModal.saving" @click="handleInitiate">Mulai putaran</AppButton>
      </template>
    </BaseModal>

    <ConfirmDialog
      :open="confirmSign.open"
      title="Tandatangani dokumen?"
      message="Tanda tangan internal Anda tercatat permanen beserta waktu penandatanganan."
      confirm-label="Ya, tandatangani"
      :loading="confirmSign.loading"
      @close="confirmSign.open = false"
      @confirm="handleSign"
    />

    <ArchiveLetterModal
      :open="archiveModal.open"
      :saving="archiveModal.saving"
      :errors="archiveModal.errors"
      @close="archiveModal.open = false"
      @submit="handleArchive"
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
.sev-signers { list-style: none; margin: 0 0 var(--space-md); padding: 0; display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-signer {
  display: flex; align-items: center; gap: var(--space-sm);
  border: 1px solid var(--border); border-radius: var(--radius-md);
  padding: var(--space-sm) var(--space-md);
}
.sev-signer__order {
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.625rem; height: 1.625rem; flex-shrink: 0;
  border-radius: 50%; background: var(--surface-muted);
  border: 1px solid var(--border);
  font-size: var(--text-xs); font-weight: var(--font-bold);
}
.sev-signer__info { display: flex; flex-direction: column; min-width: 0; flex: 1; }
.sev-signer__info strong { font-size: var(--text-sm); }
.sev-signer__info small { font-size: var(--text-xs); color: var(--text-muted); }
.sev-qr { display: flex; gap: var(--space-lg); align-items: flex-start; }
.sev-qr__image { background: #fff; border: 1px solid var(--border); border-radius: var(--radius-md); padding: var(--space-sm); flex-shrink: 0; }
.sev-qr__image :deep(svg) { display: block; width: 11rem; height: 11rem; }
.sev-qr__image img { display: block; width: 11rem; height: 11rem; }
.sev-qr__info { display: flex; flex-direction: column; gap: var(--space-sm); align-items: flex-start; min-width: 0; }
.sev-qr__code { margin: 0; font-family: var(--font-mono); font-size: var(--text-sm); font-weight: var(--font-semibold); overflow-wrap: anywhere; }
.sev-qr__actions { display: flex; gap: var(--space-xs); flex-wrap: wrap; }
.sev-picklist { display: flex; flex-direction: column; gap: var(--space-xs); max-height: 16rem; overflow-y: auto; }
.sev-pick {
  display: flex; align-items: center; gap: var(--space-sm);
  border: 1px solid var(--border); border-radius: var(--radius-md);
  padding: var(--space-sm) var(--space-md);
  font-size: var(--text-sm); cursor: pointer;
}
.sev-pick:hover { border-color: var(--primary-border); }
.sev-pick input[type='checkbox'] { width: 1.125rem; height: 1.125rem; accent-color: var(--primary); }
.sev-pick__name { flex: 1; min-width: 0; }
.sev-pick__name small { color: var(--text-muted); }
.sev-pick__order {
  width: 4rem; font: inherit; text-align: center;
  border: 1px solid var(--border); border-radius: var(--radius-sm);
  padding: 0.25rem; min-height: 2.25rem;
}
.sev-field__error { margin: 0; font-size: var(--text-xs); color: var(--danger); font-weight: var(--font-medium); }
@media (max-width: 480px) {
  .sev-qr { flex-direction: column; }
}
@media (max-width: 1024px) {
  .sev-workspace { grid-template-columns: 1fr; }
  .sev-paper { padding: var(--space-xl); }
}
</style>
