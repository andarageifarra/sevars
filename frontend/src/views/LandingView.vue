<script setup>
import {
  Archive,
  ArrowRight,
  BadgeCheck,
  BellRing,
  FileCheck2,
  FileText,
  Files,
  Inbox,
  Menu,
  PenLine,
  QrCode,
  Search,
  Send,
  ShieldCheck,
  Users,
  X,
} from 'lucide-vue-next'
import { ref } from 'vue'
import AppButton from '@/components/AppButton.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import WorkflowStepper from '@/components/WorkflowStepper.vue'

const menuOpen = ref(false)

const heroSteps = [
  { label: 'Draf' },
  { label: 'Review' },
  { label: 'Approval' },
  { label: 'Internal Signature' },
  { label: 'Arsip' },
]

const previewRows = [
  { nomor: '421/114/SMK11/II/2026', perihal: 'Undangan rapat koordinasi (ilustrasi)', status: 'Disposisi', tone: 'warning' },
  { nomor: '421/115/SMK11/II/2026', perihal: 'Permohonan data sarana (ilustrasi)', status: 'Diproses', tone: 'info' },
  { nomor: '420/031/SMK11/II/2026', perihal: 'Surat tugas kegiatan (ilustrasi)', status: 'Disetujui', tone: 'success' },
]

const incomingFlow = ['Pencatatan', 'Disposisi', 'Proses', 'Arsip']
const outgoingFlow = ['Template', 'Draf', 'Review', 'Approval', 'Issue', 'Internal Signature', 'Arsip']

const features = [
  { icon: Inbox, title: 'Surat Masuk', desc: 'Catat, kelola disposisi, pantau proses, hingga pengarsipan dalam satu alur.' },
  { icon: Send, title: 'Surat Keluar', desc: 'Dari template dan draf sampai penerbitan surat resmi sekolah.' },
  { icon: FileText, title: 'Template Surat', desc: 'Pola surat baku dengan snapshot isi — template baru tidak mengubah surat lama.' },
  { icon: FileCheck2, title: 'Review & Approval', desc: 'Ruang telaah dan antrean persetujuan Kepala Sekolah yang jelas.' },
  { icon: PenLine, title: 'Internal Signature (Demo)', desc: 'Tanda tangan internal untuk lingkup demo di dalam sistem.' },
  { icon: QrCode, title: 'Verifikasi QR', desc: 'Kode verifikasi unik pada dokumen yang telah memenuhi alur penandatanganan.' },
  { icon: Archive, title: 'Arsip & Retensi', desc: 'Arsip aktif, inaktif, klasifikasi, kategori, dan masa retensi.' },
  { icon: Search, title: 'Pencarian', desc: 'Temukan kembali dokumen berdasarkan nomor, perihal, dan kategori.' },
  { icon: Users, title: 'Hak Akses Peran', desc: 'Admin, Staf TU, dan Kepala Sekolah dengan kewenangan masing-masing.' },
  { icon: BellRing, title: 'Jejak Aktivitas', desc: 'Catatan aktivitas pengguna untuk keterlacakan administrasi.' },
]

const roles = [
  { icon: ShieldCheck, name: 'Admin', desc: 'Mengelola pengguna, persetujuan akun, dan konfigurasi sistem.' },
  { icon: Files, name: 'Staf TU', desc: 'Menangani pencatatan surat, disposisi, template, dan pengarsipan.' },
  { icon: BadgeCheck, name: 'Kepala Sekolah', desc: 'Menelaah dan menyetujui surat keluar serta alur yang membutuhkan otorisasi.' },
]
</script>

<template>
  <div class="sev-landing">
    <!-- ============ NAV ============ -->
    <header class="sev-lnav">
      <div class="sev-lnav__inner">
        <router-link to="/" class="sev-lnav__brand" aria-label="SEVARS — beranda">
          <svg viewBox="0 0 32 32" width="28" height="28" aria-hidden="true">
            <rect x="3" y="5" width="26" height="22" rx="4" fill="#2563eb" />
            <path d="M10 12h12M10 16h12M10 20h7" stroke="#fff" stroke-width="2" stroke-linecap="round" />
          </svg>
          <span class="sev-lnav__brand-text"><strong>SEVARS</strong><small>SMKN 11 Bandung</small></span>
        </router-link>
        <nav class="sev-lnav__links" aria-label="Navigasi landing">
          <a href="#alur">Alur</a>
          <a href="#fitur">Fitur</a>
          <a href="#peran">Peran</a>
        </nav>
        <div class="sev-lnav__cta">
          <AppButton variant="primary" to="/login">Masuk ke SEVARS</AppButton>
          <button
            type="button"
            class="sev-lnav__burger"
            :aria-expanded="menuOpen.toString()"
            aria-label="Buka menu navigasi"
            @click="menuOpen = !menuOpen"
          >
            <Menu v-if="!menuOpen" aria-hidden="true" />
            <X v-else aria-hidden="true" />
          </button>
        </div>
      </div>
      <nav v-if="menuOpen" class="sev-lnav__mobile" aria-label="Navigasi seluler">
        <a href="#alur" @click="menuOpen = false">Alur</a>
        <a href="#fitur" @click="menuOpen = false">Fitur</a>
        <a href="#peran" @click="menuOpen = false">Peran</a>
        <AppButton variant="primary" to="/login" block @click="menuOpen = false">Masuk ke SEVARS</AppButton>
      </nav>
    </header>

    <main id="main-content">
      <!-- ============ HERO ============ -->
      <section class="sev-hero">
        <div class="sev-hero__inner">
          <div class="sev-hero__copy">
            <p class="sev-hero__eyebrow"><span class="sev-hero__dot" aria-hidden="true" />SMKN 11 Bandung</p>
            <h1 class="sev-hero__title">SEVARS<br /><span>Sebelas Archive System</span></h1>
            <p class="sev-hero__desc">
              Platform pengelolaan surat masuk, surat keluar, persetujuan,
              tanda tangan internal, dan arsip sekolah dalam satu sistem digital
              yang tertib dan mudah ditelusuri.
            </p>
            <div class="sev-hero__ctas">
              <AppButton variant="primary" size="lg" to="/login">
                Masuk ke SEVARS <ArrowRight aria-hidden="true" />
              </AppButton>
              <AppButton variant="secondary" size="lg" to="/register">Daftar Staf TU</AppButton>
            </div>
            <p class="sev-hero__note">
              <a href="#alur">Pelajari sistem</a> — lihat alur surat masuk dan surat keluar di bawah.
            </p>
          </div>

          <div class="sev-hero__visual">
            <div class="sev-docmock sev-card" role="img" aria-label="Ilustrasi alur dokumen: draf, review, approval, internal signature, arsip.">
              <div class="sev-docmock__head">
                <div>
                  <p class="sev-docmock__nomor">421/…/SMK11/… (ilustrasi)</p>
                  <p class="sev-docmock__perihal">Naskah surat keluar</p>
                </div>
                <StatusBadge tone="info">Review</StatusBadge>
              </div>
              <div class="sev-docmock__lines" aria-hidden="true">
                <span style="width: 92%" /><span style="width: 100%" /><span style="width: 84%" /><span style="width: 96%" />
              </div>
              <WorkflowStepper :steps="heroSteps" :active="2" />
              <div class="sev-docmock__foot">
                <StatusBadge tone="success" dot>Disetujui</StatusBadge>
                <StatusBadge tone="neutral">Arsip: Aktif</StatusBadge>
              </div>
            </div>
            <p class="sev-caption sev-hero__caption">Ilustrasi alur kerja dokumen — bukan data produksi.</p>
          </div>
        </div>
      </section>

      <!-- ============ PRODUCT PREVIEW ============ -->
      <section class="sev-section" aria-labelledby="preview-title">
        <div class="sev-wrap">
          <p class="sev-eyebrow">Pratinjau Sistem</p>
          <h2 id="preview-title" class="sev-h2">Satu ruang kerja untuk seluruh dokumen</h2>
          <p class="sev-lead">Daftar surat, status, dan alur tampil konsisten di desktop, tablet, maupun ponsel.</p>
          <div class="sev-appmock sev-card" role="img" aria-label="Ilustrasi antarmuka aplikasi SEVARS.">
            <div class="sev-appmock__side" aria-hidden="true">
              <span class="sev-appmock__logo" />
              <span /><span /><span class="is-active" /><span /><span />
            </div>
            <div class="sev-appmock__main">
              <div class="sev-appmock__topbar" aria-hidden="true"><span /><span class="sev-appmock__avatar" /></div>
              <ul class="sev-appmock__rows">
                <li v-for="row in previewRows" :key="row.nomor">
                  <span class="sev-appmock__row-text"><strong>{{ row.nomor }}</strong><small>{{ row.perihal }}</small></span>
                  <StatusBadge :tone="row.tone">{{ row.status }}</StatusBadge>
                </li>
              </ul>
            </div>
          </div>
          <p class="sev-caption">Contoh tampilan antarmuka — ilustrasi, bukan data produksi.</p>
        </div>
      </section>

      <!-- ============ WORKFLOW ============ -->
      <section id="alur" class="sev-section sev-section--muted" aria-labelledby="alur-title">
        <div class="sev-wrap">
          <p class="sev-eyebrow">Alur Kerja</p>
          <h2 id="alur-title" class="sev-h2">Alur surat yang mudah dipahami</h2>
          <div class="sev-flows">
            <article class="sev-flow sev-card">
              <div class="sev-flow__head"><Inbox aria-hidden="true" /><h3>Surat Masuk</h3></div>
              <ol>
                <li v-for="(step, i) in incomingFlow" :key="step">
                  <span class="sev-flow__num" aria-hidden="true">{{ i + 1 }}</span>{{ step }}
                </li>
              </ol>
            </article>
            <article class="sev-flow sev-card">
              <div class="sev-flow__head"><Send aria-hidden="true" /><h3>Surat Keluar</h3></div>
              <ol>
                <li v-for="(step, i) in outgoingFlow" :key="step">
                  <span class="sev-flow__num" aria-hidden="true">{{ i + 1 }}</span>{{ step }}
                </li>
              </ol>
            </article>
          </div>
        </div>
      </section>

      <!-- ============ FEATURES ============ -->
      <section id="fitur" class="sev-section" aria-labelledby="fitur-title">
        <div class="sev-wrap">
          <p class="sev-eyebrow">Fitur</p>
          <h2 id="fitur-title" class="sev-h2">Kemampuan utama SEVARS</h2>
          <div class="sev-features">
            <article v-for="feature in features" :key="feature.title" class="sev-feature sev-card">
              <component :is="feature.icon" class="sev-feature__icon" aria-hidden="true" />
              <h3>{{ feature.title }}</h3>
              <p>{{ feature.desc }}</p>
            </article>
          </div>
        </div>
      </section>

      <!-- ============ ROLES ============ -->
      <section id="peran" class="sev-section sev-section--muted" aria-labelledby="peran-title">
        <div class="sev-wrap">
          <p class="sev-eyebrow">Hak Akses</p>
          <h2 id="peran-title" class="sev-h2">Tiga peran, tanggung jawab jelas</h2>
          <div class="sev-roles">
            <article v-for="role in roles" :key="role.name" class="sev-role sev-card">
              <component :is="role.icon" class="sev-role__icon" aria-hidden="true" />
              <h3>{{ role.name }}</h3>
              <p>{{ role.desc }}</p>
            </article>
          </div>
        </div>
      </section>

      <!-- ============ SCHOOL + CTA ============ -->
      <section class="sev-section" aria-labelledby="cta-title">
        <div class="sev-wrap sev-cta sev-card">
          <p class="sev-eyebrow">SMKN 11 Bandung</p>
          <h2 id="cta-title" class="sev-h2">Tertib surat, mudah ditelusuri, siap diaudit.</h2>
          <p class="sev-lead">Masuk untuk mengelola surat dan arsip sekolah dalam satu sistem digital.</p>
          <AppButton variant="primary" size="lg" to="/login">Masuk ke SEVARS <ArrowRight aria-hidden="true" /></AppButton>
        </div>
      </section>
    </main>

    <!-- ============ FOOTER ============ -->
    <footer class="sev-footer">
      <div class="sev-wrap sev-footer__inner">
        <div class="sev-footer__brand">
          <strong>SEVARS</strong>
          <span>Sebelas Archive System · SMKN 11 Bandung</span>
        </div>
        <nav class="sev-footer__links" aria-label="Navigasi footer">
          <a href="#alur">Alur</a>
          <a href="#fitur">Fitur</a>
          <a href="#peran">Peran</a>
          <router-link to="/login">Masuk</router-link>
        </nav>
      </div>
    </footer>
  </div>
</template>

<style scoped>
.sev-landing { background: var(--surface); color: var(--text-primary); }
.sev-wrap { max-width: var(--content-max-width); margin: 0 auto; padding: 0 var(--space-lg); }
.sev-caption { margin-top: var(--space-sm); font-size: var(--text-xs); color: var(--text-muted); text-align: center; }

/* ---------- Nav ---------- */
.sev-lnav {
  position: sticky; top: 0; z-index: 30;
  background: rgb(255 255 255 / 0.92);
  backdrop-filter: blur(8px);
  border-bottom: 1px solid var(--border);
}
.sev-lnav__inner {
  max-width: var(--content-max-width);
  margin: 0 auto;
  padding: 0 var(--space-lg);
  height: var(--topbar-height);
  display: flex; align-items: center; gap: var(--space-lg);
}
.sev-lnav__brand { display: inline-flex; align-items: center; gap: var(--space-sm); text-decoration: none; }
.sev-lnav__brand-text { display: flex; flex-direction: column; line-height: var(--leading-tight); }
.sev-lnav__brand-text strong { color: var(--text-primary); letter-spacing: 0.06em; }
.sev-lnav__brand-text small { color: var(--text-muted); font-size: var(--text-xs); }
.sev-lnav__links { display: flex; gap: var(--space-lg); margin-left: auto; }
.sev-lnav__links a { font-size: var(--text-sm); font-weight: var(--font-medium); color: var(--text-secondary); }
.sev-lnav__links a:hover { color: var(--primary); text-decoration: none; }
.sev-lnav__cta { display: flex; align-items: center; }
.sev-lnav__burger {
  display: none;
  align-items: center; justify-content: center;
  width: 2.5rem; height: 2.5rem;
  border: 1px solid var(--border); border-radius: var(--radius-md);
  background: var(--surface); color: var(--text-primary); cursor: pointer;
}
.sev-lnav__burger svg { width: 1.25rem; height: 1.25rem; }
.sev-lnav__mobile { display: none; }

/* ---------- Hero ---------- */
.sev-hero { background: var(--surface); border-bottom: 1px solid var(--divider); overflow: hidden; }
.sev-hero__inner {
  max-width: var(--content-max-width);
  margin: 0 auto;
  padding: var(--space-3xl) var(--space-lg);
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--space-2xl);
  align-items: center;
}
.sev-hero__eyebrow {
  display: inline-flex; align-items: center; gap: var(--space-sm);
  margin: 0 0 var(--space-md);
  font-size: var(--text-xs); font-weight: var(--font-semibold);
  letter-spacing: 0.08em; text-transform: uppercase;
  color: var(--primary-active);
  background: var(--primary-soft);
  border: 1px solid var(--primary-border);
  border-radius: var(--radius-pill);
  padding: 0.375rem 0.875rem;
}
.sev-hero__dot { width: 0.5rem; height: 0.5rem; border-radius: 50%; background: var(--primary); }
.sev-hero__title {
  margin: 0;
  font-size: var(--text-3xl);
  font-weight: var(--font-bold);
  line-height: 1.15;
  letter-spacing: -0.02em;
}
.sev-hero__title span { color: var(--primary-active); font-size: var(--text-xl); font-weight: var(--font-semibold); }
.sev-hero__desc { margin: var(--space-md) 0 0; color: var(--text-secondary); font-size: var(--text-lg); max-width: 32rem; }
.sev-hero__ctas { display: flex; gap: var(--space-sm); flex-wrap: wrap; margin-top: var(--space-lg); }
.sev-hero__note { margin: var(--space-md) 0 0; font-size: var(--text-sm); color: var(--text-muted); }

.sev-hero__visual { min-width: 0; }
.sev-docmock { padding: var(--space-lg); }
.sev-docmock__head { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-md); }
.sev-docmock__nomor { margin: 0; font-size: var(--text-xs); color: var(--text-muted); font-family: var(--font-mono); }
.sev-docmock__perihal { margin: 0.125rem 0 0; font-size: var(--text-base); font-weight: var(--font-semibold); }
.sev-docmock__lines { display: flex; flex-direction: column; gap: 0.5rem; margin: var(--space-md) 0; }
.sev-docmock__lines span { display: block; height: 0.625rem; border-radius: var(--radius-pill); background: var(--divider); }
.sev-docmock__foot { display: flex; gap: var(--space-sm); flex-wrap: wrap; margin-top: var(--space-md); }

/* ---------- Sections ---------- */
.sev-section { padding: var(--space-3xl) 0; }
.sev-section--muted { background: var(--surface-muted); border-top: 1px solid var(--divider); border-bottom: 1px solid var(--divider); }
.sev-eyebrow {
  margin: 0 0 var(--space-sm);
  font-size: var(--text-xs); font-weight: var(--font-semibold);
  letter-spacing: 0.08em; text-transform: uppercase;
  color: var(--primary);
}
.sev-h2 { margin: 0; font-size: var(--text-2xl); font-weight: var(--font-bold); letter-spacing: -0.01em; }
.sev-lead { margin: var(--space-sm) 0 0; color: var(--text-secondary); max-width: 44rem; }

/* ---------- Preview mock ---------- */
.sev-appmock {
  margin-top: var(--space-xl);
  display: grid;
  grid-template-columns: 4rem 1fr;
  overflow: hidden;
  min-height: 18rem;
}
.sev-appmock__side {
  background: var(--sidebar);
  padding: var(--space-md) var(--space-sm);
  display: flex; flex-direction: column; gap: var(--space-sm); align-items: center;
}
.sev-appmock__side span { display: block; width: 100%; height: 0.625rem; border-radius: var(--radius-pill); background: rgb(255 255 255 / 0.14); }
.sev-appmock__side .sev-appmock__logo { height: 1.75rem; border-radius: var(--radius-sm); background: var(--primary); }
.sev-appmock__side .is-active { background: var(--primary); }
.sev-appmock__main { min-width: 0; display: flex; flex-direction: column; }
.sev-appmock__topbar {
  display: flex; align-items: center; justify-content: space-between;
  padding: var(--space-sm) var(--space-md);
  border-bottom: 1px solid var(--divider);
}
.sev-appmock__topbar span:first-child { display: block; width: 10rem; height: 0.875rem; border-radius: var(--radius-pill); background: var(--divider); }
.sev-appmock__avatar { display: block; width: 1.75rem; height: 1.75rem; border-radius: 50%; background: var(--primary-soft); border: 1px solid var(--primary-border); }
.sev-appmock__rows { list-style: none; margin: 0; padding: var(--space-md); display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-appmock__rows li {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-md);
  padding: var(--space-sm) var(--space-md);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--surface);
}
.sev-appmock__row-text { display: flex; flex-direction: column; min-width: 0; }
.sev-appmock__row-text strong { font-size: var(--text-sm); font-family: var(--font-mono); font-weight: var(--font-medium); }
.sev-appmock__row-text small { font-size: var(--text-xs); color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

/* ---------- Flows ---------- */
.sev-flows { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-lg); margin-top: var(--space-xl); }
.sev-flow { padding: var(--space-xl); }
.sev-flow__head { display: flex; align-items: center; gap: var(--space-sm); margin-bottom: var(--space-md); }
.sev-flow__head svg { width: 1.375rem; height: 1.375rem; color: var(--primary); }
.sev-flow__head h3 { margin: 0; font-size: var(--text-lg); font-weight: var(--font-semibold); }
.sev-flow ol { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-flow li { display: flex; align-items: center; gap: var(--space-sm); font-size: var(--text-sm); font-weight: var(--font-medium); }
.sev-flow__num {
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.625rem; height: 1.625rem; flex-shrink: 0;
  border-radius: 50%;
  background: var(--primary-soft); color: var(--primary-active);
  font-size: var(--text-xs); font-weight: var(--font-bold);
}

/* ---------- Features ---------- */
.sev-features { display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: var(--space-md); margin-top: var(--space-xl); }
.sev-feature { padding: var(--space-lg); }
.sev-feature__icon { width: 1.625rem; height: 1.625rem; color: var(--primary); }
.sev-feature h3 { margin: var(--space-sm) 0 0.25rem; font-size: var(--text-base); font-weight: var(--font-semibold); }
.sev-feature p { margin: 0; font-size: var(--text-sm); color: var(--text-secondary); }

/* ---------- Roles ---------- */
.sev-roles { display: grid; grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr)); gap: var(--space-md); margin-top: var(--space-xl); }
.sev-role { padding: var(--space-xl); text-align: left; }
.sev-role__icon { width: 2rem; height: 2rem; color: var(--primary); }
.sev-role h3 { margin: var(--space-sm) 0 0.25rem; font-size: var(--text-lg); font-weight: var(--font-semibold); }
.sev-role p { margin: 0; font-size: var(--text-sm); color: var(--text-secondary); }

/* ---------- CTA + footer ---------- */
.sev-cta { text-align: center; padding: var(--space-2xl) var(--space-lg); display: flex; flex-direction: column; align-items: center; gap: var(--space-sm); }
.sev-cta .sev-lead { text-align: center; }
.sev-footer { border-top: 1px solid var(--border); background: var(--surface); }
.sev-footer__inner {
  display: flex; align-items: center; justify-content: space-between;
  gap: var(--space-md); flex-wrap: wrap;
  padding-top: var(--space-lg); padding-bottom: var(--space-lg);
}
.sev-footer__brand { display: flex; flex-direction: column; }
.sev-footer__brand strong { letter-spacing: 0.06em; }
.sev-footer__brand span { font-size: var(--text-xs); color: var(--text-muted); }
.sev-footer__links { display: flex; gap: var(--space-lg); }
.sev-footer__links a { font-size: var(--text-sm); color: var(--text-secondary); }

/* ---------- Responsive ---------- */
@media (max-width: 1024px) {
  .sev-hero__inner { grid-template-columns: 1fr; gap: var(--space-xl); padding: var(--space-2xl) var(--space-lg); }
  .sev-hero__desc { font-size: var(--text-base); }
  .sev-flows { grid-template-columns: 1fr; }
}
@media (max-width: 768px) {
  .sev-lnav__links { display: none; }
  .sev-lnav__cta .sev-btn { display: none; }
  .sev-lnav__burger { display: inline-flex; }
  .sev-lnav__mobile {
    display: flex; flex-direction: column; gap: var(--space-sm);
    padding: var(--space-md) var(--space-lg) var(--space-lg);
    border-top: 1px solid var(--divider);
  }
  .sev-lnav__mobile a { font-size: var(--text-base); font-weight: var(--font-medium); color: var(--text-primary); padding: 0.5rem 0; }
  .sev-section { padding: var(--space-2xl) 0; }
  .sev-hero__title { font-size: var(--text-2xl); }
}
@media (max-width: 480px) {
  .sev-wrap, .sev-lnav__inner, .sev-hero__inner { padding-left: var(--space-md); padding-right: var(--space-md); }
  .sev-hero__ctas .sev-btn { flex: 1 1 100%; }
  .sev-appmock__row-text small { display: none; }
  .sev-footer__inner { flex-direction: column; align-items: flex-start; }
}
</style>
