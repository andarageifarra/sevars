<script setup>
import { computed } from 'vue'
import { Check } from 'lucide-vue-next'

const props = defineProps({
  /** Array of strings or { label, description? }. Caller derives these from real workflow state (see trails.js). */
  steps: { type: Array, default: () => [] },
  /** Index of the current stage. >= steps.length = all done. < 0 = overview (no current stage). */
  active: { type: Number, default: 0 },
  /** 'auto' = horizontal on desktop, vertical on small screens. */
  orientation: { type: String, default: 'auto', validator: (v) => ['auto', 'horizontal', 'vertical'].includes(v) },
  /** Accessible name for the ordered list. */
  label: { type: String, default: 'Alur dokumen' },
  /** Tighter spacing for dense contexts. */
  compact: { type: Boolean, default: false },
})

const normalized = computed(() =>
  (props.steps ?? []).map((step) =>
    typeof step === 'string' ? { label: step } : { label: step?.label ?? '', description: step?.description ?? '' },
  ),
)

const allDone = computed(() => props.active >= normalized.value.length)

function stateOf(i) {
  if (allDone.value || i < props.active) return 'done'
  if (i === props.active) return 'current'
  return 'todo'
}

const ariaLabel = computed(() => {
  const total = normalized.value.length
  if (!total) return props.label
  if (props.active < 0) return `${props.label}, ringkasan ${total} tahap`
  if (allDone.value) return `${props.label}, selesai, ${total} dari ${total} tahap`
  return `${props.label}, tahap ${props.active + 1} dari ${total}`
})
</script>

<template>
  <ol
    class="sev-trail"
    :class="[
      `sev-trail--${orientation}`,
      { 'sev-trail--compact': compact, 'sev-trail--all-done': allDone },
    ]"
    :aria-label="ariaLabel"
  >
    <li
      v-for="(step, i) in normalized"
      :key="`${i}-${step.label}`"
      class="sev-trail__stop"
      :class="`is-${stateOf(i)}`"
      :aria-current="stateOf(i) === 'current' ? 'step' : undefined"
    >
      <span class="sev-trail__marker" aria-hidden="true">
        <Check v-if="stateOf(i) === 'done'" />
        <span v-else>{{ String(i + 1).padStart(2, '0') }}</span>
      </span>
      <span class="sev-trail__text">
        <span class="sev-trail__label">{{ step.label }}</span>
        <span v-if="step.description" class="sev-trail__desc">{{ step.description }}</span>
        <span v-if="stateOf(i) === 'current'" class="sev-trail__now">Posisi dokumen</span>
      </span>
    </li>
  </ol>
</template>

<style scoped>
.sev-trail {
  --trail-marker-size: 2rem;
  list-style: none;
  margin: 0;
  padding: var(--space-sm) var(--space-md);
  min-width: 0;
  background: var(--paper-muted);
  border: 1px solid var(--border);
  border-left: 3px solid var(--ink);
  border-radius: var(--radius-doc);
}

/* ---------- Horizontal: document journey ledger ---------- */
.sev-trail--horizontal,
.sev-trail--auto {
  display: flex;
  align-items: flex-start;
  gap: 0;
}
.sev-trail--horizontal .sev-trail__stop,
.sev-trail--auto .sev-trail__stop {
  position: relative;
  flex: 1 1 0;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: var(--space-xs);
  padding-top: 0;
  padding-right: var(--space-sm);
}
.sev-trail--horizontal .sev-trail__stop::before,
.sev-trail--auto .sev-trail__stop::before {
  content: '';
  position: absolute;
  top: 1rem;
  left: 0;
  right: 0;
  border-top: 2px solid var(--trail-line);
}
.sev-trail--horizontal .sev-trail__stop:first-child::before,
.sev-trail--auto .sev-trail__stop:first-child::before {
  left: calc(var(--trail-marker-size) / 2);
}
.sev-trail--horizontal .sev-trail__stop:last-child,
.sev-trail--auto .sev-trail__stop:last-child {
  flex: 0 0 var(--trail-marker-size);
  padding-right: 0;
}
.sev-trail--horizontal .sev-trail__stop:last-child::before,
.sev-trail--auto .sev-trail__stop:last-child::before {
  right: calc(100% - var(--trail-marker-size) / 2);
}
.sev-trail--horizontal .sev-trail__stop.is-done::before,
.sev-trail--auto .sev-trail__stop.is-done::before {
  border-top-color: var(--trail-done);
}
.sev-trail--horizontal .sev-trail__stop.is-current::before,
.sev-trail--auto .sev-trail__stop.is-current::before {
  border-top-color: var(--accent-tick);
  border-top-style: dashed;
}

.sev-trail__marker {
  position: relative;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2rem;
  height: 2rem;
  flex-shrink: 0;
  border-radius: var(--radius-doc);
  font-size: 0.625rem;
  font-weight: var(--font-extrabold);
  font-family: var(--font-mono);
  letter-spacing: 0.04em;
  background: var(--surface);
  color: var(--text-muted);
  border: 1px solid var(--rule-strong);
  transition: background var(--transition-normal), border-color var(--transition-normal),
    color var(--transition-normal), box-shadow var(--transition-normal);
}
.sev-trail__marker svg {
  width: 0.875rem;
  height: 0.875rem;
}
.sev-trail__stop.is-done .sev-trail__marker {
  background: var(--trail-done);
  border-color: var(--trail-done);
  border-top: 2px solid var(--trail-done);
  color: #fff;
}
.sev-trail__stop.is-current .sev-trail__marker {
  background: var(--ink);
  border-color: var(--ink);
  border-top: 2px solid var(--accent-tick);
  color: var(--accent-tick);
  box-shadow: 0 0 0 4px var(--accent-soft);
}

.sev-trail__text {
  display: flex;
  flex-direction: column;
  gap: 0.125rem;
  min-width: 0;
}
.sev-trail__label {
  font-size: 0.625rem;
  font-weight: var(--font-extrabold);
  letter-spacing: var(--tracking-ultra);
  text-transform: uppercase;
  color: var(--text-muted);
  overflow-wrap: anywhere;
}
.sev-trail__stop.is-current .sev-trail__label {
  color: var(--ink);
}
.sev-trail__stop.is-done .sev-trail__label {
  color: var(--text-secondary);
}
.sev-trail__now {
  font-size: 0.625rem;
  font-weight: var(--font-bold);
  color: var(--accent-strong);
  background: var(--accent-soft);
  border: 1px solid var(--accent-border);
  border-radius: var(--radius-pill);
  padding: 0.0625rem 0.5rem;
  align-self: flex-start;
  margin-top: 0.125rem;
}
.sev-trail__desc {
  font-size: var(--text-xs);
  color: var(--text-muted);
}

/* ---------- Vertical: ledger rail ---------- */
.sev-trail--vertical {
  display: flex;
  flex-direction: column;
}
.sev-trail--vertical .sev-trail__stop {
  position: relative;
  display: flex;
  gap: var(--space-sm);
  align-items: flex-start;
  padding-bottom: var(--space-md);
}
.sev-trail--vertical .sev-trail__stop:last-child {
  padding-bottom: 0;
}
.sev-trail--vertical .sev-trail__stop::before {
  content: '';
  position: absolute;
  top: 2.25rem;
  bottom: 0.125rem;
  left: 0.9375rem;
  border-left: 2px solid var(--trail-line);
}
.sev-trail--vertical .sev-trail__stop:last-child::before {
  display: none;
}
.sev-trail--vertical .sev-trail__stop.is-done::before {
  border-left-color: var(--trail-done);
}
.sev-trail--vertical .sev-trail__text {
  padding-top: 0.0625rem;
}

/* ---------- Compact ---------- */
.sev-trail--compact {
  --trail-marker-size: 1.35rem;
  padding: 0.45rem 0.75rem;
}
.sev-trail--compact .sev-trail__marker { width: 1.35rem; height: 1.35rem; border-radius: 50%; font-size: 0.55rem; }
.sev-trail--compact .sev-trail__stop::before { top: 0.675rem; border-top-width: 1px; }
.sev-trail--compact .sev-trail__label { font-size: 0.58rem; letter-spacing: 0.08em; }
.sev-trail--compact .sev-trail__now { display: none; }
.sev-trail--compact .sev-trail__label { overflow-wrap: normal; }
.sev-trail--compact .sev-trail__stop {
  gap: var(--space-2xs);
}
.sev-trail--compact:not(.sev-trail--vertical) .sev-trail__stop:last-child {
  flex: 0 1 3.75rem;
  min-width: 3.75rem;
}
.sev-trail--compact:not(.sev-trail--vertical) .sev-trail__stop:last-child .sev-trail__label {
  white-space: nowrap;
}
.sev-trail--compact.sev-trail--vertical .sev-trail__stop {
  padding-bottom: var(--space-sm);
}
.sev-trail--compact .sev-trail__desc {
  display: none;
}

/* ---------- Auto: stay horizontal with scroll on small screens ---------- */
@media (max-width: 767px) {
  .sev-trail--auto,
  .sev-trail--horizontal,
  .sev-trail--compact:not(.sev-trail--vertical) {
    flex-direction: row;
    overflow-x: auto;
    padding: var(--space-sm);
    overscroll-behavior-x: contain;
    scrollbar-width: thin;
  }
  .sev-trail--auto .sev-trail__stop,
  .sev-trail--horizontal .sev-trail__stop,
  .sev-trail--compact:not(.sev-trail--vertical) .sev-trail__stop {
    flex: 0 0 auto;
    min-width: 6.5rem;
    padding-right: var(--space-xs);
  }
  .sev-trail--auto .sev-trail__label,
  .sev-trail--horizontal .sev-trail__label,
  .sev-trail--compact:not(.sev-trail--vertical) .sev-trail__label {
    white-space: normal;
  }
  .sev-trail--auto .sev-trail__now,
  .sev-trail--horizontal .sev-trail__now,
  .sev-trail--compact:not(.sev-trail--vertical) .sev-trail__now {
    display: none;
  }
}
</style>
