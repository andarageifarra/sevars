<script setup>
import { Archive as ArchiveIcon, ArrowLeft, Check, Download, Forward, Pencil, Plus, Trash2, Undo2 } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import {
  createDisposition,
  deleteDisposition,
  deleteLetter,
  downloadLetterFile,
  forwardDisposition,
  getLetter,
  listRecipients,
  respondDisposition,
  updateDisposition,
  verifyIncomingLetter,
} from '@/api/letters'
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
import { INCOMING_TRAIL_STEPS, incomingTrailIndex } from '@/components/trails'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import ArchiveLetterModal from '@/views/archive/ArchiveLetterModal.vue'
import { archiveIncomingLetter } from '@/api/archive'
import { DISPOSITION_STATUS, LETTER_NATURE, LETTER_STATUS, formatDateId } from './labels'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toast = useToastStore()

const letter = ref(null)
const loading = ref(true)
const loadError = ref('')

const isArchived = computed(() => letter.value?.status === 'archived')
const canManage = computed(() => auth.hasRole('staf_tu') && !isArchived.value)
const canVerify = computed(() => auth.hasRole('kepala_tu') && letter.value?.status === 'registered')
const canCreateDisposition = computed(
  () => auth.hasRole('kepala_sekolah')
    && ['verified', 'disposed', 'in_progress'].includes(letter.value?.status)
    && !isArchived.value,
)
const myId = computed(() => auth.user?.id ?? null)
const canArchive = computed(
  () => canManage.value
    && ['disposed', 'in_progress', 'completed'].includes(letter.value?.status)
    && !letter.value?.archive,
)

const archiveModal = ref({ open: false, saving: false, errors: {} })

async function handleArchive(payload) {
  if (archiveModal.value.saving) return
  archiveModal.value.saving = true
  archiveModal.value.errors = {}
  try {
    await archiveIncomingLetter(letter.value.id, payload)
    toast.success('Surat masuk diarsipkan.')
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

const previewUrl = ref('')
const previewLoading = ref(false)
const previewFailed = ref(false)

const isPdf = computed(() => letter.value?.file?.mime === 'application/pdf')

const recipients = ref([])
const targetUnitOptions = [
  { value: 'wmm', label: 'WMM' },
  { value: 'kesiswaan', label: 'Kesiswaan' },
  { value: 'kurikulum', label: 'Kurikulum' },
  { value: 'sarana_prasarana', label: 'Sarana Prasarana' },
  { value: 'hubin_humas', label: 'Hubin/Humas' },
  { value: 'kepala_tu', label: 'Kepala TU' },
  { value: 'bp_bk', label: 'BP/BK' },
  { value: 'ketua_program', label: 'Ketua Program' },
]
const instructionOptions = [
  { value: 'Proses lebih lanjut', label: 'Proses lebih lanjut' },
  { value: 'Koordinasi/Konfirmasikan', label: 'Koordinasi/Konfirmasikan' },
  { value: 'Masuk ke arsip', label: 'Masuk ke arsip' },
  { value: 'Diskusikan dengan Kepala Sekolah', label: 'Diskusikan dengan Kepala Sekolah' },
  { value: 'Berikan surat jawaban', label: 'Berikan surat jawaban' },
]
const dispositionBatches = computed(() => {
  const grouped = new Map()
  for (const disposition of letter.value?.dispositions ?? []) {
    const key = disposition.batch_id ?? `legacy-${disposition.id}`
    if (!grouped.has(key)) {
      grouped.set(key, {
        id: key,
        created_at: disposition.created_at,
        from: disposition.from,
        instruction_note: disposition.instruction_note,
        target_units: [],
        instructions: [],
      })
    }
    const batch = grouped.get(key)
    if (disposition.target_unit && !batch.target_units.includes(disposition.target_unit)) {
      batch.target_units.push(disposition.target_unit)
    }
    for (const instruction of disposition.instructions ?? [disposition.instruction]) {
      if (instruction && !batch.instructions.includes(instruction)) batch.instructions.push(instruction)
    }
    if (!batch.instruction_note && disposition.instruction_note) {
      batch.instruction_note = disposition.instruction_note
    }
  }
  return [...grouped.values()]
})
const createModal = ref({
  open: false,
  target_units: [],
  recipients_by_unit: {},
  instructions: [],
  instruction_note: '',
  due_at: '',
  errors: {},
  saving: false,
})
const respondModal = ref({ open: false, target: null, status: 'in_progress', note: '', errors: {}, saving: false })
const editModal = ref({ open: false, target: null, instructions: [], instruction_note: '', errors: {}, saving: false })
const confirmDeleteLetter = ref({ open: false, loading: false })
const confirmWithdraw = ref({ open: false, target: null, loading: false })

async function fetchLetter() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await getLetter(route.params.id)
    letter.value = data.data
    maybeAutoPreview()
  } catch (error) {
    const apiError = toApiError(error)
    loadError.value = apiError.status === 404 ? 'Surat masuk ini tidak ditemukan. Periksa kembali tautannya.' : apiError.message
  } finally {
    loading.value = false
  }
}

function fieldError(errors, key) {
  const messages = errors?.[key]
  return Array.isArray(messages) ? messages[0] : messages ?? ''
}

function toDateTimeLocal(date) {
  const pad = (value) => String(value).padStart(2, '0')

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

const minDeadline = toDateTimeLocal(new Date())

function formatDateTimeId(iso) {
  if (!iso) return '—'

  return new Date(iso).toLocaleString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function deadlineLabel(status) {
  return {
    none: 'Tanpa deadline',
    on_time: 'Belum jatuh tempo',
    approaching: 'Mendekati deadline',
    overdue: 'Terlambat',
    completed: 'Selesai',
  }[status] ?? status
}

function deadlineTone(status) {
  return {
    on_time: 'info',
    approaching: 'warning',
    overdue: 'danger',
    completed: 'success',
  }[status] ?? 'neutral'
}

async function openCreate() {
  createModal.value = {
    open: true,
    target_units: [],
    recipients_by_unit: {},
    instructions: [],
    instruction_note: '',
    due_at: '',
    errors: {},
    saving: false,
  }
  if (!recipients.value.length) {
    try {
      const { data } = await listRecipients()
      recipients.value = data.data ?? []
    } catch (error) {
      toast.error(toApiError(error).message)
    }
  }
}

async function handleCreate() {
  createModal.value.saving = true
  createModal.value.errors = {}
  try {
    const assignments = createModal.value.target_units.map((target_unit) => ({
      target_unit,
      to_user_id: Number(createModal.value.recipients_by_unit[target_unit] || 0),
    }))
    const missingRecipient = assignments.some((assignment) => !assignment.to_user_id)
    if (!assignments.length || missingRecipient) {
      createModal.value.errors = { assignments: ['Pilih unit tujuan dan penerima untuk setiap unit.'] }
      return
    }
    if (!createModal.value.instructions.length) {
      createModal.value.errors = { instructions: ['Pilih minimal satu instruksi disposisi.'] }
      return
    }
    const dueAt = createModal.value.due_at
    const parsedDueAt = dueAt ? new Date(dueAt) : null
    if (parsedDueAt && Number.isNaN(parsedDueAt.getTime())) {
      createModal.value.errors = { due_at: ['Masukkan deadline yang valid.'] }
      return
    }

    await createDisposition(letter.value.id, {
      assignments,
      instructions: createModal.value.instructions,
      instruction_note: createModal.value.instruction_note || null,
      due_at: parsedDueAt ? parsedDueAt.toISOString() : null,
    })
    toast.success('Disposisi dibuat.')
    createModal.value.open = false
    await fetchLetter()
  } catch (error) {
    const apiError = toApiError(error)
    createModal.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    createModal.value.saving = false
  }
}

function openRespond(target) {
  respondModal.value = { open: true, target, status: 'in_progress', note: target.note ?? '', errors: {}, saving: false }
}

async function handleRespond() {
  respondModal.value.saving = true
  respondModal.value.errors = {}
  try {
    await respondDisposition(respondModal.value.target.id, {
      status: respondModal.value.status,
      note: respondModal.value.note || null,
    })
    toast.success('Disposisi diproses.')
    respondModal.value.open = false
    await fetchLetter()
  } catch (error) {
    const apiError = toApiError(error)
    respondModal.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    respondModal.value.saving = false
  }
}

function openEdit(target) {
  editModal.value = {
    open: true,
    target,
    instructions: target.instructions?.length ? [...target.instructions] : [target.instruction],
    instruction_note: target.instruction_note ?? '',
    errors: {},
    saving: false,
  }
}

async function handleEdit() {
  editModal.value.saving = true
  editModal.value.errors = {}
  try {
    await updateDisposition(editModal.value.target.id, {
      instructions: editModal.value.instructions,
      instruction_note: editModal.value.instruction_note || null,
    })
    toast.success('Instruksi disposisi diperbarui.')
    editModal.value.open = false
    await fetchLetter()
  } catch (error) {
    const apiError = toApiError(error)
    editModal.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    editModal.value.saving = false
  }
}

function escapePrintText(value) {
  return String(value ?? '—').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
  })[character])
}

function formatLongDateId(value) {
  if (!value) return '—'
  const date = new Date(`${String(value).slice(0, 10)}T00:00:00`)

  return Number.isNaN(date.getTime())
    ? '—'
    : date.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
}

function printDisposition(batch) {
  const printWindow = window.open('', '_blank')
  if (!printWindow) {
    toast.error('Jendela cetak diblokir. Izinkan pop-up lalu coba lagi.')
    return
  }
  const checkedOptions = (options, selected) => options.map((option) => {
    const checked = selected.includes(option.value)
    return `<span class="choice"><i>${checked ? '&#10003;' : ''}</i>${escapePrintText(option.label)}</span>`
  }).join('')
  const natureOptions = [
    { value: 'normal', label: 'Biasa' },
    { value: 'very_urgent', label: 'Sangat segera (SS)' },
    { value: 'urgent', label: 'Segera (S)' },
    { value: 'confidential', label: 'Rahasia (R)' },
  ]
  const unitChoices = checkedOptions(targetUnitOptions, batch.target_units)
  const instructionChoices = checkedOptions(instructionOptions, batch.instructions)
  const natureChoices = checkedOptions(natureOptions, [letter.value.letter_nature])
  const principalName = escapePrintText(batch.from?.name || 'Kepala Sekolah')
  const principalNip = batch.from?.nip ? `NIP. ${escapePrintText(batch.from.nip)}` : ''
  const content = `<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Lembar Disposisi ${escapePrintText(letter.value.registration_number)}</title>
    <style>
      @page{size:A5 portrait;margin:6.35mm 5.08mm}
      *{box-sizing:border-box}
      body{font:9pt "Bookman Old Style",serif;color:#111;margin:0}
      .topline{height:5mm;text-align:right;font-size:8pt}
      h1{text-align:center;font-size:13pt;margin:0 0 5mm;text-transform:uppercase}
      table{border-collapse:collapse;width:100%;table-layout:fixed;margin-bottom:3mm}
      th,td{border:1px solid #222;padding:3px 4px;vertical-align:top}
      th{width:17%;text-align:left;font-weight:600}
      td{overflow-wrap:anywhere}
      .date-col{width:22%}
      .nature-head{width:13%}
      .nature-options{display:grid;grid-template-columns:1fr 1fr;gap:3px 5px}
      .choices{display:grid;grid-template-columns:1fr;gap:4px}
      .choice{display:flex;align-items:flex-start;gap:4px;line-height:1.2}
      .choice i{display:inline-flex;width:10px;height:10px;border:1px solid #222;align-items:center;justify-content:center;font:9px Arial,sans-serif;flex:none}
      .choice-section{display:grid;grid-template-columns:1fr 1fr;border:1px solid #222;margin-bottom:3mm}
      .choice-group{padding:4px 6px}
      .choice-group+ .choice-group{border-left:1px solid #222}
      h2{font-size:9pt;margin:0 0 4px}
      .note{height:25mm;border:1px solid #222;padding:4px;white-space:pre-wrap;overflow-wrap:anywhere}
      .note strong{display:block}
      .signature{width:48%;margin:4mm 0 0 auto;text-align:center;min-height:29mm}
      .signature .role{margin:0}
      .signature .sign-gap{height:15mm}
      .signature strong{display:block;text-decoration:underline}
      .signature .nip{margin:1px 0 0;font-size:8pt}
      @media print{body{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
    </style></head><body>
    <div class="topline">No. Urut: ${escapePrintText(letter.value.agenda_sequence ?? '—')}</div>
    <h1>Lembar Disposisi</h1>
    <table><tbody>
      <tr><th>Surat dari</th><td>${escapePrintText(letter.value.sender)}</td><th class="date-col">Diterima Tgl.</th><td>${escapePrintText(formatLongDateId(letter.value.received_date))}</td></tr>
      <tr><th>No. Agenda</th><td colspan="3">${escapePrintText(letter.value.registration_number)}</td></tr>
      <tr><th>No. Surat</th><td>${escapePrintText(letter.value.letter_number)}</td><th class="nature-head" rowspan="2">Sifat</th><td rowspan="2"><div class="nature-options">${natureChoices}</div></td></tr>
      <tr><th>Tgl. Surat</th><td>${escapePrintText(formatLongDateId(letter.value.letter_date))}</td></tr>
      <tr><th>Perihal</th><td colspan="3">${escapePrintText(letter.value.subject)}</td></tr>
    </tbody></table>
    <div class="choice-section">
      <section class="choice-group"><h2>Diteruskan kepada :</h2><div class="choices">${unitChoices}</div></section>
      <section class="choice-group"><h2>Dengan hormat harap :</h2><div class="choices">${instructionChoices}</div></section>
    </div>
    <div class="note"><strong>Catatan :</strong>${escapePrintText(batch.instruction_note || '')}</div>
    <div class="signature">
      <p class="role">Bandung, ${escapePrintText(formatLongDateId(batch.created_at))}</p>
      <p class="role">Kepala Sekolah</p>
      <div class="sign-gap"></div>
      <strong>${principalName}</strong>
      <p class="nip">${principalNip}</p>
    </div>
    </body></html>`
  printWindow.document.open()
  printWindow.document.write(content)
  printWindow.document.close()
  printWindow.onafterprint = () => printWindow.close()
  setTimeout(() => {
    printWindow.focus()
    printWindow.print()
  }, 250)
}

async function handleVerify() {
  try {
    await verifyIncomingLetter(letter.value.id)
    toast.success('Surat diverifikasi dan diteruskan kepada Kepala Sekolah.')
    await fetchLetter()
  } catch (error) {
    toast.error(toApiError(error).message)
  }
}

async function handleForward(target) {
  try {
    await forwardDisposition(target.id)
    toast.success('Disposisi diteruskan kepada unit terkait.')
    await fetchLetter()
  } catch (error) {
    toast.error(toApiError(error).message)
  }
}

async function handleWithdraw() {
  const target = confirmWithdraw.value.target
  if (!target) return
  confirmWithdraw.value.loading = true
  try {
    await deleteDisposition(target.id)
    toast.success('Disposisi ditarik.')
    confirmWithdraw.value = { open: false, target: null, loading: false }
    await fetchLetter()
  } catch (error) {
    confirmWithdraw.value.loading = false
    toast.error(toApiError(error).message)
  }
}

async function handleDeleteLetter() {
  confirmDeleteLetter.value.loading = true
  try {
    await deleteLetter(letter.value.id)
    toast.success('Surat masuk dihapus.')
    router.push('/app/surat-masuk')
  } catch (error) {
    confirmDeleteLetter.value.loading = false
    toast.error(toApiError(error).message)
  }
}

async function handleDownload() {
  try {
    const response = await downloadLetterFile(letter.value.id)
    const url = URL.createObjectURL(new Blob([response.data], { type: letter.value.file?.mime || 'application/octet-stream' }))
    const a = document.createElement('a')
    a.href = url
    a.download = letter.value.file?.name || 'berkas'
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
  } catch {
    toast.error('Berkas tidak dapat diunduh.')
  }
}

async function handlePreview() {
  if (previewUrl.value || previewLoading.value) return
  previewLoading.value = true
  previewFailed.value = false
  try {
    const response = await downloadLetterFile(letter.value.id)
    previewUrl.value = URL.createObjectURL(new Blob([response.data], { type: 'application/pdf' }))
  } catch {
    previewFailed.value = true
    toast.error('Pratinjau tidak dapat dimuat.')
  } finally {
    previewLoading.value = false
  }
}

function maybeAutoPreview() {
  if (isPdf.value && !previewUrl.value && !previewFailed.value) handlePreview()
}

onBeforeUnmount(() => {
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
})

onMounted(fetchLetter)
watch(
  () => route.params.id,
  () => {
    if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = ''
    previewFailed.value = false
    fetchLetter()
  },
)
</script>

<template>
  <div class="sev-page">
    <div v-if="loading" class="sev-loading" aria-label="Memuat detail surat">
      <AppSkeleton height="1.5rem" width="50%" />
      <AppSkeleton height="1rem" />
      <AppSkeleton height="8rem" />
    </div>

    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="secondary" to="/app/surat-masuk">Kembali</AppButton></template>
      </EmptyState>
    </div>

    <template v-else-if="letter">
      <nav class="ws-crumb" aria-label="Breadcrumb">
        <IconButton label="Kembali ke Surat Masuk" @click="router.push('/app/surat-masuk')">
          <ArrowLeft aria-hidden="true" />
        </IconButton>
        <router-link to="/app/surat-masuk">Surat Masuk</router-link>
      </nav>

      <header class="ws-context">
        <div class="ws-context__main">
          <h1 class="ws-title">{{ letter.subject }}</h1>
          <p class="sev-doc-number ws-ref">{{ letter.letter_number }}</p>
          <div class="ws-badges">
            <StatusBadge :tone="LETTER_STATUS[letter.status]?.tone ?? 'neutral'">
              {{ LETTER_STATUS[letter.status]?.label ?? letter.status }}
            </StatusBadge>
            <StatusBadge v-if="letter.letter_nature" tone="warning">
              {{ LETTER_NATURE[letter.letter_nature] ?? letter.letter_nature }}
            </StatusBadge>
            <span v-if="letter.archive" class="ws-archived-flag">Tersimpan di arsip</span>
          </div>
        </div>
        <section class="ws-context__facts" aria-label="Ringkasan surat">
          <div class="ws-context__fact">
            <span class="sev-meta-label">No. Registrasi</span>
            <strong class="sev-doc-number">{{ letter.registration_number }}</strong>
          </div>
          <div class="ws-context__fact">
            <span class="sev-meta-label">Pengirim</span>
            <strong>{{ letter.sender }}</strong>
          </div>
          <div class="ws-context__fact">
            <span class="sev-meta-label">Tanggal Surat</span>
            <strong>{{ formatDateId(letter.letter_date) }}</strong>
          </div>
          <div class="ws-context__fact">
            <span class="sev-meta-label">Diterima</span>
            <strong>{{ formatDateId(letter.received_date) }}</strong>
          </div>
        </section>
      </header>

      <div class="ws-trail">
        <DocumentTrail
          :steps="INCOMING_TRAIL_STEPS"
          :active="incomingTrailIndex(letter.status)"
          compact
          label="Alur surat masuk"
        />
      </div>

      <div class="ws-cols">
        <!-- Document -->
        <article class="ws-main sev-doc-frame" aria-label="Dokumen surat">
          <div class="sev-doc-frame__head">
            <span class="ws-file-kicker">Berkas surat · {{ letter.file?.name ?? 'tanpa lampiran' }}</span>
            <AppButton v-if="letter.file" variant="ghost" size="sm" @click="handleDownload">
              <Download aria-hidden="true" /> Unduh
            </AppButton>
          </div>
          <template v-if="isPdf">
            <div v-if="previewLoading && !previewUrl" class="ws-preview__loading">
              <AppSkeleton height="1rem" width="40%" />
              <AppSkeleton height="24rem" />
            </div>
            <iframe
              v-else-if="previewUrl"
              :src="previewUrl"
              class="ws-preview__frame"
              title="Pratinjau dokumen surat"
            />
            <div v-else class="ws-preview__fallback">
              <EmptyState
                title="Pratinjau tidak tersedia"
                description="Berkas tidak dapat ditampilkan di peramban."
              >
                <template #action>
                  <AppButton variant="secondary" size="sm" @click="handleDownload">
                    <Download aria-hidden="true" /> Unduh berkas
                  </AppButton>
                </template>
              </EmptyState>
            </div>
          </template>
          <div v-else-if="letter.file" class="ws-filebox">
            <div class="ws-filebox__info">
              <strong>{{ letter.file.name }}</strong>
              <small>{{ letter.file.mime }} · pratinjau langsung hanya untuk PDF</small>
            </div>
            <AppButton variant="secondary" size="sm" @click="handleDownload">
              <Download aria-hidden="true" /> Unduh
            </AppButton>
          </div>
          <div v-else class="ws-nofile">
            <EmptyState title="Tanpa berkas" description="Surat ini dicatat tanpa berkas lampiran." />
          </div>
        </article>

        <!-- Side -->
        <div class="ws-side">
          <section class="ws-meta" aria-label="Informasi dokumen">
            <div v-if="letter.description" class="ws-meta__row">
              <p class="sev-meta-label">Keterangan</p>
              <p class="sev-meta-value">{{ letter.description }}</p>
            </div>
            <div class="ws-meta__row ws-meta__row--inline">
              <p class="sev-meta-label">Status</p>
              <StatusBadge :tone="LETTER_STATUS[letter.status]?.tone ?? 'neutral'">
                {{ LETTER_STATUS[letter.status]?.label ?? letter.status }}
              </StatusBadge>
            </div>
            <div v-if="letter.letter_nature" class="ws-meta__row ws-meta__row--inline">
              <p class="sev-meta-label">Sifat surat</p>
              <span class="sev-meta-value">{{ LETTER_NATURE[letter.letter_nature] ?? letter.letter_nature }}</span>
            </div>
            <div v-if="letter.verified_by" class="ws-meta__row">
              <p class="sev-meta-label">Diverifikasi oleh</p>
              <p class="sev-meta-value">{{ letter.verified_by.name }} · {{ formatDateId(letter.verified_at) }}</p>
            </div>
            <div class="ws-meta__row">
              <p class="sev-meta-label">Dicatat oleh</p>
              <p class="sev-meta-value">{{ letter.creator?.name ?? '—' }}</p>
            </div>
            <div v-if="canVerify" class="ws-meta__actions">
              <AppButton variant="primary" size="sm" @click="handleVerify">
                <Check aria-hidden="true" /> Verifikasi & teruskan
              </AppButton>
            </div>
            <div v-if="canManage" class="ws-meta__actions">
              <AppButton variant="secondary" size="sm" :to="`/app/surat-masuk/${letter.id}/ubah`">
                <Pencil aria-hidden="true" /> Ubah
              </AppButton>
              <AppButton variant="danger" size="sm" @click="confirmDeleteLetter.open = true">
                <Trash2 aria-hidden="true" /> Hapus
              </AppButton>
              <AppButton v-if="canArchive" variant="primary" size="sm" @click="archiveModal.open = true">
                <ArchiveIcon aria-hidden="true" /> Arsipkan
              </AppButton>
            </div>
            <div v-else-if="letter.archive" class="ws-meta__actions">
              <AppButton variant="ghost" size="sm" :to="`/app/arsip/${letter.archive.id}`">
                Lihat arsip
              </AppButton>
            </div>
          </section>
        </div>

        <section class="ws-dispo" aria-label="Disposisi">
            <div class="ws-dispo__head">
              <h2 class="sev-section-title">Disposisi</h2>
              <AppButton v-if="canCreateDisposition" variant="primary" size="sm" @click="openCreate">
                <Plus aria-hidden="true" /> Buat
              </AppButton>
            </div>

            <section
              v-for="batch in dispositionBatches"
              :key="`sheet-${batch.id}`"
              class="ws-dispo-sheet"
              aria-label="Lembar disposisi"
            >
              <div class="ws-dispo-sheet__head">
                <div>
                  <h3>Lembar Disposisi</h3>
                  <p class="sev-caption">No. urut {{ letter.agenda_sequence ?? '—' }} · No. agenda {{ letter.registration_number }}</p>
                </div>
                <AppButton variant="secondary" size="sm" @click="printDisposition(batch)">
                  Cetak lembar
                </AppButton>
              </div>
              <div class="ws-dispo-sheet__facts">
                <span><strong>Surat dari</strong>{{ letter.sender }}</span>
                <span><strong>Diterima Tgl.</strong>{{ formatLongDateId(letter.received_date) }}</span>
                <span><strong>No. agenda</strong>{{ letter.registration_number }}</span>
                <span><strong>No. surat</strong>{{ letter.letter_number }}</span>
                <span><strong>Tgl. surat</strong>{{ formatLongDateId(letter.letter_date) }}</span>
                <span><strong>Sifat</strong>{{ LETTER_NATURE[letter.letter_nature] ?? '—' }}</span>
                <span><strong>Perihal</strong>{{ letter.subject }}</span>
              </div>
              <div class="ws-dispo-sheet__choices">
                <div>
                  <strong>Diteruskan kepada :</strong>
                  <span v-for="unit in targetUnitOptions" :key="unit.value" :class="{ 'is-checked': batch.target_units.includes(unit.value) }">
                    {{ unit.label }}
                  </span>
                </div>
                <div>
                  <strong>Dengan hormat harap :</strong>
                  <span v-for="instruction in instructionOptions" :key="instruction.value" :class="{ 'is-checked': batch.instructions.includes(instruction.value) }">
                    {{ instruction.label }}
                  </span>
                </div>
              </div>
              <div class="ws-dispo-sheet__note">
                <strong>Catatan :</strong>
                <p>{{ batch.instruction_note }}</p>
              </div>
              <div class="ws-dispo-sheet__signature">
                <p>Bandung, {{ formatLongDateId(batch.created_at) }}</p>
                <p>Kepala Sekolah</p>
                <span aria-hidden="true"></span>
                <strong>{{ batch.from?.name ?? 'Kepala Sekolah' }}</strong>
                <small v-if="batch.from?.nip">NIP. {{ batch.from.nip }}</small>
              </div>
            </section>

            <ol v-if="letter.dispositions?.length" class="ws-timeline">
              <li v-for="disp in letter.dispositions" :key="disp.id" class="ws-timeline__item">
                <div class="ws-timeline__top">
                  <div>
                    <p class="ws-timeline__to">Kepada <strong>{{ disp.to?.name }}</strong></p>
                    <p class="sev-caption">Dari {{ disp.from?.name }} · {{ formatDateId(disp.created_at) }}</p>
                  </div>
                  <StatusBadge :tone="DISPOSITION_STATUS[disp.status]?.tone ?? 'neutral'">
                    {{ DISPOSITION_STATUS[disp.status]?.label ?? disp.status }}
                  </StatusBadge>
                </div>
                <p v-if="disp.target_unit_label" class="sev-caption">Unit tujuan: {{ disp.target_unit_label }}</p>
                <p v-for="instruction in disp.instructions ?? [disp.instruction]" :key="instruction" class="ws-timeline__instruction">
                  {{ instruction }}
                </p>
                <p v-if="disp.instruction_note" class="ws-timeline__note">
                  <strong>Catatan:</strong> {{ disp.instruction_note }}
                </p>
                <div v-if="disp.due_at" class="ws-timeline__deadline">
                  <strong>Deadline:</strong> {{ formatDateTimeId(disp.due_at) }}
                  <StatusBadge :tone="deadlineTone(disp.deadline_status)">
                    {{ deadlineLabel(disp.deadline_status) }}
                  </StatusBadge>
                </div>
                <p v-if="disp.note" class="ws-timeline__note">
                  <strong>Tanggapan:</strong> {{ disp.note }}
                </p>
                <div class="ws-timeline__actions">
                  <AppButton
                    v-if="auth.hasRole('kepala_tu') && !disp.forwarded_at && disp.status === 'pending'"
                    variant="primary"
                    size="sm"
                    @click="handleForward(disp)"
                  >
                    <Forward aria-hidden="true" /> Teruskan
                  </AppButton>
                  <AppButton
                    v-if="!isArchived && disp.forwarded_at && disp.to?.id === myId && disp.status !== 'completed'"
                    variant="primary"
                    size="sm"
                    @click="openRespond(disp)"
                  >
                    Proses
                  </AppButton>
                  <template v-if="!isArchived && disp.from?.id === myId && disp.status === 'pending'">
                    <IconButton label="Ubah instruksi" size="sm" @click="openEdit(disp)">
                      <Pencil aria-hidden="true" />
                    </IconButton>
                    <IconButton label="Tarik disposisi" size="sm" @click="confirmWithdraw = { open: true, target: disp, loading: false }">
                      <Undo2 aria-hidden="true" />
                    </IconButton>
                  </template>
                </div>
              </li>
            </ol>

            <EmptyState
              v-else
              title="Belum ada disposisi"
              description="Belum ada disposisi untuk surat ini."
            />
        </section>
      </div>
    </template>

    <!-- Create disposition -->
    <BaseModal :open="createModal.open" title="Buat Disposisi" @close="createModal.open = false">
      <form class="sev-modal-form" @submit.prevent="handleCreate">
        <fieldset class="ws-dispo-checklist">
          <legend>Unit tujuan <span aria-hidden="true">*</span></legend>
          <label v-for="unit in targetUnitOptions" :key="unit.value" class="ws-dispo-checklist__item">
            <input v-model="createModal.target_units" type="checkbox" :value="unit.value">
            <span>{{ unit.label }}</span>
          </label>
          <p v-if="fieldError(createModal.errors, 'assignments')" class="sev-field__error" role="alert">
            {{ fieldError(createModal.errors, 'assignments') }}
          </p>
        </fieldset>
        <div
          v-for="unit in targetUnitOptions.filter((option) => createModal.target_units.includes(option.value))"
          :key="`recipient-${unit.value}`"
          class="ws-dispo-recipient"
        >
          <AppSelect
            v-model="createModal.recipients_by_unit[unit.value]"
            :label="`Penerima: ${unit.label}`"
            placeholder="Pilih penerima…"
            required
            :options="recipients.map((r) => ({ value: r.id, label: `${r.name}, ${r.role_name ?? r.role ?? ''}` }))"
            :error="fieldError(createModal.errors, `assignments.${createModal.target_units.indexOf(unit.value)}.to_user_id`)"
          />
        </div>
        <fieldset class="ws-dispo-checklist">
          <legend>Instruksi atau catatan disposisi <span aria-hidden="true">*</span></legend>
          <label v-for="instruction in instructionOptions" :key="instruction.value" class="ws-dispo-checklist__item">
            <input v-model="createModal.instructions" type="checkbox" :value="instruction.value">
            <span>{{ instruction.label }}</span>
          </label>
          <p v-if="fieldError(createModal.errors, 'instructions')" class="sev-field__error" role="alert">
            {{ fieldError(createModal.errors, 'instructions') }}
          </p>
        </fieldset>
        <AppTextarea
          v-model="createModal.instruction_note"
          label="Catatan tambahan"
          placeholder="Opsional"
          :rows="3"
          :error="fieldError(createModal.errors, 'instruction_note')"
        />
        <TextInput
          v-model="createModal.due_at"
          type="datetime-local"
          label="Deadline"
          :min="minDeadline"
          hint="Opsional. Waktu mengikuti zona waktu perangkat Anda."
          :error="fieldError(createModal.errors, 'due_at')"
        />
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="createModal.open = false">Batal</AppButton>
        <AppButton variant="primary" :loading="createModal.saving" @click="handleCreate">Kirim disposisi</AppButton>
      </template>
    </BaseModal>

    <!-- Respond -->
    <BaseModal :open="respondModal.open" title="Proses Disposisi" @close="respondModal.open = false">
      <form class="sev-modal-form" @submit.prevent="handleRespond">
        <AppSelect
          v-model="respondModal.status"
          label="Status"
          :options="[
            { value: 'in_progress', label: 'Diproses' },
            { value: 'completed', label: 'Selesai' },
          ]"
          :error="fieldError(respondModal.errors, 'status')"
        />
        <AppTextarea
          v-model="respondModal.note"
          label="Tanggapan atau catatan tindak lanjut"
          placeholder="Wajib diisi saat menyelesaikan disposisi…"
          :rows="4"
          :error="fieldError(respondModal.errors, 'note')"
        />
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="respondModal.open = false">Batal</AppButton>
        <AppButton variant="primary" :loading="respondModal.saving" @click="handleRespond">Simpan</AppButton>
      </template>
    </BaseModal>

    <!-- Edit instruction -->
    <BaseModal :open="editModal.open" title="Ubah Instruksi" @close="editModal.open = false">
      <form class="sev-modal-form" @submit.prevent="handleEdit">
        <fieldset class="ws-dispo-checklist">
          <legend>Instruksi atau catatan disposisi <span aria-hidden="true">*</span></legend>
          <label v-for="instruction in instructionOptions" :key="instruction.value" class="ws-dispo-checklist__item">
            <input v-model="editModal.instructions" type="checkbox" :value="instruction.value">
            <span>{{ instruction.label }}</span>
          </label>
          <p v-if="fieldError(editModal.errors, 'instructions')" class="sev-field__error" role="alert">
            {{ fieldError(editModal.errors, 'instructions') }}
          </p>
        </fieldset>
        <AppTextarea
          v-model="editModal.instruction_note"
          label="Catatan tambahan"
          :rows="3"
          :error="fieldError(editModal.errors, 'instruction_note')"
        />
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="editModal.open = false">Batal</AppButton>
        <AppButton variant="primary" :loading="editModal.saving" @click="handleEdit">Simpan</AppButton>
      </template>
    </BaseModal>

    <ConfirmDialog
      :open="confirmWithdraw.open"
      title="Tarik disposisi?"
      message="Disposisi yang masih menunggu dapat ditarik dan akan hilang dari antrean penerima."
      confirm-label="Ya, tarik"
      :loading="confirmWithdraw.loading"
      @close="confirmWithdraw.open = false"
      @confirm="handleWithdraw"
    />

    <ConfirmDialog
      :open="confirmDeleteLetter.open"
      title="Hapus surat masuk?"
      message="Catatan surat beserta seluruh disposisi dan berkasnya akan dihapus permanen."
      confirm-label="Ya, hapus"
      danger
      :loading="confirmDeleteLetter.loading"
      @close="confirmDeleteLetter.open = false"
      @confirm="handleDeleteLetter"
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
.sev-loading { padding: var(--space-xl); display: flex; flex-direction: column; gap: var(--space-md); }

/* ---------- Workspace context band ---------- */
.ws-crumb {
  display: flex; align-items: center; gap: var(--space-xs);
  font-size: var(--text-sm); color: var(--text-muted);
}
.ws-crumb a { color: var(--text-muted); font-weight: var(--font-medium); }
.ws-context {
  display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(20rem, 0.9fr);
  align-items: stretch; gap: 1rem;
  padding-bottom: 0.5rem;
  border-bottom: 1px solid var(--border);
  position: relative;
}
.ws-context::after { display: none; }
.ws-context__main { min-width: 0; display: flex; flex-direction: column; gap: var(--space-xs); }
.ws-context__facts {
  display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));
  align-content: center; gap: 0.65rem 1rem;
  min-width: 0; padding: 0.75rem 1rem;
  border: 1px solid var(--border); border-radius: var(--radius-doc);
  background: var(--surface);
}
.ws-context__fact { display: flex; min-width: 0; flex-direction: column; gap: 0.15rem; }
.ws-context__fact .sev-meta-label { margin: 0; font-size: 0.6rem; }
.ws-context__fact strong { overflow: hidden; color: var(--text-primary); font-size: var(--text-sm); font-weight: var(--font-semibold); text-overflow: ellipsis; white-space: nowrap; }
.ws-context__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; padding-top: 0.25rem; }
.ws-title {
  margin: 0;
  font-size: 1.25rem; font-weight: var(--font-bold);
  line-height: var(--leading-tight); letter-spacing: var(--tracking-tight);
  overflow-wrap: anywhere;
}
.ws-ref { font-size: var(--text-base); }
.ws-badges { display: flex; gap: var(--space-xs); flex-wrap: wrap; margin-top: var(--space-xs); align-items: center; }
.ws-archived-flag {
  font-size: 0.625rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--accent-strong);
}

.ws-trail { margin-top: 0.625rem; }

/* ---------- Workspace columns ---------- */
.ws-cols { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(19rem, 0.9fr); gap: 1rem; align-items: start; margin-top: 0.75rem; }
.ws-main { overflow: hidden; min-width: 0; }
.ws-file-kicker {
  font-size: 0.625rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra); text-transform: uppercase;
  color: var(--text-muted);
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.ws-side { display: flex; flex-direction: column; gap: 0.75rem; min-width: 0; grid-column: 2; }

/* ---------- Preview (document is the hero) ---------- */
.ws-preview__frame { display: block; width: 100%; height: clamp(20rem, calc(100svh - 13rem), 42rem); min-height: 20rem; border: 0; background: #fff; }
.ws-preview__loading { padding: var(--space-md); display: flex; flex-direction: column; gap: var(--space-sm); }
.ws-preview__fallback { padding: var(--space-sm); }
.ws-filebox {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-sm); flex-wrap: wrap;
  padding: var(--space-md);
}
.ws-filebox__info { display: flex; flex-direction: column; gap: 0.125rem; min-width: 0; }
.ws-filebox__info strong { font-size: var(--text-sm); overflow-wrap: anywhere; }
.ws-filebox__info small { font-size: var(--text-xs); color: var(--text-muted); }
.ws-nofile { padding: var(--space-md); }

/* ---------- Side: actions, metadata, disposisi ---------- */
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
  display: flex; flex-direction: column;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-doc);
  padding: 0.45rem 0.7rem;
}
.ws-meta__row { padding: 0.3rem 0; border-bottom: 1px solid var(--divider); }
.ws-meta__row:last-child { border-bottom: 0; }
.ws-meta__row .sev-meta-label { margin-bottom: 0.125rem; font-size: 0.625rem; color: var(--text-muted); }
.ws-meta__row .sev-meta-value { margin: 0; overflow-wrap: anywhere; }
.ws-meta__row--inline { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; }
.ws-meta__row--inline .sev-meta-label { margin-bottom: 0; }
.ws-meta__actions { display: flex; flex-wrap: wrap; gap: 0.375rem; padding-top: 0.625rem; margin-top: 0.25rem; border-top: 1px solid var(--divider); }
.ws-meta__actions > * { flex: 1 1 auto; }

.ws-dispo {
  grid-column: 1 / -1;
  background: var(--surface);
  border: 1px solid var(--border);
  border-top: 2px solid var(--ink);
  border-radius: var(--radius-doc);
  padding: var(--space-sm) var(--space-md) var(--space-md);
}

.ws-dispo__head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-sm); margin-bottom: var(--space-sm); }
.ws-dispo-sheet {
  margin-bottom: var(--space-md); padding: var(--space-md);
  border: 1px solid var(--border); border-radius: var(--radius-md);
  background: var(--surface-muted);
}
.ws-dispo-sheet__head { display: flex; justify-content: space-between; align-items: flex-start; gap: var(--space-sm); }
.ws-dispo-sheet__head h3 { margin: 0; font-size: var(--text-base); }
.ws-dispo-sheet__head p { margin: 0.2rem 0 0; }
.ws-dispo-sheet__facts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.55rem 1rem; margin-top: var(--space-sm); }
.ws-dispo-sheet__facts span { min-width: 0; overflow-wrap: anywhere; font-size: var(--text-sm); }
.ws-dispo-sheet__facts strong,
.ws-dispo-sheet__choices strong { display: block; margin-bottom: 0.15rem; color: var(--text-muted); font-size: var(--text-xs); }
.ws-dispo-sheet__choices { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-md); margin-top: var(--space-sm); }
.ws-dispo-sheet__choices > div { display: grid; grid-template-columns: 1fr 1fr; gap: 0.3rem 0.65rem; }
.ws-dispo-sheet__choices strong { grid-column: 1 / -1; }
.ws-dispo-sheet__choices span { font-size: var(--text-xs); color: var(--text-muted); }
.ws-dispo-sheet__choices span::before { content: '□'; margin-right: 0.35rem; color: var(--text-muted); }
.ws-dispo-sheet__choices span.is-checked { color: var(--text-primary); font-weight: var(--font-semibold); }
.ws-dispo-sheet__choices span.is-checked::before { content: '☑'; color: var(--primary); }
.ws-dispo-sheet__note { min-height: 4rem; margin: var(--space-sm) 0 0; padding: 0.35rem; border: 1px solid var(--border); font-size: var(--text-sm); white-space: pre-wrap; overflow-wrap: anywhere; }
.ws-dispo-sheet__note p { margin: 0.25rem 0 0; }
.ws-dispo-sheet__signature { width: min(16rem, 48%); margin: var(--space-sm) 0 0 auto; text-align: center; font-size: var(--text-sm); }
.ws-dispo-sheet__signature p { margin: 0; }
.ws-dispo-sheet__signature span { display: block; height: 3rem; }
.ws-dispo-sheet__signature strong { display: block; text-decoration: underline; }
.ws-dispo-sheet__signature small { display: block; font-size: var(--text-xs); }
.ws-dispo-checklist { display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem 1rem; padding: 0.75rem; border: 1px solid var(--border); border-radius: var(--radius-md); }
.ws-dispo-checklist legend { padding: 0 0.25rem; font-size: var(--text-sm); font-weight: var(--font-semibold); }
.ws-dispo-checklist__item { display: flex; align-items: flex-start; gap: 0.5rem; font-size: var(--text-sm); }
.ws-dispo-checklist__item input { margin-top: 0.2rem; accent-color: var(--primary); }
.ws-dispo-recipient { padding-left: 1rem; border-left: 2px solid var(--border); }
.ws-timeline { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-sm); }
.ws-timeline__item {
  background: var(--surface);
  border: 1px solid var(--border); border-left: 3px solid var(--primary);
  border-radius: var(--radius-md);
  padding: var(--space-md); display: flex; flex-direction: column; gap: var(--space-sm);
}
.ws-timeline__top { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-sm); }
.ws-timeline__to { margin: 0; font-size: var(--text-sm); }
.ws-timeline__instruction { margin: 0; font-size: var(--text-sm); color: var(--text-primary); overflow-wrap: anywhere; }
.ws-timeline__deadline { display: flex; align-items: center; gap: var(--space-xs); flex-wrap: wrap; font-size: var(--text-xs); color: var(--text-secondary); }
.ws-timeline__deadline strong { color: var(--text-primary); }
.ws-timeline__note { margin: 0; font-size: var(--text-sm); color: var(--text-secondary); background: var(--surface-muted); border-radius: var(--radius-sm); padding: var(--space-sm); overflow-wrap: anywhere; }
.ws-timeline__actions { display: flex; gap: var(--space-xs); align-items: center; }
.sev-modal-form { display: flex; flex-direction: column; gap: var(--space-sm); }

@media (max-width: 1024px) {
  .ws-context { grid-template-columns: minmax(0, 1fr); }
  .ws-cols { grid-template-columns: 1fr; }
  .ws-preview__frame { height: clamp(18rem, 52vh, 28rem); min-height: 0; }
  .ws-side { display: contents; }
  .ws-actions { order: -1; }
}
@media (max-width: 640px) {
  .ws-dispo-sheet__facts { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .ws-dispo-sheet__choices { grid-template-columns: 1fr; }
  .ws-dispo-checklist { grid-template-columns: 1fr; }
}
@media (max-width: 767px) {
  .ws-cols { display: flex; flex-direction: column; gap: 0.625rem; }
  .ws-main { width: 100%; max-width: 100%; flex: 0 1 100%; }
  .ws-preview__frame { width: 100%; max-width: 100%; }
  .ws-meta { order: -1; width: 100%; }
  .ws-meta__actions > * { min-width: min(100%, 8.5rem); }
  .ws-dispo { width: 100%; padding: 0.625rem; }
  .ws-timeline__top { flex-direction: column; }
  .ws-timeline__actions { flex-wrap: wrap; }
}
@media (max-width: 480px) {
  .ws-title { font-size: var(--text-xl); }
  .ws-preview__frame { height: 20rem; }
  .ws-meta__row--inline { align-items: flex-start; }
}
</style>
