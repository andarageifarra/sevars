<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { resetPassword } from '@/api/auth'
import { toApiError } from '@/api/client'
import AppButton from '@/components/AppButton.vue'
import TextInput from '@/components/TextInput.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'

const route = useRoute()
const token = computed(() => typeof route.query.token === 'string' ? route.query.token : '')
const email = ref(typeof route.query.email === 'string' ? route.query.email : '')
const password = ref('')
const passwordConfirmation = ref('')
const errors = ref({})
const error = ref('')
const loading = ref(false)
const completed = ref(false)

async function handleSubmit() {
  if (loading.value) return
  errors.value = {}
  error.value = ''
  if (!/^[A-Z0-9._%+-]+@gmail\.com$/i.test(email.value.trim())) {
    errors.value.email = 'Masukkan alamat email Gmail yang valid.'
    return
  }
  if (!token.value) {
    error.value = 'Tautan reset tidak lengkap. Minta tautan reset yang baru.'
    return
  }

  loading.value = true
  try {
    await resetPassword({
      email: email.value.trim(),
      token: token.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    })
    completed.value = true
  } catch (requestError) {
    const apiError = toApiError(requestError)
    if (apiError.status === 422) {
      errors.value = Object.fromEntries(
        Object.entries(apiError.errors || {}).map(([key, messages]) => [key, messages?.[0] ?? 'Tidak valid.']),
      )
      error.value = apiError.message
    } else {
      error.value = apiError.message
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <AuthLayout title="Atur Ulang Password" subtitle="Buat password baru untuk akun SEVARS Anda.">
    <div v-if="completed" class="sev-result" role="status">
      <p>Password berhasil diperbarui. Silakan masuk dengan password baru.</p>
      <AppButton variant="primary" block to="/login">Masuk</AppButton>
    </div>
    <form v-else class="sev-form" novalidate @submit.prevent="handleSubmit">
      <p v-if="error" class="sev-alert" role="alert">{{ error }}</p>
      <TextInput
        v-model="email"
        label="Email Gmail"
        type="email"
        placeholder="nama@gmail.com"
        autocomplete="email"
        pattern="[A-Za-z0-9._%+-]+@[Gg][Mm][Aa][Ii][Ll]\.[Cc][Oo][Mm]"
        title="Gunakan alamat email yang berakhiran @gmail.com."
        required
        :error="errors.email || ''"
      />
      <TextInput
        v-model="password"
        label="Password baru"
        type="password"
        autocomplete="new-password"
        required
        :error="errors.password || ''"
      />
      <TextInput
        v-model="passwordConfirmation"
        label="Konfirmasi password baru"
        type="password"
        autocomplete="new-password"
        required
      />
      <AppButton type="submit" variant="primary" block :loading="loading">Simpan password baru</AppButton>
      <p class="sev-form__foot"><router-link to="/login">Kembali ke halaman masuk</router-link></p>
    </form>
  </AuthLayout>
</template>

<style scoped>
.sev-form { display: flex; flex-direction: column; gap: 0.75rem; }
.sev-alert { margin: 0; padding: var(--space-sm) var(--space-md); border-radius: var(--radius-md); background: var(--danger-soft); color: var(--danger); font-size: var(--text-sm); }
.sev-result { display: flex; flex-direction: column; gap: 1rem; color: var(--text-secondary); font-size: var(--text-sm); line-height: 1.6; }
.sev-result p { margin: 0; }
.sev-form__foot { margin: 0.25rem 0 0; font-size: var(--text-sm); text-align: center; }
.sev-form__foot a { color: var(--primary-active); font-weight: var(--font-semibold); }
</style>
