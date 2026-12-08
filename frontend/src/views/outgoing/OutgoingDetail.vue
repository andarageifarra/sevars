<script setup>
import { ArrowLeft, Check, Copy, Download, Pencil, Send, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import { archiveOutgoingLetter } from '@/api/archive'
import {
  deleteOutgoingLetter,
  getFinalOutgoingDocument,
  getFinalOutgoingWordDocument,
  getLetterQr,
  getOutgoingLetter,
  getOutgoingWordPreview,
  issueOutgoingLetter,
  tteOutgoingLetter,
  rejectOutgoingLetter,
  reviewOutgoingLetter,
  submitOutgoingLetter,
  uploadSignedDocument,
} from '@/api/outgoing'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import AppTextarea from '@/components/AppTextarea.vue'
import BaseModal from '@/components/BaseModal.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import DocumentTrail from '@/components/DocumentTrail.vue'
import EmptyState from '@/components/EmptyState.vue'
import IconButton from '@/components/IconButton.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import TextInput from '@/components/TextInput.vue'
import { OUTGOING_TRAIL_STEPS, outgoingTrailIndex } from '@/components/trails'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import ArchiveLetterModal from '@/views/archive/ArchiveLetterModal.vue'
import { OUTGOING_PRIORITY, OUTGOING_STATUS, formatDateId } from './labels'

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

// Approval, password-confirmed TTE, and QR.
const rejectModal = ref({ open: false, note: '', errors: {}, saving: false })
const tteModal = ref({ open: false, password: '', signature_type: 'electronic', error: '', saving: false })
const wetUpload = ref({ saving: false, error: '' })
const issueSaving = ref(false)
const qr = ref({ loading: false, data: null, error: '' })
const isFinal = computed(() => ['issued', 'archived'].includes(letter.value?.status))
const qrImageSrc = computed(() =>
  qr.value.data?.svg ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(qr.value.data.svg)}` : '',
)

const myId = computed(() => auth.user?.id ?? null)
const isStaf = computed(() => auth.hasRole('staf_tu'))
const isKepala = computed(() => auth.hasRole('kepala_sekolah'))
const isLetterCreator = computed(() => letter.value?.creator?.id != null && String(letter.value.creator.id) === String(myId.value))
const isEditable = computed(() => ['draft', 'rejected'].includes(letter.value?.status))
const canEdit = computed(() => isStaf.value && isEditable.value)
const canSubmit = computed(() => isStaf.value && isEditable.value)
const canReview = computed(() => {
  if (!letter.value || letter.value.status !== 'in_review') return false
  if (!isStaf.value) return false
  return !isLetterCreator.value
})
const canTte = computed(() => isKepala.value
  && (letter.value?.status === 'reviewed'
    || (letter.value?.status === 'approved' && !letter.value?.signature_type)))
const canUploadWetSignature = computed(() => isStaf.value
  && letter.value?.status === 'approved'
  && letter.value?.signature_type === 'wet')
const canIssueSigned = computed(() => isStaf.value && letter.value?.status === 'signed')
const canArchive = computed(() => isStaf.value
  && letter.value?.status === 'issued'
  && !letter.value?.archive)
const archiveModal = ref({ open: false, saving: false, errors: {} })
const showReviewBlock = computed(() => letter.value?.status === 'in_review' || canReview.value || (letter.value?.reviews?.length ?? 0) > 0)
const showApprovalBlock = computed(() => ['reviewed', 'approved'].includes(letter.value?.status) || (letter.value?.approvals?.length ?? 0) > 0)
const showQrBlock = computed(() => (
  letter.value?.signature_type !== 'wet'
  && (['issued', 'archived'].includes(letter.value?.status)
    || qr.value.loading || !!qr.value.data || !!qr.value.error)
))

/* ---------- Derived stage states (UI only — from real backend data) ---------- */
const reviewState = computed(() => {
  if ((letter.value?.reviews?.length ?? 0) > 0) return 'done'
  if (canReview.value) return 'mine'
  if (letter.value?.status === 'in_review') return 'waiting'
  return 'idle'
})
const approvalState = computed(() => {
  if (canTte.value) return 'mine'
  if ((letter.value?.approvals?.length ?? 0) > 0) return 'done'
  if (letter.value?.status === 'reviewed') return 'waiting'
  return 'idle'
})
const STAGE_BADGE = {
  done: { tone: 'success', label: 'Selesai' },
  mine: { tone: 'primary', label: 'Perlu tindakan Anda' },
  waiting: { tone: 'warning', label: 'Menunggu' },
  idle: { tone: 'neutral', label: 'Belum mulai' },
}

/** Which process block is expanded by default: the one needing the user's action. */
const openProcess = computed(() => {
  if (letter.value?.status === 'in_review') return 'review'
  if (reviewState.value === 'mine') return 'review'
  if (approvalState.value === 'mine') return 'approval'
  if (canTte.value) return 'approval'
  return 'qr'
})

const reviewWaitingMessage = computed(() => {
  if (isLetterCreator.value) {
    return 'Surat ini diajukan oleh akun Anda. Minta Staf TU lain untuk menelaah; setelah disetujui, surat lanjut ke persetujuan Kepala Sekolah.'
  }
  return 'Menunggu Staf TU yang bukan pembuat surat untuk menelaah.'
})

/** Latest rejection note from real history (review or approval), if any. */
const latestRejection = computed(() => {
  const approvals = [...(letter.value?.approvals ?? [])].reverse()
  const badApproval = approvals.find((a) => a.decision && a.decision !== 'approved')
  if (badApproval?.note) return badApproval.note
  const reviews = [...(letter.value?.reviews ?? [])].reverse()
  const badReview = reviews.find((r) => r.decision && r.decision !== 'approve')
  return badReview?.note ?? ''
})

const showProses = computed(
  () => showReviewBlock.value
    || showApprovalBlock.value
    || canTte.value
    || canIssueSigned.value
    || canArchive.value
    || showQrBlock.value,
)
async function fetchLetter() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await getOutgoingLetter(route.params.id)
    letter.value = data.data
    if (letter.value?.signature_type !== 'wet' && ['issued', 'archived'].includes(letter.value?.status)) {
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

async function downloadFinalDocument() {
  try {
    const { data } = await getFinalOutgoingDocument(letter.value.id, true)
    const url = URL.createObjectURL(new Blob([data], { type: 'application/pdf' }))
    const link = document.createElement('a')
    link.href = url
    link.download = `surat-keluar-${letter.value.letter_number.replace(/[^a-zA-Z0-9.-]+/g, '-')}.pdf`
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
  } catch {
    toast.error('Dokumen final tidak dapat diunduh.')
  }
}

async function downloadFinalWordDocument() {
  try {
    const { data } = await getFinalOutgoingWordDocument(letter.value.id)
    const url = URL.createObjectURL(new Blob([data], {
      type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    }))
    const link = document.createElement('a')
    link.href = url
    link.download = `surat-keluar-${letter.value.letter_number.replace(/[^a-zA-Z0-9.-]+/g, '-')}.docx`
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
  } catch (error) {
    toast.error(toApiError(error).message)
  }
}

async function downloadWordPreview() {
  try {
    const { data } = await getOutgoingWordPreview({
      template_id: letter.value.template?.id,
      classification_code_id: letter.value.classification_code_id,
      subject: letter.value.subject,
      content: letter.value.content,
    })
    const url = URL.createObjectURL(new Blob([data], {
      type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    }))
    const link = document.createElement('a')
    link.href = url
    link.download = `pratinjau-surat-${letter.value.registration_number}.docx`
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
  } catch (error) {
    toast.error(toApiError(error).message)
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

async function handleTte() {
  if (tteModal.value.saving || !tteModal.value.password) return
  tteModal.value.saving = true
  tteModal.value.error = ''
  try {
    const signingType = tteModal.value.signature_type
    await tteOutgoingLetter(letter.value.id, {
      password: tteModal.value.password,
      signature_type: signingType,
    })
    tteModal.value = { open: false, password: '', signature_type: 'electronic', error: '', saving: false }
    toast.success(signingType === 'wet'
      ? 'Surat disetujui untuk tanda tangan basah. Staf TU dapat mengunggah hasil pindai PDF.'
      : 'Surat ditandatangani dan siap diterbitkan oleh Staf TU.')
    await fetchLetter()
  } catch (error) {
    const apiError = toApiError(error)
    tteModal.value.error = apiError.errors?.password?.[0] ?? apiError.message
  } finally {
    tteModal.value.saving = false
  }
}

function openTteModal() {
  tteModal.value = { open: true, password: '', signature_type: 'electronic', error: '', saving: false }
}

function closeTteModal() {
  if (tteModal.value.saving) return
  tteModal.value = { open: false, password: '', signature_type: 'electronic', error: '', saving: false }
}

async function handleWetSignatureUpload(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return
  wetUpload.value = { saving: true, error: '' }
  try {
    const form = new FormData()
    form.append('file', file)
    await uploadSignedDocument(letter.value.id, form)
    toast.success('PDF bertanda tangan basah diunggah.')
    await fetchLetter()
  } catch (error) {
    wetUpload.value.error = toApiError(error).message
  } finally {
    wetUpload.value.saving = false
  }
}

async function handleIssueSigned() {
  if (issueSaving.value) return
  issueSaving.value = true
  try {
    await issueOutgoingLetter(letter.value.id, {})
    toast.success('Surat diterbitkan. Lengkapi metadata untuk mengarsipkannya.')
    await fetchLetter()
  } catch (error) {
    toast.error(toApiError(error).message)
  } finally {
    issueSaving.value = false
  }
}

async function handleArchive(payload) {
  if (archiveModal.value.saving) return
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
    if (apiError.status !== 422 || Object.keys(archiveModal.value.errors).length === 0) {
      toast.error(apiError.message)
    }
  } finally {
    archiveModal.value.saving = false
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
  <div class="sev-page sev-outgoing-detail">
    <div v-if="loading" class="sev-workspace" aria-label="Memuat ruang telaah">
      <div class="sev-loading"><AppSkeleton height="1.5rem" width="60%" /><AppSkeleton height="12rem" /></div>
      <div class="sev-loading"><AppSkeleton height="1rem" /><AppSkeleton height="1rem" width="70%" /></div>
    </div>

    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="secondary" to="/app/surat-keluar">Kembali</AppButton></template>
      </EmptyState>
    </div>

    <template v-else-if="letter">
      <nav class="ws-crumb" aria-label="Breadcrumb">
        <IconButton label="Kembali ke Surat Keluar" @click="router.push('/app/surat-keluar')">
          <ArrowLeft aria-hidden="true" />
        </IconButton>
        <router-link to="/app/surat-keluar">Surat Keluar</router-link>
      </nav>

      <header class="ws-context">
        <div class="ws-context__main">
          <h1 class="ws-title">{{ letter.subject }}</h1>
        </div>
        <div class="ws-context__summary" aria-label="Identitas surat">
          <div class="ws-context__summary-item">
            <span class="ws-context__label">No. Registrasi</span>
            <span class="sev-doc-number">{{ letter.registration_number }}</span>
          </div>
          <div v-if="letter.category || letter.classification_code" class="ws-context__summary-item">
            <span class="ws-context__label">Metadata arsip</span>
            <span>
              {{ [letter.category?.name, letter.classification_code?.code, letter.classification_code?.title].filter(Boolean).join(' · ') }}
            </span>
          </div>
          <div v-if="letter.letter_number" class="ws-context__summary-item">
            <span class="ws-context__label">No. Surat Resmi</span>
            <span class="sev-doc-number ws-official">{{ letter.letter_number }}</span>
          </div>
          <div class="ws-badges">
            <StatusBadge :tone="OUTGOING_STATUS[letter.status]?.tone ?? 'neutral'">
              {{ letter.status === 'approved' && letter.signature_type === 'wet'
                ? 'Menunggu tanda tangan basah'
                : letter.status === 'signed'
                  ? 'Ditandatangani, menunggu penerbitan'
                : OUTGOING_STATUS[letter.status]?.label ?? letter.status }}
            </StatusBadge>
            <StatusBadge v-if="letter.signature_type" tone="info">
              {{ letter.signature_type === 'wet' ? 'Tanda tangan basah' : 'TTE elektronik' }}
            </StatusBadge>
            <StatusBadge :tone="OUTGOING_PRIORITY[letter.priority]?.tone ?? 'neutral'">
              {{ OUTGOING_PRIORITY[letter.priority]?.label ?? letter.priority }}
            </StatusBadge>
          </div>
        </div>
      </header>

      <div class="ws-trail">
        <DocumentTrail
          :steps="OUTGOING_TRAIL_STEPS"
          :active="outgoingTrailIndex(letter.status)"
          compact
          label="Alur surat keluar"
        />
      </div>

      <div class="ws-cols">
        <!-- Document pane -->
        <article class="ws-paper sev-doc-frame" :aria-label="isFinal ? 'Dokumen final surat keluar' : 'Naskah surat'">
          <div class="sev-doc-frame__head">
            <span class="ws-file-kicker">{{ isFinal ? 'Dokumen resmi · salinan terbit' : 'Naskah surat' }}</span>
            <AppButton v-if="isFinal" variant="ghost" size="sm" @click="downloadFinalDocument">
              <Download aria-hidden="true" /> Unduh PDF
            </AppButton>
            <AppButton v-if="isFinal" variant="ghost" size="sm" @click="downloadFinalWordDocument">
              <Download aria-hidden="true" /> Unduh Word (.docx)
            </AppButton>
            <AppButton v-else-if="letter.template?.id" variant="ghost" size="sm" @click="downloadWordPreview">
              <Download aria-hidden="true" /> Unduh Pratinjau Word
            </AppButton>
          </div>
          <div class="ws-raw-docx-preview">
            <h2>{{ letter.subject || 'Surat keluar' }}</h2>
            <dl>
              <dt>Nomor surat</dt><dd>{{ letter.letter_number || letter.registration_number || '—' }}</dd>
              <dt>Kepada</dt><dd>{{ letter.recipient_name || '—' }}</dd>
              <dt>Jabatan</dt><dd>{{ letter.recipient_position || '—' }}</dd>
              <dt>Instansi</dt><dd>{{ letter.recipient_institution || '—' }}</dd>
              <dt>Alamat</dt><dd>{{ letter.recipient_address || '—' }}</dd>
              <dt>Tanggal</dt><dd>{{ letter.placeholder_values?.letter_date || formatDateId(letter.issued_at) }}</dd>
            </dl>
            <p v-if="letter.content" class="ws-raw-docx-preview__content">{{ letter.content }}</p>
            <dl v-if="letter.placeholder_values && Object.keys(letter.placeholder_values).some((key) => key !== 'letter_date')">
              <template v-for="(value, key) in letter.placeholder_values" :key="key">
                <template v-if="key !== 'letter_date'">
                  <dt>{{ key.replace(/_/g, ' ') }}</dt><dd>{{ value || '—' }}</dd>
                </template>
              </template>
            </dl>
          </div>
        </article>

        <!-- Side -->
        <div class="ws-side">
          <section class="ws-meta" aria-label="Ringkasan dokumen">
            <div class="ws-meta__row">
              <p class="sev-meta-label">Dibuat</p>
              <p class="sev-meta-value">{{ formatDateId(letter.created_at) }} · {{ letter.creator?.name ?? '—' }}</p>
            </div>
            <div class="ws-meta__actions">
              <AppButton v-if="canEdit" variant="secondary" size="sm" :to="`/app/surat-keluar/${letter.id}/ubah`">
                <Pencil aria-hidden="true" /> Ubah
              </AppButton>
              <AppButton v-if="canEdit" variant="danger" size="sm" @click="confirmDelete.open = true">
                <Trash2 aria-hidden="true" /> Hapus
              </AppButton>
              <AppButton v-if="canSubmit" variant="primary" size="sm" @click="confirmSubmit.open = true">
                <Send aria-hidden="true" /> Ajukan telaah
              </AppButton>
              <AppButton v-if="canArchive" variant="primary" size="sm" @click="archiveModal.open = true">
                Arsipkan
              </AppButton>
              <AppButton v-if="letter.archive" variant="ghost" size="sm" :to="`/app/arsip/${letter.archive.id}`">
                Lihat arsip
              </AppButton>
            </div>
          </section>

          <section v-if="showProses" class="ws-proses" aria-label="Proses persetujuan dan tanda tangan">
            <div v-if="letter.status === 'rejected'" class="ws-notice ws-notice--danger" role="alert">
              <strong>Ditolak. Surat perlu diperbaiki.</strong>
              <span v-if="latestRejection"> {{ latestRejection }}</span>
            </div>

            <details v-if="showReviewBlock" class="ws-acc" :open="openProcess === 'review'">
              <summary class="ws-acc__head">
                <h3 class="sev-card-title">Review</h3>
                <StatusBadge :tone="STAGE_BADGE[reviewState].tone">{{ STAGE_BADGE[reviewState].label }}</StatusBadge>
              </summary>
              <p v-if="reviewState === 'waiting'" class="sev-caption">{{ reviewWaitingMessage }}</p>
              <form v-if="canReview" class="ws-review-form" @submit.prevent="handleReview">
                <AppSelect
                  v-model="reviewForm.decision"
                  label="Keputusan"
                  :options="[
                    { value: 'approve', label: 'Setujui dan teruskan ke persetujuan' },
                    { value: 'reject', label: 'Tolak dan kembalikan untuk perbaikan' },
                  ]"
                  :error="reviewError('decision')"
                />
                <AppTextarea
                  v-model="reviewForm.note"
                  label="Catatan telaah"
                  placeholder="Wajib diisi bila menolak…"
                  :rows="2"
                  :error="reviewError('note')"
                />
                <AppButton type="submit" variant="primary" :loading="reviewForm.saving">
                  {{ reviewForm.decision === 'approve' ? 'Setujui dan teruskan' : 'Tolak dan kembalikan' }}
                </AppButton>
              </form>
              <ol v-if="letter.reviews?.length" class="ws-history">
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
            </details>

            <details v-if="showApprovalBlock" class="ws-acc" :open="openProcess === 'approval'">
              <summary class="ws-acc__head">
                <h3 class="sev-card-title">Persetujuan dan tanda tangan elektronik</h3>
                <StatusBadge :tone="STAGE_BADGE[approvalState].tone">{{ STAGE_BADGE[approvalState].label }}</StatusBadge>
              </summary>
              <p v-if="canTte" class="sev-caption">Setujui dan tandatangani surat dengan konfirmasi kata sandi akun Kepala Sekolah.</p>
              <p v-else-if="approvalState === 'waiting'" class="sev-caption">Menunggu persetujuan dan TTE Kepala Sekolah.</p>
              <div v-if="canTte" class="ws-block__actions">
                <AppButton variant="primary" @click="openTteModal">
                  <Check aria-hidden="true" /> Setujui dan tandatangani
                </AppButton>
                <AppButton variant="danger" @click="rejectModal.open = true">Tolak</AppButton>
              </div>
              <ol v-if="letter.approvals?.length" class="ws-history">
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
              <div v-if="canUploadWetSignature" class="ws-wet-signature">
                <p class="sev-caption">Cetak surat, lakukan tanda tangan basah, lalu unggah hasil pindai dalam PDF.</p>
                <label class="sev-wet-file">
                  <span class="sev-field__label">PDF bertanda tangan (maks. 20 MB)</span>
                  <input
                    type="file"
                    accept="application/pdf,.pdf"
                    :disabled="wetUpload.saving"
                    @change="handleWetSignatureUpload"
                  />
                </label>
                <p v-if="wetUpload.error" class="sev-field__error" role="alert">{{ wetUpload.error }}</p>
              </div>
              <div v-if="canIssueSigned" class="ws-block__actions">
                <AppButton variant="primary" :loading="issueSaving" @click="handleIssueSigned">
                  <Check aria-hidden="true" /> Terbitkan surat
                </AppButton>
              </div>
            </details>

            <p v-if="letter.status === 'archived'" class="sev-caption">
              {{ letter.signature_type === 'wet'
                ? 'Surat bertanda tangan basah telah diterbitkan dan diarsipkan.'
                : 'Surat telah diterbitkan dan diarsipkan.' }}
            </p>

            <details v-if="showQrBlock" class="ws-acc" :open="openProcess === 'qr'">
              <summary class="ws-acc__head">
                <h3 class="sev-card-title">QR Verifikasi</h3>
              </summary>
              <div v-if="qr.loading && !qr.data" class="ws-qr__loading">
                <AppSkeleton height="6rem" />
              </div>
              <div v-else-if="qr.data" class="ws-qr">
                <div class="ws-qr__image" role="img" aria-label="Kode QR verifikasi dokumen">
                  <img v-if="qrImageSrc" :src="qrImageSrc" alt="Kode QR verifikasi dokumen" />
                </div>
                <div class="ws-qr__info">
                  <p class="ws-qr__code">{{ qr.data.code }}</p>
                  <p v-if="letter.signed_at" class="sev-caption">
                    TTE oleh {{ letter.signer?.name ?? 'Kepala Sekolah' }} · {{ formatDateId(letter.signed_at) }}
                  </p>
                  <StatusBadge :tone="qr.data.is_active ? 'success' : 'warning'">
                    {{ qr.data.is_active ? 'Aktif dan dapat diverifikasi' : 'Belum aktif' }}
                  </StatusBadge>
                  <p v-if="!qr.data.is_active" class="sev-caption">
                    QR belum dapat digunakan untuk verifikasi.
                  </p>
                  <div class="ws-qr__actions">
                    <AppButton variant="secondary" size="sm" @click="copyCode">
                      <Copy aria-hidden="true" /> Salin kode
                    </AppButton>
                    <AppButton variant="ghost" size="sm" :to="`/verifikasi/${qr.data.code}`">
                      Buka halaman verifikasi
                    </AppButton>
                  </div>
                </div>
              </div>
              <div v-else-if="qr.error" class="ws-qr__error">
                <p class="sev-caption">{{ qr.error }}</p>
                <AppButton variant="ghost" size="sm" @click="fetchQr">Coba lagi</AppButton>
              </div>
            </details>
          </section>
        </div>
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

    <BaseModal :open="tteModal.open" title="Setujui dan tandatangani surat" @close="closeTteModal">
      <form class="sev-modal-form" @submit.prevent="handleTte">
        <AppSelect
          v-model="tteModal.signature_type"
          label="Jenis tanda tangan"
          :options="[
            { value: 'electronic', label: 'TTE elektronik dengan QR' },
            { value: 'wet', label: 'Tanda tangan basah (fisik)' },
          ]"
        />
        <p v-if="tteModal.signature_type === 'electronic'">
          Tanda tangan akun ditampilkan pada surat dan QR verifikasi dibuat setelah password dikonfirmasi.
        </p>
        <p v-else>
          Persetujuan dicatat terlebih dahulu. Staf TU kemudian mengunggah PDF hasil tanda tangan fisik. Surat ini tidak menggunakan kode verifikasi elektronik.
        </p>
        <TextInput
          v-model="tteModal.password"
          type="password"
          label="Password akun Kepala Sekolah"
          autocomplete="current-password"
          required
          :error="tteModal.error"
        />
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="closeTteModal">Batal</AppButton>
        <AppButton variant="primary" :loading="tteModal.saving" :disabled="!tteModal.password" @click="handleTte">
          <Check aria-hidden="true" /> Konfirmasi dan tandatangani
        </AppButton>
      </template>
    </BaseModal>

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

    <ArchiveLetterModal
      :open="archiveModal.open"
      :saving="archiveModal.saving"
      :errors="archiveModal.errors"
      :show-classification="false"
      @close="archiveModal.open = false"
      @submit="handleArchive"
    />

  </div>
</template>

<style scoped>
.sev-loading { padding: var(--space-xl); display: flex; flex-direction: column; gap: var(--space-md); }

.ws-crumb { display: flex; align-items: center; gap: var(--space-xs); font-size: var(--text-sm); color: var(--text-muted); }
.ws-crumb a { color: var(--text-muted); font-weight: var(--font-medium); }
.ws-context {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(22rem, 0.9fr);
  align-items: start;
  gap: var(--space-md);
  padding-bottom: 0.75rem;
  border-bottom: 1px solid var(--border);
  position: relative;
}
.ws-context::after { display: none; }
.ws-context__main { min-width: 0; }
.ws-context__summary {
  min-width: 0;
  display: grid;
  grid-template-columns: minmax(0, auto) minmax(0, 1fr);
  align-items: start;
  gap: var(--space-xs) var(--space-sm);
  padding-left: var(--space-md);
  border-left: 1px solid var(--border);
}
.ws-context__summary-item { display: flex; flex-direction: column; gap: 0.2rem; min-width: 0; }
.ws-context__label {
  color: var(--text-muted);
  font-size: 0.625rem;
  font-weight: var(--font-bold);
  letter-spacing: var(--tracking-ultra);
  text-transform: uppercase;
}
.ws-context__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; padding-top: 0.25rem; }
.ws-title {
  margin: 0;
  font-size: clamp(1.25rem, 1.8vw, 1.5rem); font-weight: var(--font-bold);
  line-height: var(--leading-tight); letter-spacing: var(--tracking-tight);
  overflow-wrap: anywhere;
}
.ws-official { font-size: var(--text-base); font-weight: var(--font-semibold); color: var(--primary-active); }
.ws-badges { display: flex; grid-column: 1 / -1; justify-content: flex-start; gap: var(--space-xs); flex-wrap: wrap; }
.ws-trail { margin-top: 0.625rem; }
.sev-outgoing-detail .ws-trail { margin-top: 0.5rem; }
.sev-outgoing-detail :deep(.sev-trail--compact) { padding-block: 0.35rem; }
.ws-wet-signature { display: flex; flex-direction: column; gap: var(--space-sm); padding: var(--space-md) 0; }
.sev-wet-file { display: flex; flex-direction: column; gap: 0.35rem; font-size: var(--text-sm); }
.ws-file-kicker {
  font-size: 0.625rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--text-muted);
}

/* ---------- Workspace columns ---------- */
.ws-cols {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1rem;
  align-items: start;
  margin-top: 0.75rem;
}
.ws-paper { min-width: 0; overflow: visible; }
.ws-raw-docx-preview { display: grid; gap: 1rem; padding: 1rem; }
.ws-raw-docx-preview h2 { margin: 0; font-size: 1.15rem; }
.ws-raw-docx-preview dl { display: grid; grid-template-columns: minmax(6rem, auto) minmax(0, 1fr); gap: 0.4rem 0.75rem; margin: 0; }
.ws-raw-docx-preview dt { color: var(--text-muted); }
.ws-raw-docx-preview dd { margin: 0; overflow-wrap: anywhere; }
.ws-raw-docx-preview__content { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
.ws-side { display: flex; flex-direction: column; gap: 0.75rem; min-width: 0; }

/* ---------- Side: actions, metadata, proses ---------- */
.ws-actions {
  display: flex; flex-direction: column; gap: var(--space-sm);
  background: var(--surface);
  border: 1px solid var(--border);
  border-left: 3px solid var(--ink);
  border-radius: var(--radius-doc);
  padding: var(--space-sm) var(--space-md);
}
.ws-actions__secondary { display: flex; gap: var(--space-xs); flex-wrap: wrap; }
.ws-actions__secondary > * { flex: 1 1 auto; }

.ws-meta {
  display: flex;
  flex-direction: column;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-doc);
  padding: 0.45rem 0.7rem;
}
.ws-meta__row { padding: 0.3rem 0; border-bottom: 1px solid var(--divider); }
.ws-meta__row:last-child { border-bottom: 0; }
.ws-meta__row .sev-meta-label { margin-bottom: 0.125rem; font-size: 0.625rem; color: var(--text-muted); }
.ws-meta__row .sev-meta-value { margin: 0; overflow-wrap: anywhere; }
.ws-meta__actions { display: flex; flex-wrap: wrap; gap: 0.375rem; padding-top: 0.625rem; margin-top: 0.25rem; border-top: 1px solid var(--divider); }
.ws-meta__actions > * { flex: 1 1 auto; }

.ws-proses {
  display: flex; flex-direction: column;
  background: var(--surface);
  border: 1px solid var(--border);
  border-top: 2px solid var(--ink);
  border-radius: var(--radius-doc);
  padding: var(--space-sm) var(--space-md);
}
.ws-acc { border-bottom: 1px solid var(--divider); }
.ws-acc:last-child { border-bottom: 0; }
.ws-acc__head {
  display: flex; align-items: center; justify-content: space-between;
  gap: var(--space-sm);
  padding: var(--space-sm) 0;
  cursor: pointer;
  list-style: none;
}
.ws-acc__head::-webkit-details-marker { display: none; }
.ws-acc__head::after {
  content: '+';
  font-weight: var(--font-extrabold);
  color: var(--text-muted);
  flex-shrink: 0;
}
.ws-acc[open] > .ws-acc__head::after { content: '–'; }
.ws-acc__head .sev-card-title { margin: 0; }
.ws-acc > :not(summary) { margin-bottom: var(--space-sm); }
.ws-acc .sev-caption { margin: 0 0 var(--space-sm); }
.ws-notice {
  margin: 0;
  padding: var(--space-sm) var(--space-md);
  border-radius: var(--radius-md);
  font-size: var(--text-sm);
  border: 1px solid var(--danger-border);
  background: var(--danger-soft);
  color: var(--danger);
}
.ws-block__actions { display: flex; gap: var(--space-xs); flex-wrap: wrap; }
.ws-review-form { display: flex; flex-direction: column; gap: var(--space-sm); }
.ws-history { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-sm); }
.ws-history li { border-left: 3px solid var(--primary); padding-left: var(--space-sm); display: flex; flex-direction: column; gap: 0.25rem; }
.ws-history p { margin: 0; font-size: var(--text-sm); }
.ws-signers { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-sm); }
.ws-signer {
  display: flex; align-items: center; gap: var(--space-sm);
  border: 1px solid var(--border); border-radius: var(--radius-md);
  padding: var(--space-sm) var(--space-md);
}
.ws-signer.is-turn { border-color: var(--primary-border); background: var(--primary-soft); }
.ws-signer__order {
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.625rem; height: 1.625rem; flex-shrink: 0;
  border-radius: 50%; background: var(--surface-muted);
  border: 1px solid var(--border);
  font-size: var(--text-xs); font-weight: var(--font-bold);
}
.ws-signer__info { display: flex; flex-direction: column; min-width: 0; flex: 1; }
.ws-signer__info strong { font-size: var(--text-sm); }
.ws-signer__info small { font-size: var(--text-xs); color: var(--text-muted); }
.ws-qr { display: flex; gap: var(--space-md); align-items: flex-start; }
.ws-qr__image { background: #fff; border: 1px solid var(--border); border-radius: var(--radius-md); padding: var(--space-xs); flex-shrink: 0; }
.ws-qr__image img { display: block; width: 8rem; height: 8rem; }
.ws-qr__info { display: flex; flex-direction: column; gap: var(--space-xs); align-items: flex-start; min-width: 0; }
.ws-qr__code { margin: 0; font-family: var(--font-mono); font-size: var(--text-sm); font-weight: var(--font-semibold); overflow-wrap: anywhere; }
.ws-qr__actions { display: flex; gap: var(--space-xs); flex-wrap: wrap; }
.ws-qr__loading { display: flex; flex-direction: column; gap: var(--space-sm); }
.ws-qr__error { display: flex; flex-direction: column; gap: var(--space-sm); align-items: flex-start; }

.sev-modal-form { display: flex; flex-direction: column; gap: var(--space-sm); }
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

@media (max-width: 1024px) {
  .ws-cols { grid-template-columns: 1fr; }
  .ws-paper { padding: 0.75rem; }
  .ws-side { display: contents; }
  .ws-actions { order: -1; }
}
@media (max-width: 767px) {
  .ws-cols { display: flex; flex-direction: column; gap: 0.625rem; }
  .ws-context { grid-template-columns: minmax(0, 1fr); gap: var(--space-sm); }
  .ws-context__summary { padding: var(--space-sm) 0 0; border-left: 0; border-top: 1px solid var(--border); }
  .ws-badges { justify-content: flex-start; }
  .ws-paper { width: 100%; max-width: 100%; flex: 0 1 100%; }
  .ws-meta { order: -1; width: 100%; }
  .ws-proses { order: 1; }
  .ws-paper { order: 2; }
  .ws-meta__actions > * { min-width: min(100%, 8.5rem); }
  .ws-proses { width: 100%; }

  .ws-block__actions > * { flex: 1 1 100%; }
  .ws-signer { flex-wrap: wrap; }
  .ws-signer .sev-badge { margin-left: auto; }
  .ws-qr { align-items: flex-start; }
}
@media (min-width: 768px) and (max-width: 1024px) {
  .ws-context { grid-template-columns: minmax(0, 1fr) minmax(18rem, 0.9fr); }
}
@media (max-width: 480px) {
  .ws-title { font-size: var(--text-xl); }
  .ws-trail { padding: 0; }
  .ws-qr { flex-direction: row; gap: var(--space-sm); }
  .ws-qr__image img { width: 6rem; height: 6rem; }
  .ws-qr__actions > * { flex: 1 1 100%; }
}
</style>
