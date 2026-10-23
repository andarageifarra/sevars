<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { toApiError } from '@/api/client'
import {
  approveUser,
  createUser,
  deleteUser,
  listRoles,
  listUsers,
  reactivateUser,
  rejectUser,
  suspendUser,
  updateUser,
} from '@/api/users'
import AppButton from '@/components/AppButton.vue'
import AppPagination from '@/components/AppPagination.vue'
import AppSelect from '@/components/AppSelect.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import BaseModal from '@/components/BaseModal.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import DataTable from '@/components/DataTable.vue'
import EmptyState from '@/components/EmptyState.vue'
import MobileDataCard from '@/components/MobileDataCard.vue'
import PageHeader from '@/components/PageHeader.vue'
import SearchInput from '@/components/SearchInput.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import TextInput from '@/components/TextInput.vue'
import { roleLabel as canonicalRoleLabel } from '@/layouts/nav'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const auth = useAuthStore()
const toast = useToastStore()

const myId = computed(() => auth.user?.id ?? null)

const rows = ref([])
const meta = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0, from: null, to: null })
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const status = ref('')

const roles = ref([])
const editor = ref({ open: false, id: null, form: blankForm(), errors: {}, saving: false })
const confirmState = ref({ open: false, mode: null, target: null, loading: false })

const columns = [
  { key: 'name', label: 'Pengguna' },
  { key: 'role', label: 'Peran', align: 'center' },
  { key: 'status', label: 'Status', align: 'center' },
  { key: 'position', label: 'Jabatan' },
]

const pendingTotal = ref(null)
const isFiltering = computed(() => search.value.trim() !== '' || status.value !== '')
const emptyTitle = computed(() => (isFiltering.value ? 'Tidak ada pengguna yang sesuai' : 'Belum ada pengguna'))
const emptyDescription = computed(() => (
  isFiltering.value
    ? 'Tidak ada hasil — ubah filter.'
    : 'Pengguna yang didaftarkan tercatat di sini.'
))

const ROLE_TONE = { admin: 'primary', staf_tu: 'info', kepala_tu: 'warning', kepala_sekolah: 'success' }
const ROLE_LABEL = { admin: 'Admin', staf_tu: 'Staf TU', kepala_tu: 'Kepala TU', kepala_sekolah: 'Kepala Sekolah' }
const roleName = (row) => ROLE_LABEL[row.role?.slug] ?? canonicalRoleLabel(row.role?.slug) ?? row.role?.name ?? '—'
const STATUS_TONE = { pending: 'warning', active: 'success', suspended: 'danger', rejected: 'neutral' }
const STATUS_LABEL = { pending: 'Menunggu', active: 'Aktif', suspended: 'Ditangguhkan', rejected: 'Ditolak' }

function blankForm() {
  return {
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    role_id: '',
    nip: '',
    position: '',
    phone: '',
    signature_image: null,
    status: 'active',
  }
}

async function fetchUsers(page = 1) {
  loading.value = true
  loadError.value = ''
  try {
    const params = { page, per_page: 15 }
    if (search.value.trim()) params.search = search.value.trim()
    if (status.value) params.status = status.value
    const [listRes, pendingRes] = await Promise.all([
      listUsers(params),
      listUsers({ status: 'pending', per_page: 1 }),
    ])
    rows.value = listRes.data.data ?? []
    meta.value = { ...meta.value, ...(listRes.data.meta ?? {}) }
    pendingTotal.value = pendingRes.data.meta?.total ?? null
  } catch (error) {
    loadError.value = toApiError(error).message
  } finally {
    loading.value = false
  }
}

async function ensureRoles() {
  if (roles.value.length) return
  try {
    const { data } = await listRoles()
    roles.value = data.data ?? []
  } catch {
    roles.value = []
  }
}

watch(status, () => fetchUsers(1))

function openCreate() {
  editor.value = { open: true, id: null, form: blankForm(), errors: {}, saving: false }
  ensureRoles()
}

function openEdit(row) {
  editor.value = {
    open: true,
    id: row.id,
    form: {
      name: row.name,
      email: row.email,
      password: '',
      password_confirmation: '',
      role_id: String(row.role?.id ?? ''),
      nip: row.nip ?? '',
      position: row.position ?? '',
      phone: row.phone ?? '',
      signature_image: null,
      status: row.status,
    },
    errors: {},
    saving: false,
  }
  ensureRoles()
}

async function handleSave() {
  if (editor.value.saving) return
  editor.value.saving = true
  editor.value.errors = {}
  try {
    if (editor.value.id) {
      const form = { ...editor.value.form }
      delete form.signature_image
      form.role_id = Number(form.role_id)
      if (!form.password) {
        delete form.password
        delete form.password_confirmation
      }
      await updateUser(editor.value.id, form)
      toast.success('Pengguna diperbarui.')
    } else {
      const form = new FormData()
      for (const [key, value] of Object.entries(editor.value.form)) {
        if (key === 'signature_image') continue
        if (value !== null && value !== undefined) form.append(key, String(value))
      }
      form.set('role_id', String(editor.value.form.role_id))
      if (editor.value.form.signature_image) {
        form.set('signature_image', editor.value.form.signature_image)
      } else {
        editor.value.errors = { signature_image: ['Tanda tangan wajib diunggah.'] }
        return
      }
      await createUser(form)
      toast.success('Pengguna dibuat.')
    }
    editor.value.open = false
    await fetchUsers(meta.value.current_page)
    if (!rows.value.length && meta.value.current_page > 1) {
      await fetchUsers(meta.value.current_page - 1)
    }
  } catch (error) {
    const apiError = toApiError(error)
    editor.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    editor.value.saving = false
  }
}

function askConfirm(mode, target) {
  confirmState.value = { open: true, mode, target, loading: false }
}

const CONFIRM_TEXT = {
  approve: { title: 'Setujui akun?', message: (t) => `Akun ${t.name} akan diaktifkan.`, confirm: 'Ya, setujui', danger: false },
  reject: { title: 'Tolak pendaftaran?', message: (t) => `Pendaftaran ${t.name} akan ditolak.`, confirm: 'Ya, tolak', danger: true },
  suspend: { title: 'Tangguhkan akun?', message: (t) => `Akun ${t.name} ditangguhkan dan sesinya dicabut.`, confirm: 'Ya, tangguhkan', danger: true },
  reactivate: { title: 'Aktifkan kembali?', message: (t) => `Akun ${t.name} akan diaktifkan.`, confirm: 'Ya, aktifkan', danger: false },
  delete: { title: 'Hapus pengguna?', message: (t) => `Akun ${t.name} dihapus permanen beserta sesinya.`, confirm: 'Ya, hapus', danger: true },
}

async function handleConfirm() {
  const { mode, target } = confirmState.value
  if (!mode || !target) return
  if (confirmState.value.loading) return
  confirmState.value.loading = true
  try {
    if (mode === 'approve') await approveUser(target.id)
    else if (mode === 'reject') await rejectUser(target.id)
    else if (mode === 'suspend') await suspendUser(target.id)
    else if (mode === 'reactivate') await reactivateUser(target.id)
    else await deleteUser(target.id)
    const MSG = {
      approve: 'Akun diaktifkan.',
      reject: 'Pendaftaran ditolak.',
      suspend: 'Akun ditangguhkan dan sesinya dicabut.',
      reactivate: 'Akun diaktifkan kembali.',
      delete: 'Pengguna dihapus.',
    }
    toast.success(MSG[mode] ?? 'Berhasil diproses.')
    confirmState.value = { open: false, mode: null, target: null, loading: false }
    await fetchUsers(meta.value.current_page)
    if (!rows.value.length && meta.value.current_page > 1) {
      await fetchUsers(meta.value.current_page - 1)
    }
  } catch (error) {
    confirmState.value.loading = false
    toast.error(toApiError(error).message)
  }
}

function fieldError(key) {
  const messages = editor.value.errors?.[key]
  return Array.isArray(messages) ? messages[0] : messages ?? ''
}

function rowActions(row) {
  const actions = []
  const selfId = myId.value
  if (row.status === 'pending') {
    actions.push('approve', 'reject')
  }
  if (row.status === 'active' && row.id !== selfId) {
    actions.push('suspend')
  }
  if ((row.status === 'suspended' || row.status === 'rejected') && row.id !== selfId) {
    actions.push('reactivate')
  }
  actions.push('edit')
  if (row.id !== selfId) {
    actions.push('delete')
  }
  return actions
}

const ACTION_LABEL = { approve: 'Setujui', reject: 'Tolak', suspend: 'Tangguhkan', reactivate: 'Aktifkan', edit: 'Ubah', delete: 'Hapus' }

function runAction(action, row) {
  if (action === 'edit') {
    openEdit(row)
    return
  }
  askConfirm(action, row)
}

onMounted(() => fetchUsers(1))
</script>

<template>
  <div class="sev-page">
    <PageHeader
      title="Pengguna"
    >
      <template #actions>
        <AppButton variant="primary" @click="openCreate">Tambah Pengguna</AppButton>
      </template>
    </PageHeader>

    <div class="sev-toolbar" role="search">
      <SearchInput v-model="search" placeholder="Cari nama atau email…" @search="fetchUsers(1)" @clear="fetchUsers(1)" />
      <AppSelect
        v-model="status"
        label="Filter status"
        hide-label
        placeholder="Semua status"
        :options="[
          { value: 'pending', label: 'Menunggu' },
          { value: 'active', label: 'Aktif' },
          { value: 'suspended', label: 'Ditangguhkan' },
          { value: 'rejected', label: 'Ditolak' },
        ]"
      />
    </div>

    <div v-if="loading" class="sev-loading" aria-label="Memuat pengguna">
      <AppSkeleton height="1rem" />
      <AppSkeleton height="1rem" width="80%" />
    </div>

    <div v-else-if="loadError">
      <EmptyState title="Gagal memuat data" :description="loadError">
        <template #action><AppButton variant="primary" @click="fetchUsers(meta.current_page)">Coba lagi</AppButton></template>
      </EmptyState>
    </div>

    <template v-else>
      <DataTable
        :columns="columns"
        :rows="rows"
        :caption="pendingTotal !== null ? `${meta.total} staf · ${pendingTotal} menunggu` : `${meta.total} staf`"
        :empty-title="emptyTitle"
        :empty-description="emptyDescription"
      >
        <template #cell-name="{ row }">
          <span class="sev-idx-subject">
            <strong>{{ row.name }} <span v-if="row.id === myId" class="sev-you">(Anda)</span></strong>
            <small>{{ row.email }}</small>
          </span>
        </template>
        <template #cell-role="{ row }">
          <StatusBadge :tone="ROLE_TONE[row.role?.slug] ?? 'neutral'">
            {{ roleName(row) }}
          </StatusBadge>
        </template>
        <template #cell-status="{ row }">
          <StatusBadge :tone="STATUS_TONE[row.status] ?? 'neutral'">
            {{ STATUS_LABEL[row.status] ?? row.status }}
          </StatusBadge>
        </template>
        <template #cell-position="{ row }">{{ row.position || '—' }}</template>
        <template #actions="{ row }">
          <div class="sev-row-actions">
            <AppButton
              v-for="action in rowActions(row)"
              :key="action"
              variant="ghost"
              size="sm"
              @click="runAction(action, row)"
            >
              {{ ACTION_LABEL[action] }}
            </AppButton>
          </div>
        </template>
        <template #card="{ rows: cardRows }">
          <MobileDataCard
            v-for="row in cardRows"
            :key="row.id"
            :title="row.name"
            :fields="[
              { key: 'email', label: 'Email', value: row.email },
              { key: 'role', label: 'Peran', value: roleName(row) },
              { key: 'position', label: 'Jabatan', value: row.position || '—' },
              { key: 'status', label: 'Status', value: STATUS_LABEL[row.status] ?? row.status },
            ]"
          >
            <template #actions>
              <AppButton
                v-for="action in rowActions(row)"
                :key="action"
                variant="secondary"
                size="sm"
                @click="runAction(action, row)"
              >
                {{ ACTION_LABEL[action] }}
              </AppButton>
            </template>
          </MobileDataCard>
        </template>
      </DataTable>

      <div v-if="rows.length" class="sev-pagination-wrap">
        <AppPagination
          :current-page="meta.current_page"
          :last-page="meta.last_page"
          :per-page="meta.per_page"
          :total="meta.total"
          :from="meta.from"
          :to="meta.to"
          @page="fetchUsers"
        />
      </div>
    </template>

    <BaseModal :open="editor.open" :title="editor.id ? 'Ubah Pengguna' : 'Tambah Pengguna'" size="lg" @close="editor.open = false">
      <form class="sev-modal-form" @submit.prevent="handleSave">
        <div class="sev-form__grid">
          <TextInput v-model="editor.form.name" label="Nama lengkap" required :error="fieldError('name')" />
          <TextInput v-model="editor.form.email" label="Email" type="email" required :error="fieldError('email')" />
        </div>
        <div class="sev-form__grid">
          <TextInput
            v-model="editor.form.password"
            label="Kata sandi"
            type="password"
            :placeholder="editor.id ? 'Kosongkan bila tidak diubah' : 'Minimal 8 karakter'"
            :required="!editor.id"
            :error="fieldError('password')"
          />
          <TextInput
            v-model="editor.form.password_confirmation"
            label="Konfirmasi kata sandi"
            type="password"
            :required="!editor.id && !!editor.form.password"
          />
        </div>
        <div class="sev-form__grid">
          <AppSelect
            v-model="editor.form.role_id"
            label="Peran"
            required
            :options="roles.map((r) => ({ value: String(r.id), label: r.name }))"
            :error="fieldError('role_id')"
          />
          <AppSelect
            v-model="editor.form.status"
            label="Status"
            :options="[
              { value: 'active', label: 'Aktif' },
              { value: 'pending', label: 'Menunggu' },
            ]"
            :error="fieldError('status')"
          />
        </div>
        <div class="sev-form__grid">
          <TextInput v-model="editor.form.nip" label="NIP (opsional)" :error="fieldError('nip')" />
          <TextInput v-model="editor.form.phone" label="Telepon (opsional)" :error="fieldError('phone')" />
        </div>
        <TextInput v-model="editor.form.position" label="Jabatan (opsional)" :error="fieldError('position')" />
        <label v-if="!editor.id" class="sev-user-signature">
          <span class="sev-field__label">Tanda tangan pengguna (PNG/JPG, maks. 2 MB) *</span>
          <input
            type="file"
            accept="image/png,image/jpeg"
            required
            @change="editor.form.signature_image = $event.target.files?.[0] ?? null"
          />
          <span v-if="fieldError('signature_image')" class="sev-field__error" role="alert">{{ fieldError('signature_image') }}</span>
        </label>
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="editor.open = false">Batal</AppButton>
        <AppButton variant="primary" :loading="editor.saving" @click="handleSave">Simpan</AppButton>
      </template>
    </BaseModal>

    <ConfirmDialog
      :open="confirmState.open"
      :title="confirmState.mode ? CONFIRM_TEXT[confirmState.mode].title : 'Konfirmasi'"
      :message="confirmState.mode ? CONFIRM_TEXT[confirmState.mode].message(confirmState.target) : ''"
      :confirm-label="confirmState.mode ? CONFIRM_TEXT[confirmState.mode].confirm : 'Ya'"
      :danger="confirmState.mode ? CONFIRM_TEXT[confirmState.mode].danger : false"
      :loading="confirmState.loading"
      @close="confirmState.open = false"
      @confirm="handleConfirm"
    />
  </div>
</template>

<style scoped>
.sev-toolbar { display: grid; grid-template-columns: 1fr 10rem; gap: var(--space-sm); }
.sev-loading { padding: var(--space-lg); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-you { font-size: var(--text-xs); color: var(--text-muted); font-weight: var(--font-regular); }
.sev-idx-subject { display: flex; flex-direction: column; min-width: 0; }
.sev-idx-subject strong { font-size: var(--text-sm); font-weight: var(--font-semibold); color: var(--text-primary); overflow-wrap: anywhere; }
.sev-idx-subject small { font-size: var(--text-xs); color: var(--text-muted); overflow-wrap: anywhere; }
.sev-row-actions { display: inline-flex; gap: 0.125rem; flex-wrap: wrap; justify-content: flex-end; }
.sev-pagination-wrap { margin-top: var(--space-md); }
.sev-modal-form { display: flex; flex-direction: column; gap: var(--space-md); }
.sev-user-signature { display: flex; flex-direction: column; gap: 0.35rem; font-size: var(--text-sm); }
.sev-form__grid { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-md); }
@media (max-width: 640px) {
  .sev-form__grid { grid-template-columns: 1fr; }
}
</style>
