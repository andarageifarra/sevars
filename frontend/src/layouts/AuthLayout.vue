<script setup>
defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
})
</script>

<template>
  <div class="sev-auth">
    <div class="sev-auth__brand-panel" aria-hidden="false">
      <router-link to="/" class="sev-auth__brand" aria-label="SEVARS — kembali ke beranda">
        <svg viewBox="0 0 32 32" width="32" height="32" aria-hidden="true">
          <rect x="3" y="5" width="26" height="22" rx="4" fill="#fff" opacity="0.16" />
          <rect x="3" y="5" width="26" height="22" rx="4" fill="none" stroke="#fff" stroke-width="1.5" opacity="0.4" />
          <path d="M10 12h12M10 16h12M10 20h7" stroke="#fff" stroke-width="2" stroke-linecap="round" />
        </svg>
        <span class="sev-auth__brand-text">
          <strong>SEVARS</strong>
          <small>Sebelas Archive System</small>
        </span>
      </router-link>
      <div class="sev-auth__brand-body">
        <h2 class="sev-auth__tagline">Arsip surat sekolah yang tertib dan mudah ditelusuri.</h2>
        <p class="sev-auth__desc">
          SEVARS membantu SMKN 11 Bandung mengelola surat masuk, surat keluar,
          persetujuan, dan arsip dalam satu alur digital.
        </p>
        <ol class="sev-auth__steps">
          <li>Draf & template</li>
          <li>Review & persetujuan</li>
          <li>Internal Signature (Demo)</li>
          <li>Arsip terdokumentasi</li>
        </ol>
      </div>
      <p class="sev-auth__school">SMKN 11 Bandung</p>
    </div>

    <main class="sev-auth__main" id="main-content">
      <div class="sev-auth__mobile-brand">
        <router-link to="/" class="sev-auth__brand sev-auth__brand--light" aria-label="SEVARS — kembali ke beranda">
          <svg viewBox="0 0 32 32" width="28" height="28" aria-hidden="true">
            <rect x="3" y="5" width="26" height="22" rx="4" fill="#2563eb" />
            <path d="M10 12h12M10 16h12M10 20h7" stroke="#fff" stroke-width="2" stroke-linecap="round" />
          </svg>
          <span class="sev-auth__brand-text">
            <strong>SEVARS</strong>
            <small>SMKN 11 Bandung</small>
          </span>
        </router-link>
      </div>
      <div class="sev-auth__card sev-card">
        <h1 class="sev-page-title">{{ title }}</h1>
        <p v-if="subtitle" class="sev-body sev-auth__subtitle">{{ subtitle }}</p>
        <slot />
      </div>
    </main>
  </div>
</template>

<style scoped>
.sev-auth { display: flex; min-height: 100svh; background: var(--background); }
.sev-auth__brand-panel {
  display: none;
}
.sev-auth__main {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: var(--space-lg);
  padding: var(--space-xl) var(--space-md);
  min-width: 0;
}
.sev-auth__mobile-brand { display: flex; }
.sev-auth__brand { display: inline-flex; align-items: center; gap: var(--space-sm); text-decoration: none; }
.sev-auth__brand-text { display: flex; flex-direction: column; line-height: var(--leading-tight); }
.sev-auth__brand-text strong { font-size: var(--text-lg); letter-spacing: 0.06em; }
.sev-auth__brand--light .sev-auth__brand-text strong { color: var(--text-primary); }
.sev-auth__brand--light .sev-auth__brand-text small { color: var(--text-muted); font-size: var(--text-xs); }
.sev-auth__card { width: 100%; max-width: 27rem; padding: var(--space-xl); }
.sev-auth__subtitle { margin-top: var(--space-xs); margin-bottom: var(--space-lg); }

@media (min-width: 1024px) {
  .sev-auth__mobile-brand { display: none; }
  .sev-auth__brand-panel {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    width: min(34rem, 42%);
    flex-shrink: 0;
    background: var(--sidebar);
    color: var(--sidebar-text);
    padding: var(--space-2xl);
  }
  .sev-auth__brand .sev-auth__brand-text strong { color: #fff; }
  .sev-auth__brand .sev-auth__brand-text small { color: var(--sidebar-text-dim); font-size: var(--text-xs); }
  .sev-auth__brand:hover { text-decoration: none; }
  .sev-auth__tagline {
    margin: var(--space-2xl) 0 var(--space-sm);
    font-size: var(--text-2xl);
    font-weight: var(--font-bold);
    line-height: var(--leading-tight);
    color: #fff;
    max-width: 24rem;
  }
  .sev-auth__desc { margin: 0; color: var(--sidebar-text); font-size: var(--text-base); max-width: 26rem; }
  .sev-auth__steps {
    list-style: none; margin: var(--space-xl) 0 0; padding: 0;
    display: flex; flex-direction: column; gap: var(--space-sm);
    counter-reset: sev-step;
  }
  .sev-auth__steps li {
    display: flex; align-items: center; gap: var(--space-sm);
    font-size: var(--text-sm); color: var(--sidebar-text);
    counter-increment: sev-step;
  }
  .sev-auth__steps li::before {
    content: counter(sev-step);
    display: inline-flex; align-items: center; justify-content: center;
    width: 1.5rem; height: 1.5rem; flex-shrink: 0;
    border-radius: 50%;
    background: var(--sidebar-hover);
    border: 1px solid rgb(255 255 255 / 0.2);
    font-size: var(--text-xs); font-weight: var(--font-semibold); color: #fff;
  }
  .sev-auth__school { margin: 0; font-size: var(--text-sm); color: var(--sidebar-text-dim); }
}
</style>
