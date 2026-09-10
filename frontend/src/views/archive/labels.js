export const ARCHIVE_PHASE = {
  active: { label: 'Aktif', tone: 'success' },
  inactive: { label: 'Inaktif', tone: 'warning' },
  expired: { label: 'Kedaluwarsa', tone: 'danger' },
}

export const ARCHIVE_TYPE = {
  incoming: { label: 'Surat Masuk' },
  outgoing: { label: 'Surat Keluar' },
}

export function formatDateId(iso) {
  if (!iso) return '—'
  try {
    return new Date(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
  } catch {
    return '—'
  }
}
