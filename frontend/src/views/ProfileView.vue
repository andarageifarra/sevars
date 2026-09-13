<script setup>
import { KeyRound, Pencil } from 'lucide-vue-next'
import { computed, ref } from 'vue'
import { toApiError } from '@/api/client'
import { updateUser } from '@/api/users'
import AppButton from '@/components/AppButton.vue'
import BaseModal from '@/components/BaseModal.vue'
import PageHeader from '@/components/PageHeader.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import TextInput from '@/components/TextInput.vue'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const auth = useAuthStore()
const toast = useToastStore()

const editModal = ref({ open: false, form: { name: '', phone: '', position: '', nip: '' }, errors: {}, saving: false })
const passwordModal = ref({ open: false, form: { password: '', password_confirmation: '' }, errors: {}, saving: false })

const ROLE_LABEL = { admin: 'Admin', staf_tu: 'Staf TU', kepala_sekolah: 'Kepala Sekolah' }
const roleLabel = computed(() => ROLE_LABEL[auth.roleSlug] ?? 'Pengguna')
const STATUS_TONE = { pending: 'warning', active: 'success', suspended: 'danger', rejected: 'neutral' }
const STATUS_LABEL = { pending: 'Menunggu persetujuan', active: 'Aktif', suspended: 'Ditangguhkan', rejected: 'Ditolak' }
const statusTone = computed(() => STATUS_TONE[auth.user?.status] ?? 'neutral')
const statusLabel = computed(() => STATUS_LABEL[auth.user?.status] ?? (auth.user?.status ?? '—'))

const initials = computed(() => {
  const name = auth.user?.name ?? '?'
  return name.split(' ').filter(Boolean).slice(0, 2).map((p) => p[0].toUpperCase()).join('')
})

function formatDate(iso) {
  if (!iso) return '—'
  try {
    return new Date(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
  } catch {
    return '—'
  }
}

function openEdit() {
  editModal.value = {
    open: true,
    form: {
      name: auth.user?.name ?? '',
      phone: auth.user?.phone ?? '',
      position: auth.user?.position ?? '',
      nip: auth.user?.nip ?? '',
    },
    errors: {},
    saving: false,
  }
}

async function handleEdit() {
  if (editModal.value.saving) return
  editModal.value.saving = true
  editModal.value.errors = {}
  try {
    await updateUser(auth.user.id, { ...editModal.value.form })
    await auth.fetchUser()
    toast.success('Profil diperbarui.')
    editModal.value.open = false
  } catch (error) {
    const apiError = toApiError(error)
    editModal.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    editModal.value.saving = false
  }
}

async function handlePassword() {
  if (passwordModal.value.saving) return
  passwordModal.value.saving = true
  passwordModal.value.errors = {}
  try {
    await updateUser(auth.user.id, { ...passwordModal.value.form })
    toast.success('Kata sandi diubah.')
    passwordModal.value = { open: false, form: { password: '', password_confirmation: '' }, errors: {}, saving: false }
  } catch (error) {
    const apiError = toApiError(error)
    passwordModal.value.errors = apiError.errors || {}
    if (apiError.status !== 422) toast.error(apiError.message)
  } finally {
    passwordModal.value.saving = false
  }
}

function fieldError(errors, key) {
  const messages = errors?.[key]
  return Array.isArray(messages) ? messages[0] : messages ?? ''
}
</script>

<template>
  <div>
    <PageHeader
      title="Profil"
      description="Informasi akun dan pengaturan pribadi Anda."
      :breadcrumb="[{ label: 'SEVARS', to: '/app/dashboard' }, { label: 'Profil' }]"
    />

    <section class="sev-card sev-profile" aria-label="Informasi akun">
      <span class="sev-avatar" aria-hidden="true">{{ initials }}</span>
      <div class="sev-profile__info">
        <h2 class="sev-card-title">{{ auth.user?.name }}</h2>
        <p class="sev-caption">{{ auth.user?.email }}</p>
        <div class="sev-profile__badges">
          <StatusBadge tone="primary">{{ roleLabel }}</StatusBadge>
          <StatusBadge :tone="statusTone">{{ statusLabel }}</StatusBadge>
        </div>
      </div>
      <div class="sev-profile__actions">
        <AppButton variant="secondary" size="sm" @click="openEdit">
          <Pencil aria-hidden="true" /> Ubah profil
        </AppButton>
        <AppButton variant="secondary" size="sm" @click="passwordModal.open = true">
          <KeyRound aria-hidden="true" /> Ubah kata sandi
        </AppButton>
      </div>
    </section>

    <section class="sev-card sev-profile__detail" aria-label="Detail pengguna">
      <dl>
        <div><dt>Nama</dt><dd>{{ auth.user?.name ?? '—' }}</dd></div>
        <div><dt>Email</dt><dd>{{ auth.user?.email ?? '—' }}</dd></div>
        <div><dt>NIP</dt><dd>{{ auth.user?.nip ?? '—' }}</dd></div>
        <div><dt>Jabatan</dt><dd>{{ auth.user?.position ?? '—' }}</dd></div>
        <div><dt>Telepon</dt><dd>{{ auth.user?.phone ?? '—' }}</dd></div>
        <div><dt>Terdaftar</dt><dd>{{ formatDate(auth.user?.created_at) }}</dd></div>
      </dl>
    </section>

    <BaseModal :open="editModal.open" title="Ubah Profil" @close="editModal.open = false">
      <form class="sev-modal-form" @submit.prevent="handleEdit">
        <TextInput v-model="editModal.form.name" label="Nama lengkap" required :error="fieldError(editModal.errors, 'name')" />
        <TextInput v-model="editModal.form.nip" label="NIP" :error="fieldError(editModal.errors, 'nip')" />
        <TextInput v-model="editModal.form.position" label="Jabatan" :error="fieldError(editModal.errors, 'position')" />
        <TextInput v-model="editModal.form.phone" label="Telepon" :error="fieldError(editModal.errors, 'phone')" />
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="editModal.open = false">Batal</AppButton>
        <AppButton variant="primary" :loading="editModal.saving" @click="handleEdit">Simpan</AppButton>
      </template>
    </BaseModal>

    <BaseModal :open="passwordModal.open" title="Ubah Kata Sandi" @close="passwordModal.open = false">
      <form class="sev-modal-form" @submit.prevent="handlePassword">
        <TextInput
          v-model="passwordModal.form.password"
          label="Kata sandi baru"
          type="password"
          placeholder="Minimal 8 karakter"
          autocomplete="new-password"
          required
          :error="fieldError(passwordModal.errors, 'password')"
        />
        <TextInput
          v-model="passwordModal.form.password_confirmation"
          label="Konfirmasi kata sandi baru"
          type="password"
          autocomplete="new-password"
          required
        />
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="passwordModal.open = false">Batal</AppButton>
        <AppButton variant="primary" :loading="passwordModal.saving" @click="handlePassword">Ubah kata sandi</AppButton>
      </template>
    </BaseModal>
  </div>
</template>

<style scoped>
.sev-profile {
  display: flex; gap: var(--space-lg); align-items: center;
  padding: var(--space-xl);
  margin-bottom: var(--space-lg);
  flex-wrap: wrap;
}
.sev-avatar {
  display: inline-flex; align-items: center; justify-content: center;
  width: 4.5rem; height: 4.5rem; flex-shrink: 0;
  border-radius: 50%;
  background: var(--primary);
  color: #fff;
  font-size: var(--text-2xl); font-weight: var(--font-bold);
}
.sev-profile__info { flex: 1 1 14rem; min-width: 0; display: flex; flex-direction: column; gap: 0.25rem; }
.sev-profile__badges { display: flex; gap: var(--space-xs); flex-wrap: wrap; margin-top: 0.25rem; }
.sev-profile__actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; }
.sev-profile__actions svg { width: 1rem; height: 1rem; }
.sev-profile__detail { padding: var(--space-xl); }
.sev-profile__detail dl { margin: 0; display: flex; flex-direction: column; }
.sev-profile__detail dl > div {
  display: grid; grid-template-columns: 10rem 1fr; gap: var(--space-md);
  padding: var(--space-sm) 0; border-bottom: 1px solid var(--divider);
  font-size: var(--text-sm);
}
.sev-profile__detail dl > div:last-child { border-bottom: 0; }
.sev-profile__detail dt { color: var(--text-muted); }
.sev-profile__detail dd { margin: 0; font-weight: var(--font-medium); overflow-wrap: anywhere; }
.sev-modal-form { display: flex; flex-direction: column; gap: var(--space-md); }
@media (max-width: 480px) {
  .sev-profile__detail dl > div { grid-template-columns: 1fr; gap: 0; }
}
</style>
