<script setup>
import { BriefcaseBusiness, CalendarDays, IdCard, KeyRound, Mail, Pencil, Phone, ShieldCheck } from 'lucide-vue-next'
import { computed, ref } from 'vue'
import { toApiError } from '@/api/client'
import { updateUser, uploadProfilePhoto, uploadSignatureImage } from '@/api/users'
import AppButton from '@/components/AppButton.vue'
import BaseModal from '@/components/BaseModal.vue'
import PageHeader from '@/components/PageHeader.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import TextInput from '@/components/TextInput.vue'
import { roleLabel as canonicalRoleLabel } from '@/layouts/nav'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const auth = useAuthStore()
const toast = useToastStore()

const editModal = ref({ open: false, form: { name: '', phone: '', position: '', nip: '' }, errors: {}, saving: false })
const passwordModal = ref({ open: false, form: { password: '', password_confirmation: '' }, errors: {}, saving: false })
const photoInput = ref(null)
const photoSaving = ref(false)
const signatureInput = ref(null)
const signatureSaving = ref(false)

const ROLE_LABEL = { admin: 'Admin', staf_tu: 'Staf TU', kepala_sekolah: 'Kepala Sekolah' }
const roleLabel = computed(() => ROLE_LABEL[auth.roleSlug] ?? canonicalRoleLabel(auth.roleSlug))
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

async function onPhotoSelected(event) {
  const photo = event.target.files?.[0]
  event.target.value = ''
  if (!photo) return
  photoSaving.value = true
  try {
    await uploadProfilePhoto(auth.user.id, photo)
    await auth.fetchUser()
    toast.success('Foto profil diperbarui.')
  } catch (error) {
    toast.error(toApiError(error).message)
  } finally {
    photoSaving.value = false
  }
}

async function onSignatureSelected(event) {
  const image = event.target.files?.[0]
  event.target.value = ''
  if (!image) return
  signatureSaving.value = true
  try {
    await uploadSignatureImage(auth.user.id, image)
    await auth.fetchUser()
    toast.success('Tanda tangan akun diperbarui.')
  } catch (error) {
    toast.error(toApiError(error).message)
  } finally {
    signatureSaving.value = false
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
  <div class="sev-page">
    <PageHeader
      title="Profil"
      description="Kelola informasi pribadi dan keamanan akun Anda."
    />

    <div class="sev-profile-grid">
      <section class="sev-group sev-profile-card" aria-label="Identitas akun">
        <input ref="photoInput" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" aria-label="Pilih foto profil" @change="onPhotoSelected" />
        <div class="sev-profile-card__identity">
          <button
            type="button"
            class="sev-photo-picker"
            :disabled="photoSaving"
            :aria-label="photoSaving ? 'Foto sedang diunggah' : 'Pilih atau ubah foto profil'"
            @click="photoInput?.click()"
          >
            <img v-if="auth.user?.profile_photo_url" :src="auth.user.profile_photo_url" alt="" class="sev-identity__photo" @error="$event.currentTarget.remove()" />
            <span v-else class="sev-avatar" aria-hidden="true">{{ initials }}</span>
            <span class="sev-photo-picker__edit" aria-hidden="true"><Pencil /></span>
          </button>
          <div class="sev-identity__info">
            <span class="sev-profile-card__eyebrow">PROFIL AKUN</span>
            <h2 class="sev-identity__name">{{ auth.user?.name }}</h2>
            <p class="sev-caption">{{ auth.user?.email }}</p>
            <div class="sev-identity__badges">
              <StatusBadge tone="primary">{{ roleLabel }}</StatusBadge>
              <StatusBadge :tone="statusTone">{{ statusLabel }}</StatusBadge>
            </div>
          </div>
        </div>

        <div class="sev-profile-card__section-head">
          <div><span class="sev-profile-card__eyebrow">DATA TERSIMPAN</span><h3>Informasi akun</h3></div>
          <AppButton variant="secondary" size="sm" @click="openEdit"><Pencil aria-hidden="true" /> Ubah profil</AppButton>
        </div>
        <div class="sev-profile-info-grid">
          <div v-if="auth.user?.nip" class="sev-profile-info">
            <span class="sev-profile-info__icon"><IdCard aria-hidden="true" /></span>
            <span><small>NIP</small><strong>{{ auth.user.nip }}</strong></span>
          </div>
          <div v-if="auth.user?.position" class="sev-profile-info">
            <span class="sev-profile-info__icon"><BriefcaseBusiness aria-hidden="true" /></span>
            <span><small>Jabatan</small><strong>{{ auth.user.position }}</strong></span>
          </div>
          <div v-if="auth.user?.phone" class="sev-profile-info">
            <span class="sev-profile-info__icon"><Phone aria-hidden="true" /></span>
            <span><small>Nomor telepon</small><strong>{{ auth.user.phone }}</strong></span>
          </div>
          <div class="sev-profile-info">
            <span class="sev-profile-info__icon"><CalendarDays aria-hidden="true" /></span>
            <span><small>Terdaftar sejak</small><strong>{{ formatDate(auth.user?.created_at) }}</strong></span>
          </div>
        </div>
        <div class="sev-profile-signature">
          <div>
            <span class="sev-profile-card__eyebrow">TANDA TANGAN AKUN</span>
            <img v-if="auth.user?.signature_image_url" :src="auth.user.signature_image_url" alt="Tanda tangan akun" />
            <p v-else class="sev-caption">Belum ada tanda tangan. Unggah sebelum menyetujui surat keluar.</p>
          </div>
          <input
            ref="signatureInput"
            type="file"
            accept="image/png,image/jpeg"
            class="sr-only"
            aria-label="Pilih gambar tanda tangan"
            @change="onSignatureSelected"
          />
          <AppButton
            variant="secondary"
            size="sm"
            :loading="signatureSaving"
            @click="signatureInput?.click()"
          >
            {{ auth.user?.signature_image_url ? 'Ganti' : 'Unggah' }} tanda tangan
          </AppButton>
        </div>
      </section>

      <aside class="sev-profile-side">
        <section class="sev-group sev-profile-access" aria-label="Akses akun">
          <div class="sev-profile-side__head">
            <span class="sev-profile-side__icon"><ShieldCheck aria-hidden="true" /></span>
            <div><span class="sev-profile-card__eyebrow">AKSES SISTEM</span><h3>Akun SEVARS</h3></div>
          </div>
          <div class="sev-profile-access__row"><span>Peran</span><strong>{{ roleLabel }}</strong></div>
          <div class="sev-profile-access__row"><span>Status akun</span><StatusBadge :tone="statusTone">{{ statusLabel }}</StatusBadge></div>
          <div class="sev-profile-access__row"><span>Email</span><strong class="sev-profile-access__email"><Mail aria-hidden="true" />{{ auth.user?.email }}</strong></div>
        </section>

        <section class="sev-group sev-profile-security" aria-label="Keamanan akun">
          <div class="sev-profile-side__head">
            <span class="sev-profile-side__icon"><KeyRound aria-hidden="true" /></span>
            <div><span class="sev-profile-card__eyebrow">KEAMANAN</span><h3>Kata sandi</h3></div>
          </div>
          <p>Perbarui kata sandi secara berkala untuk menjaga keamanan akun Anda.</p>
          <AppButton variant="secondary" block @click="passwordModal.open = true"><KeyRound aria-hidden="true" /> Ubah kata sandi</AppButton>
        </section>
      </aside>
    </div>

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
.sev-profile-grid { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(18rem, 0.8fr); align-items: start; gap: 1rem; }
.sev-profile-card, .sev-profile-side .sev-group { min-width: 0; padding: 1.25rem; border: 1px solid var(--border); border-radius: var(--radius-xl); background: var(--surface); box-shadow: var(--shadow-sm); }
.sev-profile-card { border-left: 1px solid var(--border); }
.sev-profile-card__identity { display: flex; align-items: center; gap: 1rem; padding-bottom: 1.25rem; border-bottom: 1px solid var(--divider); }
.sev-photo-picker { position: relative; display: inline-flex; flex: 0 0 5rem; width: 5rem; height: 5rem; padding: 0; border: 0; border-radius: 50%; background: transparent; cursor: pointer; }
.sev-photo-picker:disabled { cursor: wait; opacity: 0.72; }
.sev-identity__photo { display: block; width: 5rem; height: 5rem; object-fit: cover; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px var(--border); }
.sev-photo-picker__edit { position: absolute; right: 0; bottom: 0; display: grid; place-items: center; width: 1.6rem; height: 1.6rem; border: 2px solid var(--surface); border-radius: 50%; background: var(--primary); color: #fff; box-shadow: var(--shadow-sm); }
.sev-photo-picker__edit svg { width: 0.75rem; height: 0.75rem; }
.sev-photo-picker:hover .sev-photo-picker__edit { background: var(--primary-hover); }
.sr-only { position: absolute; width: 1px; height: 1px; clip: rect(0, 0, 0, 0); overflow: hidden; white-space: nowrap; }
.sev-avatar {
  display: inline-flex; align-items: center; justify-content: center;
  width: 5rem; height: 5rem; flex-shrink: 0;
  border-radius: 50%; border: 3px solid #e5edfc;
  background: linear-gradient(145deg, #4b8af0, #2359bb);
  color: #fff; font-size: var(--text-2xl); font-weight: var(--font-extrabold);
}
.sev-identity__info { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; gap: 0.25rem; }
.sev-profile-card__eyebrow { color: var(--text-muted); font-size: 0.625rem; font-weight: var(--font-bold); letter-spacing: 0.09em; }
.sev-identity__name { margin: 0; font-size: clamp(1.2rem, 2vw, 1.55rem); font-weight: var(--font-bold); letter-spacing: var(--tracking-tight); overflow-wrap: anywhere; }
.sev-profile-card .sev-caption { margin: 0; color: var(--text-secondary); font-size: var(--text-sm); overflow-wrap: anywhere; }
.sev-identity__badges { display: flex; gap: var(--space-xs); flex-wrap: wrap; margin-top: 0.25rem; }
.sev-profile-card__section-head { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin: 1.1rem 0 0.75rem; }
.sev-profile-card__section-head h3, .sev-profile-side__head h3 { margin: 0.15rem 0 0; color: var(--text-primary); font-size: 1rem; font-weight: var(--font-bold); }
.sev-profile-info-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.65rem; }
.sev-profile-signature { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--divider); }
.sev-profile-signature > div { display: flex; flex-direction: column; gap: 0.35rem; }
.sev-profile-signature img { width: 9rem; height: 4rem; object-fit: contain; border: 1px solid var(--border); border-radius: var(--radius-sm); background: #fff; }
.sev-profile-info { display: flex; align-items: center; gap: 0.625rem; min-width: 0; min-height: 4.25rem; padding: 0.65rem; border: 1px solid #edf0f4; border-radius: var(--radius-lg); background: #fcfcfd; }
.sev-profile-info__icon { display: grid; width: 2rem; height: 2rem; flex: 0 0 2rem; place-items: center; border-radius: 0.65rem; background: var(--primary-soft); color: var(--primary); }
.sev-profile-info__icon svg { width: 1rem; height: 1rem; }
.sev-profile-info > span:last-child { display: flex; min-width: 0; flex-direction: column; gap: 0.2rem; }
.sev-profile-info small { color: var(--text-muted); font-size: 0.68rem; }
.sev-profile-info strong { color: var(--text-primary); font-size: var(--text-sm); font-weight: var(--font-semibold); overflow-wrap: anywhere; }
.sev-profile-side { display: flex; flex-direction: column; gap: 1rem; min-width: 0; }
.sev-profile-side .sev-group { border-left: 1px solid var(--border); }
.sev-profile-side__head { display: flex; align-items: center; gap: 0.7rem; margin-bottom: 0.85rem; }
.sev-profile-side__icon { display: grid; width: 2.5rem; height: 2.5rem; flex: 0 0 2.5rem; place-items: center; border-radius: 0.75rem; background: var(--primary-soft); color: var(--primary); }
.sev-profile-side__icon svg { width: 1.2rem; height: 1.2rem; }
.sev-profile-access__row { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.7rem 0; border-top: 1px solid var(--divider); color: var(--text-muted); font-size: var(--text-xs); }
.sev-profile-access__row > strong { color: var(--text-primary); font-size: var(--text-sm); font-weight: var(--font-semibold); text-align: right; }
.sev-profile-access__email { display: inline-flex; align-items: center; gap: 0.35rem; max-width: 65%; overflow-wrap: anywhere; }
.sev-profile-access__email svg { width: 0.875rem; height: 0.875rem; flex: 0 0 auto; color: var(--primary); }
.sev-profile-security p { margin: 0 0 0.9rem; color: var(--text-secondary); font-size: var(--text-sm); line-height: 1.5; }
.sev-profile-security :deep(.sev-btn) { min-height: 2.75rem; }
.sev-modal-form { display: flex; flex-direction: column; gap: var(--space-md); }

@media (max-width: 900px) {
  .sev-profile-grid { grid-template-columns: minmax(0, 1fr); }
  .sev-profile-side { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 560px) {
  .sev-profile-card, .sev-profile-side .sev-group { padding: 1rem; }
  .sev-profile-card__identity { align-items: flex-start; gap: 0.75rem; }
  .sev-photo-picker, .sev-identity__photo, .sev-avatar { width: 4rem; height: 4rem; flex-basis: 4rem; }
  .sev-profile-card__section-head { align-items: flex-start; flex-direction: column; }
  .sev-profile-info-grid { grid-template-columns: minmax(0, 1fr); }
  .sev-profile-side { grid-template-columns: minmax(0, 1fr); }
}
</style>
