<script setup>
import { AlertTriangle, BadgeCheck, XCircle } from 'lucide-vue-next'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { toApiError } from '@/api/client'
import { verifyCode } from '@/api/verify'
import AppButton from '@/components/AppButton.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import BrandMark from '@/components/BrandMark.vue'
import StatusBadge from '@/components/StatusBadge.vue'

const route = useRoute()

const state = ref('loading')
const payload = ref(null)
const message = ref('')

async function verify() {
  state.value = 'loading'
  payload.value = null
  message.value = ''
  try {
    const { data } = await verifyCode(route.params.code)
    payload.value = data.data
    state.value = data.data?.active ? 'valid' : 'inactive'
    message.value = data.message ?? ''
  } catch (error) {
    const apiError = toApiError(error)
    state.value = 'unknown'
    message.value = apiError.message
  }
}

onMounted(verify)

function formatDateTime(iso) {
  if (!iso) return '—'
  try {
    return new Date(iso).toLocaleString('id-ID', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })
  } catch {
    return '—'
  }
}
</script>

<template>
  <div class="sev-verify">
    <main class="sev-verify__card sev-card" aria-label="Verifikasi dokumen">
      <BrandMark variant="lockup" size="sm" to="/" />

      <hr class="sev-divider" />

      <div v-if="state === 'loading'" aria-label="Memverifikasi">
        <AppSkeleton height="1.5rem" width="60%" />
        <AppSkeleton height="1rem" />
        <AppSkeleton height="6rem" />
      </div>

      <div v-else-if="state === 'valid'" class="sev-result" role="status">
        <BadgeCheck class="sev-result__icon sev-result__icon--success" aria-hidden="true" />
        <h1 class="sev-page-title">{{ payload.letter.status === 'signed' ? 'TTE surat tercatat' : 'Surat resmi terverifikasi' }}</h1>
        <p class="sev-body">
          {{ payload.letter.status === 'signed' ? 'TTE Kepala Sekolah tercatat. Nomor surat resmi menunggu penerbitan.' : message }}
        </p>
        <dl class="sev-verify__meta">
          <div>
            <dt class="sev-meta-label">Perihal</dt>
            <dd class="sev-meta-value">{{ payload.letter.subject }}</dd>
          </div>
          <div class="sev-verify__meta-pair">
            <div>
              <dt class="sev-meta-label">Nomor Surat</dt>
              <dd class="sev-doc-number">{{ payload.letter.letter_number || 'Belum diterbitkan' }}</dd>
            </div>
            <div>
              <dt class="sev-meta-label">No. Registrasi</dt>
              <dd class="sev-doc-number">{{ payload.letter.registration_number }}</dd>
            </div>
          </div>
          <div>
            <dt class="sev-meta-label">Ditandatangani</dt>
            <dd class="sev-meta-value">
              {{ payload.letter.signer ? `${payload.letter.signer} · ` : '' }}{{ formatDateTime(payload.letter.signed_at) }}
            </dd>
          </div>
        </dl>
      </div>

      <div v-else-if="state === 'inactive'" class="sev-result" role="status">
        <AlertTriangle class="sev-result__icon sev-result__icon--warning" aria-hidden="true" />
        <h1 class="sev-page-title">Belum dapat diverifikasi</h1>
        <p class="sev-body">{{ message }}</p>
        <StatusBadge tone="warning">Menunggu surat diterbitkan</StatusBadge>
      </div>

      <div v-else class="sev-result" role="alert">
        <XCircle class="sev-result__icon sev-result__icon--danger" aria-hidden="true" />
        <h1 class="sev-page-title">Kode tidak ditemukan</h1>
        <p class="sev-body">{{ message }}</p>
        <AppButton variant="secondary" @click="verify">Coba lagi</AppButton>
      </div>

      <hr class="sev-divider" />
      <AppButton variant="secondary" to="/" block>Kembali ke beranda</AppButton>
    </main>
  </div>
</template>

<style scoped>
.sev-verify {
  min-height: 100svh;
  display: flex; align-items: center; justify-content: center;
  padding: var(--space-xl) var(--space-md);
  background:
    url('/blue-cat-pattern.png') 0 0 / 1100px 900px repeat,
    linear-gradient(var(--ledger-line) 1px, transparent 1px) 0 0 / 100% 2.25rem,
    var(--background);
  border-top: 4px solid var(--ink);
}
.sev-verify__card {
  width: 100%; max-width: 38rem;
  padding: var(--space-2xl) var(--space-xl);
  background: var(--surface);
  border: 1px solid var(--border);
  border-top: 3px solid var(--ink);
  border-radius: var(--radius-doc);
  box-shadow: var(--shadow-doc);
}
.sev-verify__card > .sev-brandmark { margin-bottom: var(--space-md); }
.sev-result { display: flex; flex-direction: column; align-items: center; text-align: center; gap: var(--space-xs); }
.sev-result__icon { width: 2.5rem; height: 2.5rem; }
.sev-result__icon--success { color: var(--success); }
.sev-result__icon--warning { color: var(--warning); }
.sev-result__icon--danger { color: var(--danger); }
.sev-verify__meta { margin: var(--space-sm) 0 0; width: 100%; display: flex; flex-direction: column; text-align: left; }
.sev-verify__meta > div {
  padding: 0.375rem 0; border-bottom: 1px solid var(--divider);
}
.sev-verify__meta-pair {
  display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-md);
}
.sev-verify__meta-pair > div { border-bottom: 0; }
.sev-verify__meta > div:last-child { border-bottom: 0; }
.sev-verify__meta .sev-meta-label { margin-bottom: 0.125rem; }
.sev-verify__signers-title { margin-top: var(--space-sm); }
.sev-verify__internal { width: 100%; }
.sev-verify__signers { list-style: none; margin: var(--space-xs) 0 0; padding: 0; width: 100%; display: flex; flex-direction: column; gap: var(--space-xs); text-align: left; }
.sev-verify__signers li {
  display: flex; gap: var(--space-sm); align-items: flex-start;
  border: 1px solid var(--border); border-radius: var(--radius-md);
  padding: var(--space-xs) var(--space-sm);
}
.sev-verify__order {
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.375rem; height: 1.375rem; flex-shrink: 0;
  border-radius: 50%; background: var(--success-soft);
  border: 1px solid var(--success-border); color: var(--success);
  font-size: var(--text-xs); font-weight: var(--font-bold);
}
.sev-verify__signer { display: flex; flex-direction: column; min-width: 0; }
.sev-verify__signer strong { font-size: var(--text-sm); overflow-wrap: anywhere; }
.sev-verify__signer small { color: var(--text-muted); font-size: var(--text-xs); }
@media (max-width: 480px) {
  .sev-verify__card { padding: var(--space-xl) var(--space-md); }
  .sev-verify { padding: var(--space-md) var(--space-sm); }
}
</style>
