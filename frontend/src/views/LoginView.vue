<script setup>
import { Eye, EyeOff, LogIn } from 'lucide-vue-next'
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/AppButton.vue'
import TextInput from '@/components/TextInput.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const email = ref('')
const password = ref('')
const showPassword = ref(false)
const fieldErrors = ref({})
const formError = ref('')
const accountStatus = ref('')

const safeNext = computed(() => {
  const next = route.query.next
  return typeof next === 'string' && next.startsWith('/') && !next.startsWith('//')
    ? next
    : '/app/dashboard'
})

const statusTone = computed(() => {
  if (accountStatus.value === 'pending') return 'sev-alert--warning'
  return 'sev-alert--danger'
})

async function handleLogin() {
  fieldErrors.value = {}
  formError.value = ''
  accountStatus.value = ''

  if (!email.value.trim() || !password.value) {
    if (!email.value.trim()) fieldErrors.value.email = 'Email wajib diisi.'
    if (!password.value) fieldErrors.value.password = 'Kata sandi wajib diisi.'
    return
  }

  const result = await auth.login(email.value.trim(), password.value)

  if (result.ok) {
    router.push(safeNext.value)
    return
  }

  if (result.status === 422) {
    fieldErrors.value = Object.fromEntries(
      Object.entries(result.errors || {}).map(([key, messages]) => [key, messages?.[0] ?? 'Tidak valid.']),
    )
    formError.value = 'Periksa kembali isian formulir.'
    return
  }

  if (result.status === 403 && result.message) {
    accountStatus.value = result.data?.status ?? result.status
    formError.value = result.message
    return
  }

  formError.value = result.message || 'Email atau kata sandi salah.'
}
</script>

<template>
  <AuthLayout
    title="Masuk"
    subtitle="Masuk dengan akun instansi Anda."
  >
    <form class="sev-form" novalidate @submit.prevent="handleLogin">
      <div
        v-if="formError"
        class="sev-alert"
        :class="statusTone"
        role="alert"
      >
        {{ formError }}
      </div>

      <TextInput
        v-model="email"
        label="Email"
        type="email"
        placeholder="nama@gmail.com"
        autocomplete="username"
        required
        :error="fieldErrors.email || ''"
      />

      <div class="sev-password">
        <TextInput
          v-model="password"
          label="Kata sandi"
          :type="showPassword ? 'text' : 'password'"
          placeholder="Masukkan kata sandi"
          autocomplete="current-password"
          required
          :error="fieldErrors.password || ''"
        />
        <button
          type="button"
          class="sev-password__toggle"
          :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
          :aria-pressed="showPassword.toString()"
          @click="showPassword = !showPassword"
        >
          <Eye v-if="!showPassword" aria-hidden="true" />
          <EyeOff v-else aria-hidden="true" />
        </button>
      </div>

      <AppButton type="submit" variant="primary" block :loading="auth.loading">
        <LogIn aria-hidden="true" /> Masuk
      </AppButton>

      <p class="sev-form__foot">
        <router-link to="/forgot-password">Lupa password?</router-link>
      </p>
      <p class="sev-form__foot">
        Belum memiliki akun?
        <router-link to="/register">Daftar sebagai Staf TU</router-link>
      </p>
    </form>
  </AuthLayout>
</template>

<style scoped>
.sev-form { display: flex; flex-direction: column; gap: 0.75rem; }
.sev-alert {
  margin: 0 0 var(--space-xs);
  padding: var(--space-sm) var(--space-md);
  border-radius: var(--radius-md);
  font-size: var(--text-sm);
  border: 1px solid var(--danger-border);
  background: var(--danger-soft);
  color: var(--danger);
}
.sev-alert--warning {
  border-color: var(--warning-border);
  background: var(--warning-soft);
  color: var(--warning);
}
.sev-password { position: relative; }
.sev-password :deep(.sev-field__control) { padding-right: 2.75rem; }
.sev-password__toggle {
  position: absolute;
  right: 0.375rem;
  top: 1.9rem;
  display: inline-flex; align-items: center; justify-content: center;
  width: 2rem; height: 2rem;
  border: 0; border-radius: var(--radius-sm);
  background: transparent; color: var(--text-muted); cursor: pointer;
}
.sev-password__toggle:hover { color: var(--text-primary); background: var(--surface-muted); }
.sev-password__toggle svg { width: 1.125rem; height: 1.125rem; }
@media (max-width: 480px) {
  .sev-password__toggle { top: 2.05rem; }
}
.sev-form__foot { margin: 0.25rem 0 0; font-size: var(--text-sm); color: var(--text-muted); text-align: center; }
</style>
