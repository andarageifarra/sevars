<script setup>
import { computed, ref } from 'vue'

const props = defineProps({
  /**
   * sevars — logo.png + wordmark SEVARS (identitas utama produk).
   * school — logo_11.png + nama sekolah.
   * lockup — kedua logo + wordmark SEVARS · SMKN 11 Bandung.
   */
  variant: { type: String, default: 'sevars', validator: (v) => ['sevars', 'school', 'lockup'].includes(v) },
  /** light = permukaan terang (teks navy). dark = permukaan navy/gelap (teks putih). */
  theme: { type: String, default: 'light', validator: (v) => ['light', 'dark'].includes(v) },
  /** sm | md | lg — controls mark size via brand tokens. */
  size: { type: String, default: 'md', validator: (v) => ['sm', 'md', 'lg'].includes(v) },
  /** Override wordmark title. Defaults per variant. */
  title: { type: String, default: '' },
  /** Override wordmark subtitle. Defaults per variant. Pass ' ' to hide. */
  subtitle: { type: String, default: '' },
  /** Show or hide the wordmark text (mark-only mode). */
  showText: { type: Boolean, default: true },
  /** Optional router-link destination — renders <router-link> instead of <span>. */
  to: { type: [String, Object], default: null },
})

const SEVARS_SRC = '/logo.png'
const SCHOOL_SRC = '/logo_11.png'

const sevarsOk = ref(true)
const schoolOk = ref(true)

const defaults = {
  sevars: { title: 'SEVARS', subtitle: 'Sebelas Archive System' },
  school: { title: 'SMKN 11 Bandung', subtitle: '' },
  lockup: { title: 'SEVARS', subtitle: 'SMKN 11 Bandung' },
}

const resolvedTitle = computed(() => props.title || defaults[props.variant].title)
const resolvedSubtitle = computed(() => {
  if (props.subtitle === ' ') return ''
  return props.subtitle || defaults[props.variant].subtitle
})

const showSevars = computed(() => props.variant !== 'school' && sevarsOk.value)
const showSchool = computed(() => props.variant !== 'sevars' && schoolOk.value)

const tag = computed(() => (props.to ? 'router-link' : 'span'))
</script>

<template>
  <component
    :is="tag"
    :to="to ?? undefined"
    class="sev-brandmark"
    :class="[`sev-brandmark--${variant}`, `sev-brandmark--${theme}`, `sev-brandmark--${size}`]"
  >
    <span class="sev-brandmark__marks" aria-hidden="true">
      <img
        v-if="showSevars"
        :src="SEVARS_SRC"
        alt=""
        class="sev-brandmark__img"
        draggable="false"
        @error="sevarsOk = false"
      />
      <img
        v-if="showSchool"
        :src="SCHOOL_SRC"
        alt=""
        class="sev-brandmark__img"
        draggable="false"
        @error="schoolOk = false"
      />
    </span>
    <span v-if="showText" class="sev-brandmark__text">
      <strong class="sev-brandmark__title">{{ resolvedTitle }}</strong>
      <small v-if="resolvedSubtitle" class="sev-brandmark__subtitle">{{ resolvedSubtitle }}</small>
    </span>
    <span class="sr-only">SEVARS — Sebelas Archive System · SMKN 11 Bandung</span>
  </component>
</template>

<style scoped>
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  clip-path: inset(50%);
  overflow: hidden;
  white-space: nowrap;
}

.sev-brandmark {
  display: inline-flex;
  align-items: center;
  gap: var(--space-sm);
  min-width: 0;
  color: var(--text-primary);
  line-height: var(--leading-tight);
}
a.sev-brandmark {
  text-decoration: none;
}
a.sev-brandmark:hover {
  text-decoration: none;
}

.sev-brandmark__marks {
  display: inline-flex;
  align-items: center;
  gap: var(--space-xs);
  flex-shrink: 0;
}
.sev-brandmark__img {
  display: block;
  object-fit: contain;
}
.sev-brandmark--sm .sev-brandmark__img {
  width: var(--brand-mark-sm);
  height: var(--brand-mark-sm);
}
.sev-brandmark--md .sev-brandmark__img {
  width: var(--brand-mark-md);
  height: var(--brand-mark-md);
}
.sev-brandmark--lg .sev-brandmark__img {
  width: var(--brand-mark-lg);
  height: var(--brand-mark-lg);
}
/* Lockup: school emblem slightly smaller for optical balance. */
.sev-brandmark--lockup .sev-brandmark__img + .sev-brandmark__img {
  width: calc(var(--brand-mark-md) * 0.92);
  height: calc(var(--brand-mark-md) * 0.92);
}
.sev-brandmark--lockup.sev-brandmark--sm .sev-brandmark__img + .sev-brandmark__img {
  width: calc(var(--brand-mark-sm) * 0.92);
  height: calc(var(--brand-mark-sm) * 0.92);
}
.sev-brandmark--lockup.sev-brandmark--lg .sev-brandmark__img + .sev-brandmark__img {
  width: calc(var(--brand-mark-lg) * 0.92);
  height: calc(var(--brand-mark-lg) * 0.92);
}

.sev-brandmark__text {
  display: flex;
  flex-direction: column;
  min-width: 0;
}
.sev-brandmark__title {
  font-size: var(--text-base);
  font-weight: var(--font-bold);
  letter-spacing: 0.06em;
  color: currentcolor;
  white-space: nowrap;
}
.sev-brandmark__subtitle {
  font-size: var(--text-xs);
  color: var(--text-muted);
  white-space: nowrap;
}

.sev-brandmark--dark {
  color: #fff;
}
.sev-brandmark--dark .sev-brandmark__subtitle {
  color: var(--sidebar-text-dim);
}

.sev-brandmark--sm .sev-brandmark__title {
  font-size: var(--text-sm);
}
.sev-brandmark--lg .sev-brandmark__title {
  font-size: var(--text-lg);
}
</style>
