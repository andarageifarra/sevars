<script setup>
import BrandMark from '@/components/BrandMark.vue'

defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
})
</script>

<template>
  <div class="sev-auth">
    <div class="sev-auth__photo-panel">
      <img src="/11pt2.jpeg" alt="" loading="eager" />
      <router-link to="/" class="sev-auth__brand" aria-label="SEVARS. Kembali ke beranda.">
        <BrandMark variant="sevars" size="sm" theme="dark" :show-text="false" />
      </router-link>
      <div class="sev-auth__intro">
        <h2>Surat sekolah lebih tertata.</h2>
        <p>Surat masuk, keluar, dan arsip dalam satu alur.</p>
      </div>
    </div>
    <main class="sev-auth__main" id="main-content">
      <div class="sev-auth__form-wrap">
        <h1 class="sev-auth__title">{{ title }}</h1>
        <p v-if="subtitle" class="sev-body sev-auth__subtitle">{{ subtitle }}</p>
        <slot />
      </div>
    </main>
  </div>
</template>

<style scoped>
.sev-auth { display: grid; grid-template-columns: minmax(0, 1.08fr) minmax(28rem, 0.92fr); height: 100vh; height: 100svh; overflow: hidden; background: var(--surface) url('/blue-cat-pattern.png') 0 0 / 1100px 900px repeat; }
.sev-auth__photo-panel { position: relative; min-width: 0; min-height: 0; overflow: hidden; background: var(--primary-soft); }
.sev-auth__photo-panel img { display: block; width: 100%; height: 100%; object-fit: cover; object-position: center; }
.sev-auth__photo-panel::after { content: ''; position: absolute; inset: 0; background: linear-gradient(180deg, rgb(12 33 61 / 0.08) 22%, rgb(12 33 61 / 0.82) 100%); pointer-events: none; }
.sev-auth__photo-panel .sev-auth__brand { position: absolute; top: 1.25rem; left: 1.25rem; z-index: 1; padding: 0.35rem 0.5rem; border-radius: var(--radius-md); background: rgb(255 255 255 / 0.82); backdrop-filter: blur(8px); }
.sev-auth__photo-panel .sev-auth__brand :deep(.sev-brandmark--dark) { color: var(--primary-ink); }
.sev-auth__photo-panel .sev-auth__brand :deep(.sev-brandmark--dark .sev-brandmark__subtitle) { color: var(--text-secondary); }
.sev-auth__intro { position: absolute; z-index: 1; top: clamp(5rem, 12vh, 7rem); left: clamp(2rem, 6vw, 6rem); width: min(70%, 34rem); color: #fff; }
.sev-auth__intro h2 { max-width: 34rem; margin: 0; font-size: clamp(1.7rem, 3.1vw, 2.8rem); font-weight: var(--font-semibold); line-height: 1.12; letter-spacing: -0.035em; text-shadow: 0 2px 12px rgb(5 20 40 / 0.5); }
.sev-auth__intro p { max-width: 30rem; margin: 0.6rem 0 0; color: #e4edfa; font-size: 0.9rem; line-height: 1.45; text-shadow: 0 1px 8px rgb(5 20 40 / 0.65); }
.sev-auth__main {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: clamp(1.5rem, 5vh, 3rem) clamp(2rem, 6vw, 6rem);
  min-width: 0;
  min-height: 0;
  background: var(--surface) url('/blue-cat-pattern.png') 0 0 / 1100px 900px repeat;
}
.sev-auth__form-wrap { width: min(100%, 27rem); }
.sev-auth__brand { display: inline-flex; align-items: center; text-decoration: none; }
.sev-auth__title {
  margin: 0;
  font-size: 2rem; font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-tight); line-height: var(--leading-tight);
}
.sev-auth__subtitle { margin-top: 0.5rem; margin-bottom: 1.75rem; }

@media (max-width: 900px) {
  .sev-auth { grid-template-columns: 1fr; grid-template-rows: minmax(10rem, 28svh) minmax(0, 1fr); height: 100vh; height: 100svh; overflow-y: auto; }
  .sev-auth__photo-panel { min-height: 10rem; }
  .sev-auth__intro { top: 5rem; right: 1.25rem; left: 1.25rem; width: auto; }
  .sev-auth__intro h2 { font-size: clamp(1.2rem, 5vw, 1.6rem); }
  .sev-auth__intro p { max-width: 26rem; margin-top: 0.35rem; font-size: 0.75rem; }
  .sev-auth__main { align-items: flex-start; padding: 1.5rem 1.25rem 2rem; }
  .sev-auth__form-wrap { width: min(100%, 31rem); margin: 0 auto; }
}
</style>
