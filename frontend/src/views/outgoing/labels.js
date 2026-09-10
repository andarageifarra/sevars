export const OUTGOING_STATUS = {
  draft: { label: 'Draf', tone: 'neutral' },
  in_review: { label: 'Review', tone: 'info' },
  reviewed: { label: 'Siap Persetujuan', tone: 'primary' },
  approved: { label: 'Disetujui', tone: 'success' },
  rejected: { label: 'Ditolak', tone: 'danger' },
  issued: { label: 'Terbit', tone: 'success' },
  signed: { label: 'Ditandatangani', tone: 'success' },
  archived: { label: 'Diarsipkan', tone: 'neutral' },
}

export const OUTGOING_PRIORITY = {
  normal: { label: 'Biasa', tone: 'neutral' },
  important: { label: 'Penting', tone: 'warning' },
  urgent: { label: 'Segera', tone: 'danger' },
}

export const SIGNATURE_STATUS = {
  pending: { label: 'Menunggu', tone: 'warning' },
  signed: { label: 'Ditandatangani', tone: 'success' },
}

export const SIGNING_MODE = {
  sequential: { label: 'Berurutan', hint: 'Penandatangan berikutnya menunggu giliran sesuai urutan.' },
  parallel: { label: 'Paralel', hint: 'Semua penandatangan dapat menandatangani bersamaan.' },
}

export const TEMPLATE_STATUS = {
  active: { label: 'Aktif', tone: 'success' },
  inactive: { label: 'Nonaktif', tone: 'neutral' },
}

export const FLOW_STEPS = [
  { label: 'Draf' },
  { label: 'Review' },
  { label: 'Persetujuan' },
  { label: 'Issue' },
  { label: 'Signature' },
  { label: 'Arsip' },
]

/**
 * Map letter status to the active step of the outgoing flow.
 * Approval/issue/signature transitions arrive in Phase 7.
 */
export function flowActiveIndex(status) {
  const map = {
    draft: 0,
    in_review: 1,
    rejected: 1,
    reviewed: 2,
    approved: 3,
    issued: 4,
    signed: 5,
    archived: 6,
  }
  return map[status] ?? 0
}

export function formatDateId(iso) {
  if (!iso) return '—'
  try {
    return new Date(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
  } catch {
    return '—'
  }
}
