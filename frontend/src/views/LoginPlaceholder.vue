<script setup>
</script>

<template>
  <div class="sev-auth-placeholder">
    <div class="sev-auth-card sev-card">
      <span class="sev-brand__mark" aria-hidden="true">
        <svg viewBox="0 0 32 32" width="40" height="40">
          <rect x="3" y="5" width="26" height="22" rx="4" fill="#2563eb" />
          <path d="M10 12h12M10 16h12M10 20h7" stroke="#fff" stroke-width="2" stroke-linecap="round" />
        </svg>
      </span>
      <h1 class="sev-page-title">SEVARS</h1>
      <p class="sev-caption">Sebelas Archive System · SMKN 11 Bandung</p>
      <hr class="sev-divider" />
      <p class="sev-body">
        Halaman masuk akan dibangun pada Fase 3 dengan tampilan dan alur yang final.
        Fondasi autentikasi (API + token) sudah tersedia dari Fase 1.
      </p>
    </div>
  </div>
</template>

<style scoped>
.sev-auth-placeholder {
  min-height: 100svh;
  display: flex; align-items: center; justify-content: center;
  padding: var(--space-lg) var(--space-md);
  background: var(--background);
}
.sev-auth-card {
  width: 100%; max-width: 26rem;
  padding: var(--space-2xl) var(--space-xl);
  display: flex; flex-direction: column; align-items: center;
  text-align: center; gap: var(--space-sm);
}
.sev-auth-card .sev-body { margin-bottom: var(--space-md); }
</style>
