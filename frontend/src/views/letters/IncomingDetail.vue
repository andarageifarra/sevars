<script setup>
import { Archive as ArchiveIcon, Download, Eye, Pencil, Plus, Trash2, Undo2 } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toApiError } from '@/api/client'
import {
  createDisposition,
  deleteDisposition,
  deleteLetter,
  downloadLetterFile,
  getLetter,
  listRecipients,
  respondDisposition,
  updateDisposition,
} from '@/api/letters'
import AppButton from '@/components/AppButton.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import AppTextarea from '@/components/AppTextarea.vue'
import BaseModal from '@/components/BaseModal.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import DocumentPreview from '@/components/DocumentPreview.vue'
import EmptyState from '@/components/EmptyState.vue'
import IconButton from '@/components/IconButton.vue'
import PageHeader from '@/components/PageHeader.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import ArchiveLetterModal from '@/views/archive/ArchiveLetterModal.vue'
import { archiveIncomingLetter } from '@/api/archive'
import { DISPOSITION_STATUS, LETTER_PRIORITY, LETTER_STATUS, formatDateId } from './labels'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toast = useToastStore()

const letter = ref(null)
const loading = ref(true)
const loadError = ref('')

const canManage = computed(() => auth.hasRole('staf_tu'))
const myId = computed(() => auth.user?.id ?? null)
const canArchive = computed(
  () => canManage.value
    && ['disposed', 'in_progress'].includes(letter.value?.status)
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

const recipients = ref([])
const createModal = ref({ open: false, to_user_id: '', instruction: '', errors: {}, saving: false })
const respondModal = ref({ open: false, target: null, status: 'in_progress', note: '', errors: {}, saving: false })
const editModal = ref({ open: false, target: null, instruction: '', errors: {}, saving: false })
const confirmDeleteLetter = ref({ open: false, loading: false })
const confirmWithdraw = ref({ open: false, target: null, loading: false })

async function fetchLetter() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await getLetter(route.params.id)
    letter.value = data.data
  } catch (error) {
    const apiError = toApiError(error)
    loadError.value = apiError.status === 404 ? 'Data tidak ditemukan. Periksa kembali alamat.' : apiError.message
  } finally {
    loading.value = false
  }
}

function fieldError(errors, key) {
  const messages = errors?.[key]
  return Array.isArray(messages) ? messages[0] : messages ?? ''
}

async function openCreate() {
  createModal.value = { open: true, to_user_id: '', instruction: '', errors: {}, saving: false }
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
    await createDisposition(letter.value.id, {
      to_user_id: Number(createModal.value.to_user_id),
      instruction: createModal.value.instruction,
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
  editModal.value = { open: true, target, instruction: target.instruction, errors: {}, saving: false }
}

async function handleEdit() {
  editModal.value.saving = true
  editModal.value.errors = {}
  try {
    await updateDisposition(editModal.value.target.id, { instruction: editModal.value.instruction })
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
  if (previewUrl.value) return
  previewLoading.value = true
  try {
    const response = await downloadLetterFile(letter.value.id)
    previewUrl.value = URL.createObjectURL(new Blob([response.data], { type: 'application/pdf' }))
  } catch {
    toast.error('Pratinjau tidak dapat dimuat.')
  } finally {
    previewLoading.value = false
  }
}

onBeforeUnmount(() => {
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
})

onMounted(fetchLetter)
watch(
  () => route.params.id,
  () => {
    previewUrl.value = ''
    fetchLetter()
  },
)
</script>

<template>
  <div>
    <PageHeader
      :title="letter?.letter_number ?? 'Surat Masuk'"
      description="Detail catatan surat, berkas, dan riwayat disposisi."
      :breadcrumb="[
        { label: 'SEVARS', to: '/app/dashboard' },
        { label: 'Surat Masuk', to: '/app/surat-masuk' },
        { label: 'Detail' },
      ]"
      back-to="/app/surat-masuk"
    >
      <template v-if="letter && canManage" #actions>
        <AppButton variant="secondary" :to="`/app/surat-masuk/${letter.id}/ubah`">
          <Pencil aria-hidden="true" /> Ubah
        </AppButton>
        <AppButton v-if="canArchive" variant="primary" @click="archiveModal.open = true">
          <ArchiveIcon aria-hidden="true" /> Arsipkan
        </AppButton>
        <AppButton
          v-if="letter.archive"
          variant="ghost"
          :to="`/app/arsip/${letter.archive.id}`"
        >
          Lihat arsip
        </AppButton>
        <AppButton variant="danger" @click="confirmDeleteLetter.open = true">
          <Trash2 aria-hidden="true" /> Hapus
        </AppButton>
      </template>
    </PageHeader>

    <div v-if="loading" class="sev-card sev-loading" aria-label="Memuat detail surat">
      <AppSkeleton height="1.5rem" width="50%" />
      <AppSkeleton height="1rem" />
      <AppSkeleton height="8rem" />
    </div>

    <div v-else-if="loadError" class="sev-card">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="secondary" to="/app/surat-masuk">Kembali</AppButton></template>
      </EmptyState>
    </div>

    <template v-else-if="letter">
      <div class="sev-detail-grid">
        <!-- Metadata -->
        <section class="sev-card sev-meta" aria-label="Metadata surat">
          <div class="sev-meta__head">
            <h2 class="sev-section-title">Informasi Surat</h2>
            <div class="sev-meta__badges">
              <StatusBadge :tone="LETTER_STATUS[letter.status]?.tone ?? 'neutral'">
                {{ LETTER_STATUS[letter.status]?.label ?? letter.status }}
              </StatusBadge>
              <StatusBadge :tone="LETTER_PRIORITY[letter.priority]?.tone ?? 'neutral'">
                {{ LETTER_PRIORITY[letter.priority]?.label ?? letter.priority }}
              </StatusBadge>
            </div>
          </div>
          <dl class="sev-meta__list">
            <div><dt>No. Registrasi</dt><dd>{{ letter.registration_number }}</dd></div>
            <div><dt>No. Surat</dt><dd>{{ letter.letter_number }}</dd></div>
            <div><dt>Tanggal Surat</dt><dd>{{ formatDateId(letter.letter_date) }}</dd></div>
            <div><dt>Tanggal Diterima</dt><dd>{{ formatDateId(letter.received_date) }}</dd></div>
            <div><dt>Pengirim</dt><dd>{{ letter.sender }}</dd></div>
            <div><dt>Perihal</dt><dd>{{ letter.subject }}</dd></div>
            <div v-if="letter.description"><dt>Keterangan</dt><dd>{{ letter.description }}</dd></div>
            <div><dt>Dicatat oleh</dt><dd>{{ letter.creator?.name ?? '—' }}</dd></div>
          </dl>
          <div v-if="letter.file" class="sev-filebox">
            <div class="sev-filebox__info">
              <strong>{{ letter.file.name }}</strong>
              <small>{{ letter.file.mime }}</small>
            </div>
            <div class="sev-filebox__actions">
              <AppButton
                v-if="letter.file.mime === 'application/pdf'"
                variant="secondary"
                size="sm"
                :loading="previewLoading"
                @click="handlePreview"
              >
                <Eye aria-hidden="true" /> Pratinjau
              </AppButton>
              <AppButton variant="secondary" size="sm" @click="handleDownload">
                <Download aria-hidden="true" /> Unduh
              </AppButton>
            </div>
          </div>
          <DocumentPreview
            v-if="previewUrl"
            title="Pratinjau berkas"
            :file-url="previewUrl"
            :meta="[{ label: 'Berkas', value: letter.file?.name ?? '' }]"
          />
        </section>

        <!-- Dispositions -->
        <section class="sev-card sev-dispo" aria-label="Riwayat disposisi">
          <div class="sev-dispo__head">
            <h2 class="sev-section-title">Disposisi</h2>
            <AppButton v-if="canManage" variant="primary" size="sm" @click="openCreate">
              <Plus aria-hidden="true" /> Buat Disposisi
            </AppButton>
          </div>

          <ol v-if="letter.dispositions?.length" class="sev-timeline">
            <li v-for="disp in letter.dispositions" :key="disp.id" class="sev-timeline__item">
              <div class="sev-timeline__top">
                <div>
                  <p class="sev-timeline__to">Kepada: <strong>{{ disp.to?.name }}</strong></p>
                  <p class="sev-caption">Dari {{ disp.from?.name }} · {{ formatDateId(disp.created_at) }}</p>
                </div>
                <StatusBadge :tone="DISPOSITION_STATUS[disp.status]?.tone ?? 'neutral'">
                  {{ DISPOSITION_STATUS[disp.status]?.label ?? disp.status }}
                </StatusBadge>
              </div>
              <p class="sev-timeline__instruction">{{ disp.instruction }}</p>
              <p v-if="disp.note" class="sev-timeline__note">
                <strong>Tanggapan:</strong> {{ disp.note }}
              </p>
              <div class="sev-timeline__actions">
                <AppButton
                  v-if="disp.to?.id === myId && disp.status !== 'completed'"
                  variant="primary"
                  size="sm"
                  @click="openRespond(disp)"
                >
                  Proses
                </AppButton>
                <template v-if="disp.from?.id === myId && disp.status === 'pending'">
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
            description="Riwayat disposisi surat ini akan tercatat di sini dan tidak dapat diubah setelah diproses."
          />
        </section>
      </div>
    </template>

    <!-- Create disposition -->
    <BaseModal :open="createModal.open" title="Buat Disposisi" @close="createModal.open = false">
      <form class="sev-modal-form" @submit.prevent="handleCreate">
        <AppSelect
          v-model="createModal.to_user_id"
          label="Penerima"
          placeholder="Pilih penerima…"
          required
          :options="recipients.map((r) => ({ value: r.id, label: `${r.name} — ${r.role_name ?? r.role ?? ''}` }))"
          :error="fieldError(createModal.errors, 'to_user_id')"
        />
        <AppTextarea
          v-model="createModal.instruction"
          label="Instruksi"
          placeholder="Tulis instruksi disposisi…"
          required
          :rows="4"
          :error="fieldError(createModal.errors, 'instruction')"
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
          label="Tanggapan / catatan tindak lanjut"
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
        <AppTextarea
          v-model="editModal.instruction"
          label="Instruksi"
          required
          :rows="4"
          :error="fieldError(editModal.errors, 'instruction')"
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
.sev-detail-grid { display: grid; grid-template-columns: 1.1fr 1fr; gap: var(--space-lg); align-items: start; }
.sev-meta, .sev-dispo { padding: var(--space-xl); }
.sev-meta__head { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-md); flex-wrap: wrap; margin-bottom: var(--space-md); }
.sev-meta__badges { display: flex; gap: var(--space-xs); flex-wrap: wrap; }
.sev-meta__list { margin: 0; display: flex; flex-direction: column; }
.sev-meta__list > div {
  display: grid; grid-template-columns: 10rem 1fr; gap: var(--space-md);
  padding: var(--space-sm) 0; border-bottom: 1px solid var(--divider);
  font-size: var(--text-sm);
}
.sev-meta__list > div:last-child { border-bottom: 0; }
.sev-meta__list dt { color: var(--text-muted); }
.sev-meta__list dd { margin: 0; color: var(--text-primary); overflow-wrap: anywhere; }
.sev-filebox {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-md); flex-wrap: wrap;
  margin-top: var(--space-md); padding: var(--space-md);
  background: var(--surface-muted); border: 1px solid var(--border); border-radius: var(--radius-md);
}
.sev-filebox__info { display: flex; flex-direction: column; min-width: 0; }
.sev-filebox__info strong { font-size: var(--text-sm); overflow-wrap: anywhere; }
.sev-filebox__info small { font-size: var(--text-xs); color: var(--text-muted); }
.sev-filebox__actions { display: flex; gap: var(--space-xs); flex-wrap: wrap; }
.sev-dispo__head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-md); margin-bottom: var(--space-md); }
.sev-timeline { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-md); }
.sev-timeline__item {
  border: 1px solid var(--border); border-radius: var(--radius-md);
  padding: var(--space-md); display: flex; flex-direction: column; gap: var(--space-sm);
  border-left: 3px solid var(--primary);
}
.sev-timeline__top { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-sm); }
.sev-timeline__to { margin: 0; font-size: var(--text-sm); }
.sev-timeline__instruction { margin: 0; font-size: var(--text-sm); color: var(--text-primary); }
.sev-timeline__note { margin: 0; font-size: var(--text-sm); color: var(--text-secondary); background: var(--surface-muted); border-radius: var(--radius-sm); padding: var(--space-sm); }
.sev-timeline__actions { display: flex; gap: var(--space-xs); align-items: center; }
.sev-modal-form { display: flex; flex-direction: column; gap: var(--space-md); }
@media (max-width: 1024px) {
  .sev-detail-grid { grid-template-columns: 1fr; }
}
@media (max-width: 480px) {
  .sev-meta, .sev-dispo { padding: var(--space-lg); }
  .sev-meta__list > div { grid-template-columns: 1fr; gap: 0; }
}
</style>
