<script setup>
import { AlertTriangle, BadgeCheck, QrCode, ShieldCheck, XCircle } from 'lucide-vue-next'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { toApiError } from '@/api/client'
import { verifyCode } from '@/api/verify'
import AppButton from '@/components/AppButton.vue'
import AppSkeleton from '@/components/AppSkeleton.vue'
import StatusBadge from '@/components/StatusBadge.vue'

const route = useRoute()

const state = ref('loading')
const payload = ref(null)
const message = ref('')

function formatDateTime(iso) {
  if (!iso) return '—'
  try {
    return new Date(iso).toLocaleString('id-ID', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })
  } catch {
    return '—'
  }
}

onMounted(async () => {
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
})
</script>

<template>
  <div class="sev-verify">
    <main class="sev-verify__card sev-card" aria-label="Verifikasi dokumen">
      <div class="sev-verify__brand">
        <QrCode aria-hidden="true" />
        <div>
          <strong>SEVARS</strong>
          <small>Verifikasi Dokumen · SMKN 11 Bandung</small>
        </div>
      </div>

      <hr class="sev-divider" />

      <div v-if="state === 'loading'" aria-label="Memverifikasi">
        <AppSkeleton height="1.5rem" width="60%" />
        <AppSkeleton height="1rem" />
        <AppSkeleton height="6rem" />
      </div>

      <div v-else-if="state === 'valid'" class="sev-result" role="status">
        <BadgeCheck class="sev-result__icon sev-result__icon--success" aria-hidden="true" />
        <h1 class="sev-page-title">Dokumen terverifikasi</h1>
        <p class="sev-body">{{ message }}</p>
        <dl class="sev-verify__meta">
          <div><dt>Perihal</dt><dd>{{ payload.letter.subject }}</dd></div>
          <div><dt>Nomor Surat</dt><dd>{{ payload.letter.letter_number }}</dd></div>
          <div><dt>No. Registrasi</dt><dd>{{ payload.letter.registration_number }}</dd></div>
          <div><dt>Ditandatangani</dt><dd>{{ formatDateTime(payload.letter.signed_at) }}</dd></div>
        </dl>
        <h2 class="sev-card-title">Internal Signature (Demo)</h2>
        <ol class="sev-verify__signers">
          <li v-for="(sig, i) in payload.signatures" :key="i">
            <ShieldCheck aria-hidden="true" />
            <span>
              <strong>{{ sig.signer }}</strong>
              <small>Urutan {{ sig.order }} · {{ sig.mode === 'sequential' ? 'Berurutan' : 'Paralel' }} · {{ formatDateTime(sig.signed_at) }}</small>
              <code>{{ sig.payload_hash }}</code>
            </span>
          </li>
        </ol>
        <p class="sev-caption">Dokumen ini ditandatangani secara internal dalam lingkup demo SEVARS.</p>
      </div>

      <div v-else-if="state === 'inactive'" class="sev-result" role="status">
        <AlertTriangle class="sev-result__icon sev-result__icon--warning" aria-hidden="true" />
        <h1 class="sev-page-title">Belum dapat diverifikasi</h1>
        <p class="sev-body">{{ message }}</p>
        <StatusBadge tone="warning">Menunggu penyelesaian tanda tangan</StatusBadge>
      </div>

      <div v-else class="sev-result" role="alert">
        <XCircle class="sev-result__icon sev-result__icon--danger" aria-hidden="true" />
        <h1 class="sev-page-title">Kode tidak ditemukan</h1>
        <p class="sev-body">{{ message }}</p>
        <StatusBadge tone="danger">Tidak valid</StatusBadge>
      </div>

      <hr class="sev-divider" />
      <AppButton variant="secondary" to="/" block>Kembali ke beranda SEVARS</AppButton>
    </main>
  </div>
</template>

<style scoped>
.sev-verify {
  min-height: 100svh;
  display: flex; align-items: center; justify-content: center;
  padding: var(--space-xl) var(--space-md);
  background: var(--background);
}
.sev-verify__card { width: 100%; max-width: 36rem; padding: var(--space-2xl) var(--space-xl); }
.sev-verify__brand { display: flex; align-items: center; gap: var(--space-sm); }
.sev-verify__brand svg { width: 2rem; height: 2rem; color: var(--primary); }
.sev-verify__brand div { display: flex; flex-direction: column; }
.sev-verify__brand strong { letter-spacing: 0.06em; }
.sev-verify__brand small { font-size: var(--text-xs); color: var(--text-muted); }
.sev-result { display: flex; flex-direction: column; align-items: center; text-align: center; gap: var(--space-sm); }
.sev-result__icon { width: 3rem; height: 3rem; }
.sev-result__icon--success { color: var(--success); }
.sev-result__icon--warning { color: var(--warning); }
.sev-result__icon--danger { color: var(--danger); }
.sev-verify__meta { margin: var(--space-md) 0 0; width: 100%; display: flex; flex-direction: column; text-align: left; }
.sev-verify__meta > div {
  display: grid; grid-template-columns: 9rem 1fr; gap: var(--space-md);
  padding: var(--space-sm) 0; border-bottom: 1px solid var(--divider);
  font-size: var(--text-sm);
}
.sev-verify__meta dt { color: var(--text-muted); }
.sev-verify__meta dd { margin: 0; font-weight: var(--font-medium); overflow-wrap: anywhere; }
.sev-verify__signers { list-style: none; margin: var(--space-sm) 0 0; padding: 0; width: 100%; display: flex; flex-direction: column; gap: var(--space-sm); text-align: left; }
.sev-verify__signers li {
  display: flex; gap: var(--space-sm); align-items: flex-start;
  border: 1px solid var(--border); border-radius: var(--radius-md);
  padding: var(--space-sm) var(--space-md);
}
.sev-verify__signers svg { width: 1.25rem; height: 1.25rem; color: var(--success); flex-shrink: 0; margin-top: 0.125rem; }
.sev-verify__signers span { display: flex; flex-direction: column; min-width: 0; }
.sev-verify__signers small { color: var(--text-muted); font-size: var(--text-xs); }
.sev-verify__signers code {
  font-family: var(--font-mono); font-size: 0.6875rem; color: var(--text-secondary);
  overflow-wrap: anywhere; margin-top: 0.25rem;
}
@media (max-width: 480px) {
  .sev-verify__meta > div { grid-template-columns: 1fr; gap: 0; }
}
</style>
