<script setup>
import { CheckCircle2, UserPlus } from 'lucide-vue-next'
import { ref } from 'vue'
import { register as apiRegister } from '@/api/auth'
import { toApiError } from '@/api/client'
import AppButton from '@/components/AppButton.vue'
import TextInput from '@/components/TextInput.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'

const form = ref({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  nip: '',
  position: '',
  phone: '',
})

const fieldErrors = ref({})
const formError = ref('')
const loading = ref(false)
const registeredEmail = ref('')
const signatureImage = ref(null)

function onSignatureSelected(event) {
  signatureImage.value = event.target.files?.[0] ?? null
}

async function handleRegister() {
  if (loading.value) return
  fieldErrors.value = {}
  formError.value = ''
  loading.value = true

  try {
    const payload = new FormData()
    payload.append('name', form.value.name.trim())
    payload.append('email', form.value.email.trim())
    payload.append('password', form.value.password)
    payload.append('password_confirmation', form.value.password_confirmation)
    if (form.value.nip.trim()) payload.append('nip', form.value.nip.trim())
    if (form.value.position.trim()) payload.append('position', form.value.position.trim())
    if (form.value.phone.trim()) payload.append('phone', form.value.phone.trim())
    if (signatureImage.value) payload.append('signature_image', signatureImage.value)

    const { data } = await apiRegister(payload)
    registeredEmail.value = data?.data?.email ?? form.value.email.trim()
  } catch (error) {
    const apiError = toApiError(error)
    if (apiError.status === 422) {
      fieldErrors.value = Object.fromEntries(
        Object.entries(apiError.errors || {}).map(([key, messages]) => [key, messages?.[0] ?? 'Tidak valid.']),
      )
      formError.value = 'Periksa kembali isian formulir.'
    } else {
      formError.value = apiError.message
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <AuthLayout
    title="Daftar Akun Staf TU"
    subtitle="Khusus Staf TU — memerlukan persetujuan Admin."
  >
    <!-- State Berhasil Terdaftar -->
    <div v-if="registeredEmail" class="sev-success-card" role="status">
      <div class="sev-success__icon-wrap">
        <CheckCircle2 class="sev-success__icon" aria-hidden="true" />
      </div>
      <h2 class="sev-card-title">Pendaftaran Terkirim</h2>
      <p class="sev-body">
        Permohonan akun untuk <strong>{{ registeredEmail }}</strong> berhasil dikirim. Menunggu persetujuan Admin sebelum akun dapat digunakan untuk masuk.
      </p>
      <AppButton variant="primary" block to="/login" class="sev-btn-submit">
        Kembali ke Halaman Masuk
      </AppButton>
    </div>

    <!-- Form Pendaftaran -->
    <form v-else class="sev-form" novalidate @submit.prevent="handleRegister">
      <div v-if="formError" class="sev-alert" role="alert">
        {{ formError }}
      </div>

      <TextInput
        v-model="form.name"
        label="Nama lengkap"
        placeholder="Nama sesuai identitas"
        autocomplete="name"
        required
        :error="fieldErrors.name || ''"
      />

      <TextInput
        v-model="form.email"
        label="Email"
        type="email"
        placeholder="nama@smkn11.sch.id"
        autocomplete="email"
        required
        :error="fieldErrors.email || ''"
      />

      <div class="sev-form__grid">
        <TextInput
          v-model="form.password"
          label="Kata sandi"
          type="password"
          placeholder="Minimal 8 karakter"
          autocomplete="new-password"
          required
          :error="fieldErrors.password || ''"
        />
        <TextInput
          v-model="form.password_confirmation"
          label="Konfirmasi kata sandi"
          type="password"
          placeholder="Ulangi kata sandi"
          autocomplete="new-password"
          required
        />
      </div>

      <div class="sev-form__grid">
        <TextInput
          v-model="form.nip"
          label="NIP (opsional)"
          placeholder="Nomor Induk Pegawai"
          :error="fieldErrors.nip || ''"
        />
        <TextInput
          v-model="form.phone"
          label="Telepon (opsional)"
          type="tel"
          placeholder="08…"
          autocomplete="tel"
          :error="fieldErrors.phone || ''"
        />
      </div>

      <TextInput
        v-model="form.position"
        label="Jabatan (opsional)"
        placeholder="mis. Staf Tata Usaha"
        :error="fieldErrors.position || ''"
      />

      <label class="sev-signature-field">
        <span class="sev-field__label">Tanda tangan (PNG/JPG, maks. 2 MB) <strong aria-hidden="true">*</strong></span>
        <input
          type="file"
          accept="image/png,image/jpeg"
          required
          @change="onSignatureSelected"
        />
        <span v-if="fieldErrors.signature_image" class="sev-field__error" role="alert">{{ fieldErrors.signature_image }}</span>
      </label>

      <AppButton type="submit" variant="primary" block :loading="loading" class="sev-btn-submit">
        <UserPlus aria-hidden="true" /> Daftar Sekarang
      </AppButton>

      <p class="sev-form__foot">
        Sudah memiliki akun?
        <router-link to="/login" class="sev-link">Masuk ke SEVARS</router-link>
      </p>
    </form>
  </AuthLayout>
</template>

<style scoped>
*, *::before, *::after {
  box-sizing: border-box;
}

.sev-form {
  display: flex;
  flex-direction: column;
  gap: 0.7rem;
  width: 100%;
}

.sev-form__grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.7rem;
}
.sev-signature-field { display: flex; flex-direction: column; gap: 0.35rem; font-size: var(--text-sm); }

/* Alert Error */
.sev-alert {
  margin: 0;
  padding: 0.85rem 1rem;
  border-radius: 0.85rem;
  font-size: 0.875rem;
  font-weight: 600;
  border: 1px solid rgba(239, 68, 68, 0.2);
  background: #fef2f2;
  color: #dc2626;
  line-height: 1.4;
}

/* Button & Link Styling */
.sev-btn-submit {
  margin-top: 0.15rem;
  min-height: 42px;
  font-weight: 700;
}

.sev-form__foot {
  margin: 0.2rem 0 0;
  font-size: 0.875rem;
  color: #64748b;
  text-align: center;
}

.sev-link {
  color: #0284c7;
  font-weight: 700;
  text-decoration: none;
  transition: color 0.15s ease;
}

.sev-link:hover {
  color: #0369a1;
  text-decoration: underline;
}

/* Success Card View */
.sev-success-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 1rem;
  padding: 1rem 0;
}

.sev-success__icon-wrap {
  width: 3.75rem;
  height: 3.75rem;
  background: #f0fdf4;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 1px solid rgba(34, 197, 94, 0.25);
}

.sev-success__icon {
  width: 2.25rem;
  height: 2.25rem;
  color: #16a34a;
}

.sev-card-title {
  margin: 0;
  font-size: 1.35rem;
  font-weight: 800;
  color: #0f172a;
}

.sev-body {
  margin: 0 0 0.5rem;
  font-size: 0.925rem;
  color: #475569;
  line-height: 1.5;
}

@media (max-width: 520px) {
  .sev-form__grid {
    grid-template-columns: 1fr;
  }
}
</style>