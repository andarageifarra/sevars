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
      <router-link to="/" class="sev-auth__brand" aria-label="SEVARS — kembali ke beranda">
        <BrandMark variant="sevars" size="sm" theme="dark" :show-text="false" />
      </router-link>
      <div class="sev-auth__story">
        <span class="sev-auth__story-kicker">Administrasi sekolah, tertata.</span>
        <p>Setiap surat punya alur yang jelas. Setiap dokumen mudah ditemukan kembali.</p>
        <span class="sev-auth__story-foot">Sistem Elektronik Administrasi Surat</span>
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
.sev-auth { display: grid; grid-template-columns: minmax(0, 1.08fr) minmax(28rem, 0.92fr); height: 100vh; height: 100svh; overflow: hidden; background: var(--surface); }
.sev-auth__photo-panel { position: relative; min-width: 0; min-height: 0; overflow: hidden; background: var(--primary-soft); }
.sev-auth__photo-panel img { display: block; width: 100%; height: 100%; object-fit: cover; object-position: center; }
.sev-auth__photo-panel::after { content: ''; position: absolute; inset: 0; background: linear-gradient(180deg, rgb(12 33 61 / 0.08) 22%, rgb(12 33 61 / 0.82) 100%); pointer-events: none; }
.sev-auth__photo-panel .sev-auth__brand { position: absolute; top: 1.25rem; left: 1.25rem; z-index: 1; padding: 0.35rem 0.5rem; border-radius: var(--radius-md); background: rgb(255 255 255 / 0.82); backdrop-filter: blur(8px); }
.sev-auth__photo-panel .sev-auth__brand :deep(.sev-brandmark--dark) { color: var(--primary-ink); }
.sev-auth__photo-panel .sev-auth__brand :deep(.sev-brandmark--dark .sev-brandmark__subtitle) { color: var(--text-secondary); }
.sev-auth__story { position: absolute; z-index: 1; left: clamp(2rem, 6vw, 6rem); right: clamp(2rem, 6vw, 6rem); bottom: clamp(2rem, 7vh, 5.5rem); color: white; }
.sev-auth__story-kicker { display: inline-block; padding: 0.4rem 0.7rem; border: 1px solid rgb(255 255 255 / 0.3); border-radius: 999px; color: #e4edfa; background: rgb(20 43 75 / 0.38); font-size: var(--text-xs); font-weight: var(--font-semibold); letter-spacing: 0.04em; }
.sev-auth__story p { max-width: 34rem; margin: 1.25rem 0 0; font-size: clamp(1.8rem, 3.1vw, 3.15rem); font-weight: var(--font-semibold); line-height: 1.12; letter-spacing: -0.04em; }
.sev-auth__story-foot { display: block; margin-top: 1.5rem; color: #cad8eb; font-size: var(--text-sm); }
.sev-auth__main {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: clamp(1.5rem, 5vh, 3rem) clamp(2rem, 6vw, 6rem);
  min-width: 0;
  min-height: 0;
  background: var(--surface);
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
  .sev-auth__story { left: 1.25rem; right: 1.25rem; bottom: 1.25rem; }
  .sev-auth__story-kicker { font-size: 0.6875rem; }
  .sev-auth__story p { max-width: 28rem; margin-top: 0.5rem; font-size: clamp(1.25rem, 5vw, 1.75rem); }
  .sev-auth__story-foot { display: none; }
  .sev-auth__main { align-items: flex-start; padding: 1.5rem 1.25rem 2rem; }
  .sev-auth__form-wrap { width: min(100%, 31rem); margin: 0 auto; }
}
</style>
