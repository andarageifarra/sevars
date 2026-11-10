import { createRouter, createWebHistory } from 'vue-router'
import AppShell from '@/layouts/AppShell.vue'
import { useAuthStore } from '@/stores/auth'

const ALL_ROLES = ['admin', 'staf_tu', 'kepala_sekolah']

const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      name: 'landing',
      component: () => import('@/views/LandingView.vue'),
    },
    {
      path: '/login',
      name: 'login',
      meta: { guestOnly: true, title: 'Masuk' },
      component: () => import('@/views/LoginView.vue'),
    },
    {
      path: '/register',
      name: 'register',
      meta: { guestOnly: true, title: 'Daftar' },
      component: () => import('@/views/RegisterView.vue'),
    },
    {
      path: '/forgot-password',
      name: 'forgot-password',
      meta: { guestOnly: true, title: 'Lupa Password' },
      component: () => import('@/views/ForgotPasswordView.vue'),
    },
    {
      path: '/reset-password',
      name: 'reset-password',
      meta: { guestOnly: true, title: 'Atur Ulang Password' },
      component: () => import('@/views/ResetPasswordView.vue'),
    },
    {
      path: '/verifikasi/:code',
      name: 'verifikasi',
      meta: { title: 'Verifikasi Dokumen' },
      component: () => import('@/views/VerificationView.vue'),
    },
    {
      path: '/app',
      component: AppShell,
      meta: { requiresAuth: true },
      children: [
        { path: '', redirect: '/app/dashboard' },
        {
          path: 'dashboard',
          name: 'dashboard',
          meta: { title: 'Dashboard', subtitle: 'Ringkasan aktivitas SEVARS', roles: ['admin', 'staf_tu', 'kepala_tu', 'kepala_sekolah'] },
          component: () => import('@/views/DashboardView.vue'),
        },
        {
          path: 'surat-masuk',
          name: 'surat-masuk',
          meta: { title: 'Surat Masuk', subtitle: 'Pencatatan, verifikasi, disposisi, dan arsip', roles: ['staf_tu', 'kepala_tu', 'kepala_sekolah'] },
          component: () => import('@/views/letters/IncomingList.vue'),
        },
        {
          path: 'perlu-tindakan',
          name: 'perlu-tindakan',
          meta: { title: 'Perlu Tindakan', subtitle: 'Tugas surat dan disposisi sesuai peran Anda', roles: ['staf_tu', 'kepala_tu', 'kepala_sekolah'] },
          component: () => import('@/views/ActionRequiredView.vue'),
        },
        {
          path: 'surat-masuk/baru',
          name: 'surat-masuk-baru',
          meta: { title: 'Catat Surat Masuk', subtitle: 'Pencatatan surat baru', roles: ['staf_tu'] },
          component: () => import('@/views/letters/IncomingForm.vue'),
        },
        {
          path: 'surat-masuk/:id',
          name: 'surat-masuk-detail',
          meta: { title: 'Detail Surat Masuk', subtitle: 'Informasi surat dan disposisi', roles: ['staf_tu', 'kepala_tu', 'kepala_sekolah'] },
          component: () => import('@/views/letters/IncomingDetail.vue'),
        },
        {
          path: 'surat-masuk/:id/ubah',
          name: 'surat-masuk-ubah',
          meta: { title: 'Ubah Surat Masuk', subtitle: 'Perbarui catatan surat', roles: ['staf_tu'] },
          component: () => import('@/views/letters/IncomingForm.vue'),
        },
        {
          path: 'surat-keluar',
          name: 'surat-keluar',
          meta: { title: 'Surat Keluar', subtitle: 'Draf, review, persetujuan, dan penandatanganan', roles: ['staf_tu', 'kepala_sekolah'] },
          component: () => import('@/views/outgoing/OutgoingList.vue'),
        },
        {
          path: 'surat-keluar/baru',
          name: 'surat-keluar-baru',
          meta: { title: 'Buat Surat Keluar', subtitle: 'Draf baru dari template atau bebas', roles: ['staf_tu'] },
          component: () => import('@/views/outgoing/OutgoingForm.vue'),
        },
        {
          path: 'surat-keluar/:id',
          name: 'surat-keluar-detail',
          meta: { title: 'Telaah Surat Keluar', subtitle: 'Naskah, alur, dan aksi', roles: ['staf_tu', 'kepala_sekolah'] },
          component: () => import('@/views/outgoing/OutgoingDetail.vue'),
        },
        {
          path: 'surat-keluar/:id/ubah',
          name: 'surat-keluar-ubah',
          meta: { title: 'Ubah Draf Surat', subtitle: 'Perbarui draf sebelum persetujuan', roles: ['staf_tu'] },
          component: () => import('@/views/outgoing/OutgoingForm.vue'),
        },
        {
          path: 'template-surat',
          name: 'template-surat',
          meta: { title: 'Template Surat', subtitle: 'Kelola pola surat resmi sekolah', roles: ['staf_tu'] },
          component: () => import('@/views/outgoing/TemplateList.vue'),
        },
        {
          path: 'arsip',
          name: 'arsip',
          meta: { title: 'Arsip', subtitle: 'Arsip aktif, inaktif, dan retensi', roles: ALL_ROLES },
          component: () => import('@/views/archive/ArchiveView.vue'),
        },
        {
          path: 'arsip/:id',
          name: 'arsip-detail',
          meta: { title: 'Detail Arsip', subtitle: 'Metadata dan jadwal retensi', roles: ALL_ROLES },
          component: () => import('@/views/archive/ArchiveDetail.vue'),
        },
        {
          path: 'laporan',
          name: 'laporan',
          meta: { title: 'Laporan', subtitle: 'Rekapitulasi berbasis data aktual', roles: ['admin', 'staf_tu', 'kepala_tu', 'kepala_sekolah'] },
          component: () => import('@/views/ReportsView.vue'),
        },
        {
          path: 'pengaturan',
          name: 'pengaturan',
          meta: { title: 'Pengaturan', subtitle: 'Konfigurasi sistem dan akun', roles: ['admin'] },
          component: () => import('@/views/SettingsView.vue'),
        },
        {
          path: 'pengguna',
          name: 'pengguna',
          meta: { title: 'Pengguna', subtitle: 'Kelola akun dan persetujuan', roles: ['admin'] },
          component: () => import('@/views/UsersView.vue'),
        },
        {
          path: 'aktivitas',
          name: 'aktivitas',
          meta: { title: 'Aktivitas', subtitle: 'Jejak audit tindakan pengguna', roles: ['admin'] },
          component: () => import('@/views/ActivityView.vue'),
        },
        {
          path: 'profil',
          name: 'profil',
          meta: { title: 'Profil', subtitle: 'Akun dan pengaturan pribadi', roles: ['admin', 'staf_tu', 'kepala_tu', 'kepala_sekolah'] },
          component: () => import('@/views/ProfileView.vue'),
        },
        {
          path: 'preview',
          name: 'design-preview',
          meta: { title: 'Pratinjau Komponen', subtitle: 'Internal — fondasi visual', roles: ['admin'] },
          component: () => import('@/views/DesignPreview.vue'),
        },
      ],
    },
    {
      path: '/403',
      name: 'forbidden',
      meta: { title: 'Akses ditolak' },
      component: () => import('@/views/ForbiddenView.vue'),
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      meta: { title: 'Halaman tidak ditemukan' },
      component: () => import('@/views/NotFound.vue'),
    },
  ],
  scrollBehavior() {
    return { top: 0 }
  },
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  if (!auth.initialized) {
    // Don't freeze navigation if /me hangs; proceed unauthenticated after 5s.
    await Promise.race([auth.init(), new Promise((r) => setTimeout(r, 5000))])
  }

  // Internal preview never ships to production users.
  if (to.name === 'design-preview' && import.meta.env.PROD) {
    return { path: '/app/dashboard' }
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { path: '/login', query: { next: to.fullPath } }
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    return { path: '/app/dashboard' }
  }

  const roles = to.meta.roles
  if (Array.isArray(roles) && auth.isAuthenticated && !auth.hasRole(...roles)) {
    return { path: '/403', query: { from: to.fullPath } }
  }

  return true
})

export default router
