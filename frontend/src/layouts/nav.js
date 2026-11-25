/**
 * SEVARS canonical navigation — single source for sidebar + topbar context.
 *
 * Menu items, destinations, and role visibility are the product contract.
 * Do NOT change them for visual reasons. Presentational grouping labels
 * (section headings) are the only editorial layer here.
 */
import {
  Archive,
  BarChart3,
  DatabaseBackup,
  FileText,
  History,
  Inbox,
  LayoutDashboard,
  ListChecks,
  Send,
  Users,
} from 'lucide-vue-next'

export const ROLE_LABELS = {
  admin: 'Admin',
  staf_tu: 'Staf TU',
  kepala_tu: 'Kepala TU',
  kepala_sekolah: 'Kepala Sekolah',
}

export const NAV_SECTIONS = [
  {
    label: 'Utama',
    items: [
      { to: '/app/dashboard', label: 'Dashboard', icon: LayoutDashboard, roles: ['admin', 'staf_tu', 'kepala_tu', 'kepala_sekolah'] },
      { to: '/app/perlu-tindakan', label: 'Perlu Tindakan', icon: ListChecks, roles: ['staf_tu', 'kepala_tu', 'kepala_sekolah'] },
    ],
  },
  {
    label: 'Surat',
    items: [
      { to: '/app/surat-masuk', label: 'Surat Masuk', icon: Inbox, roles: ['staf_tu', 'kepala_tu', 'kepala_sekolah'] },
      { to: '/app/surat-keluar', label: 'Surat Keluar', icon: Send, roles: ['staf_tu', 'kepala_sekolah'] },
      { to: '/app/template-surat', label: 'Template Surat', icon: FileText, roles: ['staf_tu'] },
    ],
  },
  {
    label: 'Kelola',
    items: [
      { to: '/app/arsip', label: 'Arsip', icon: Archive, roles: ['admin', 'staf_tu', 'kepala_sekolah'] },
      { to: '/app/laporan', label: 'Laporan', icon: BarChart3, roles: ['admin', 'staf_tu', 'kepala_tu', 'kepala_sekolah'] },
    ],
  },
  {
    label: 'Sistem',
    items: [
      { to: '/app/pengguna', label: 'Pengguna', icon: Users, roles: ['admin'] },
      { to: '/app/aktivitas', label: 'Aktivitas', icon: History, roles: ['admin'] },
      { to: '/app/pengaturan', label: 'Backup', icon: DatabaseBackup, roles: ['admin'] },
    ],
  },
]

/** Section heading for the current path (topbar context). Empty when outside the nav tree. */
export function findSectionForPath(path) {
  if (typeof path !== 'string') return ''
  for (const section of NAV_SECTIONS) {
    for (const item of section.items) {
      if (path === item.to || path.startsWith(`${item.to}/`)) return section.label
    }
  }
  return ''
}

export function roleLabel(slug) {
  return ROLE_LABELS[slug] ?? 'Pengguna'
}

export function userInitials(name) {
  return (name ?? '?')
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('')
}
