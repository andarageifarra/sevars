<script setup>
import { CheckCircle2, Info, UserPlus } from 'lucide-vue-next'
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

async function handleRegister() {
  if (loading.value) return
  fieldErrors.value = {}
  formError.value = ''
  loading.value = true

  try {
    const payload = {
      name: form.value.name.trim(),
      email: form.value.email.trim(),
      password: form.value.password,
      password_confirmation: form.value.password_confirmation,
    }
    if (form.value.nip.trim()) payload.nip = form.value.nip.trim()
    if (form.value.position.trim()) payload.position = form.value.position.trim()
    if (form.value.phone.trim()) payload.phone = form.value.phone.trim()

    const { data } = await apiRegister(payload)
    registeredEmail.value = data?.data?.email ?? payload.email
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
    subtitle="Registrasi terbuka untuk Staf Tata Usaha. Akun Kepala Sekolah dan Admin dibuat oleh administrator."
  >
    <div v-if="registeredEmail" class="sev-success" role="status">
      <CheckCircle2 class="sev-success__icon" aria-hidden="true" />
      <h2 class="sev-card-title">Pendaftaran terkirim</h2>
      <p class="sev-body">
        Akun <strong>{{ registeredEmail }}</strong> telah terdaftar sebagai Staf TU.
        Registrasi akan menunggu persetujuan Admin sebelum akun dapat digunakan.
      </p>
      <AppButton variant="primary" block to="/login">Kembali ke halaman masuk</AppButton>
    </div>

    <form v-else class="sev-form" novalidate @submit.prevent="handleRegister">
      <div class="sev-notice" role="note">
        <Info aria-hidden="true" />
        <p>Registrasi akan menunggu persetujuan Admin sebelum akun dapat digunakan.</p>
      </div>

      <div v-if="formError" class="sev-alert" role="alert">{{ formError }}</div>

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

      <AppButton type="submit" variant="primary" block :loading="loading">
        <UserPlus aria-hidden="true" /> Daftar
      </AppButton>

      <p class="sev-form__foot">
        Sudah memiliki akun?
        <router-link to="/login">Masuk ke SEVARS</router-link>
      </p>
    </form>
  </AuthLayout>
</template>

<style scoped>
.sev-form { display: flex; flex-direction: column; gap: var(--space-md); }
.sev-form__grid { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-md); }
.sev-notice {
  display: flex; gap: var(--space-sm); align-items: flex-start;
  margin: 0 0 var(--space-xs);
  padding: var(--space-sm) var(--space-md);
  border-radius: var(--radius-md);
  background: var(--info-soft);
  border: 1px solid var(--info-border);
  font-size: var(--text-sm);
  color: var(--info);
}
.sev-notice svg { width: 1.125rem; height: 1.125rem; flex-shrink: 0; margin-top: 0.125rem; }
.sev-notice p { margin: 0; }
.sev-alert {
  margin: 0 0 var(--space-xs);
  padding: var(--space-sm) var(--space-md);
  border-radius: var(--radius-md);
  font-size: var(--text-sm);
  border: 1px solid var(--danger-border);
  background: var(--danger-soft);
  color: var(--danger);
}
.sev-form__foot { margin: var(--space-sm) 0 0; font-size: var(--text-sm); color: var(--text-muted); text-align: center; }
.sev-success { display: flex; flex-direction: column; align-items: center; text-align: center; gap: var(--space-sm); }
.sev-success__icon { width: 3rem; height: 3rem; color: var(--success); }
.sev-success .sev-body { margin-bottom: var(--space-md); }
@media (max-width: 480px) {
  .sev-form__grid { grid-template-columns: 1fr; }
}
</style>
