<script setup>
import { ref } from 'vue'
import { requestPasswordReset } from '@/api/auth'
import { toApiError } from '@/api/client'
import AppButton from '@/components/AppButton.vue'
import TextInput from '@/components/TextInput.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'

const email = ref('')
const error = ref('')
const fieldError = ref('')
const loading = ref(false)
const submitted = ref(false)

async function handleSubmit() {
  if (loading.value) return
  fieldError.value = ''
  error.value = ''
  if (!/^[A-Z0-9._%+-]+@gmail\.com$/i.test(email.value.trim())) {
    fieldError.value = 'Masukkan alamat email Gmail yang valid.'
    return
  }

  loading.value = true
  try {
    await requestPasswordReset(email.value.trim())
    submitted.value = true
  } catch (requestError) {
    const apiError = toApiError(requestError)
    if (apiError.status === 422) {
      fieldError.value = apiError.errors?.email?.[0] ?? 'Email tidak valid.'
    } else {
      error.value = apiError.message
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <AuthLayout title="Lupa Password" subtitle="Masukkan email Gmail yang terdaftar untuk menerima tautan reset.">
    <div v-if="submitted" class="sev-result" role="status">
      <p class="sev-result__message">
        Jika alamat tersebut terdaftar, email berisi tautan reset password akan segera dikirim. Periksa juga folder spam.
      </p>
      <AppButton variant="primary" block to="/login">Kembali ke halaman masuk</AppButton>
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
        :error="fieldError"
      />
      <AppButton type="submit" variant="primary" block :loading="loading">Kirim tautan reset</AppButton>
      <p class="sev-form__foot"><router-link to="/login">Kembali ke halaman masuk</router-link></p>
    </form>
  </AuthLayout>
</template>

<style scoped>
.sev-form { display: flex; flex-direction: column; gap: 0.75rem; }
.sev-alert { margin: 0; padding: var(--space-sm) var(--space-md); border-radius: var(--radius-md); background: var(--danger-soft); color: var(--danger); font-size: var(--text-sm); }
.sev-result { display: flex; flex-direction: column; gap: 1rem; }
.sev-result__message { margin: 0; color: var(--text-secondary); font-size: var(--text-sm); line-height: 1.6; }
.sev-form__foot { margin: 0.25rem 0 0; font-size: var(--text-sm); text-align: center; }
.sev-form__foot a { color: var(--primary-active); font-weight: var(--font-semibold); }
</style>
