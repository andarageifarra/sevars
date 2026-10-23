export const OUTGOING_STATUS = {
  draft: { label: 'Draf', tone: 'neutral' },
  in_review: { label: 'Review', tone: 'info' },
  reviewed: { label: 'Menunggu persetujuan', tone: 'primary' },
  approved: { label: 'Menunggu TTE', tone: 'warning' },
  rejected: { label: 'Dikembalikan', tone: 'danger' },
  signed: { label: 'Ditandatangani', tone: 'success' },
  issued: { label: 'Diterbitkan', tone: 'success' },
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
  { label: 'Persetujuan & TTE' },
  { label: 'Penerbitan' },
  { label: 'Arsip' },
]

/**
 * Map letter status to the active step of the outgoing flow.
 * The projection follows review, approval, TTE, issue, and archive states.
 */
export function flowActiveIndex(status) {
  const map = {
    draft: 0,
    in_review: 1,
    rejected: 1,
    reviewed: 2,
    approved: 2,
    signed: 3,
    issued: 4,
    archived: FLOW_STEPS.length,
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
