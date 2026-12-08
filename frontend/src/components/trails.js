/**
 * SEVARS document-trail presets — single binding between the signature
 * DocumentTrail visual and the REAL workflow states.
 *
 * Source of truth stays in the view label maps:
 * - outgoing: FLOW_STEPS + flowActiveIndex (outgoing/labels.js)
 * - incoming: LETTER_STATUS keys (letters/labels.js)
 *
 * Nothing here invents statuses. Unknown statuses fall back to step 0,
 * mirroring flowActiveIndex behaviour.
 */
import { FLOW_STEPS, flowActiveIndex } from '@/views/outgoing/labels'

/* ---------- Surat Keluar: reuse existing flow verbatim ---------- */
export const OUTGOING_TRAIL_STEPS = FLOW_STEPS
export const outgoingTrailIndex = flowActiveIndex

/* ---------- Surat Masuk: project LETTER_STATUS onto a trail ---------- */
export const INCOMING_TRAIL_STEPS = [
  { label: 'Dicatat' },
  { label: 'Verifikasi TU' },
  { label: 'Disposisi' },
  { label: 'Diproses' },
  { label: 'Arsip' },
]

export function incomingTrailIndex(status) {
  const map = {
    registered: 0,
    verified: 1,
    disposed: 2,
    in_progress: 3,
    completed: 4,
    archived: INCOMING_TRAIL_STEPS.length,
  }
  return map[status] ?? 0
}

/* ---------- Outgoing workflow preview ---------- */
export const DOCUMENT_TRAIL_STEPS = [
  { label: 'Draf' },
  { label: 'Review' },
  { label: 'Persetujuan & TTE' },
  { label: 'Penerbitan' },
  { label: 'Arsip' },
]

/**
 * Project an outgoing-letter status onto the canonical 6-stage trail.
 * Used for overview contexts (dashboard, landing) — always derived
 * from a real letter status, never invented.
 */
export function canonicalTrailIndexForOutgoing(status) {
  return flowActiveIndex(status)
}

/**
 * Project an incoming-letter status onto the canonical 6-stage trail.
 */
export function canonicalTrailIndexForIncoming(status) {
  const map = {
    registered: 0,
    verified: 1,
    disposed: 2,
    in_progress: 2,
    completed: 4,
    archived: DOCUMENT_TRAIL_STEPS.length,
  }
  return map[status] ?? 0
}
