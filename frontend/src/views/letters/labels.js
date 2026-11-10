export const LETTER_STATUS = {
  registered: { label: 'Tercatat', tone: 'info' },
  verified: { label: 'Terverifikasi Kepala TU', tone: 'primary' },
  disposed: { label: 'Didisposisi', tone: 'primary' },
  in_progress: { label: 'Diproses', tone: 'warning' },
  completed: { label: 'Selesai', tone: 'success' },
  archived: { label: 'Diarsipkan', tone: 'neutral' },
}

export const LETTER_PRIORITY = {
  normal: { label: 'Biasa', tone: 'neutral' },
  important: { label: 'Penting', tone: 'warning' },
  urgent: { label: 'Segera', tone: 'danger' },
}

export const LETTER_NATURE = {
  very_urgent: 'SS — Sangat segera',
  urgent: 'S — Segera',
  confidential: 'R — Rahasia',
}

export const DISPOSITION_STATUS = {
  pending: { label: 'Menunggu', tone: 'warning' },
  in_progress: { label: 'Diproses', tone: 'info' },
  completed: { label: 'Selesai', tone: 'success' },
}

export function formatDateId(iso) {
  if (!iso) return '—'
  try {
    return new Date(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
  } catch {
    return '—'
  }
}
