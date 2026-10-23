<script setup>
import {
  Archive,
  ArrowRight,
  BadgeCheck,
  Eye,
  FileText,
  Inbox,
  Mail,
  PenTool,
  RefreshCw,
  Send,
  Stamp,
} from 'lucide-vue-next'
import { computed, onMounted, onUnmounted, ref, watch, nextTick } from 'vue'
import AppButton from '@/components/AppButton.vue'
import BrandMark from '@/components/BrandMark.vue'
import { FLOW_STEPS } from '@/views/outgoing/labels'

// ============================================================
// DATA ALUR SURAT
// ============================================================

const incomingIcons = [Inbox, Send, RefreshCw, Archive]
const outgoingIcons = [
  FileText,
  Eye,
  BadgeCheck,
  PenTool,
  Stamp,
  Archive,
]

const flows = {
  incoming: [
    {
      label: 'Dicatat',
      title: 'Surat datang, langsung tercatat.',
      description:
        'Nomor agenda dan informasi surat tersimpan rapi sejak pertama diterima.',
    },
    {
      label: 'Disposisi',
      title: 'Arahan sampai ke orang yang tepat.',
      description:
        'Surat diteruskan kepada penerima dengan instruksi dan tenggat yang jelas.',
    },
    {
      label: 'Diproses',
      title: 'Tindak lanjut tetap terpantau.',
      description:
        'Status dan perkembangan surat mudah dipantau oleh staf dan pimpinan.',
    },
    {
      label: 'Arsip',
      title: 'Selesai diproses, mudah ditemukan.',
      description:
        'Surat tersimpan bersama metadata dan jadwal retensinya.',
    },
  ].map((step, index) => ({
    ...step,
    icon: incomingIcons[index] ?? Inbox,
  })),

  outgoing: FLOW_STEPS.map((step, index) => ({
    label: step.label,
    icon: outgoingIcons[index] ?? FileText,

    title: [
      'Mulai dari draf yang tertata.',
      'Periksa naskah sebelum diajukan.',
      'Pimpinan memberi keputusan.',
      'Tanda tangan mengikuti alurnya.',
      'Nomor resmi, dokumen siap edar.',
      'Riwayat surat tetap terlacak.',
    ][index],

    description: [
      'Susun surat dari template sekolah atau mulai dari dokumen kosong.',
      'Draf ditelaah agar isi dan kelengkapannya siap untuk persetujuan.',
      'Surat yang disetujui melanjutkan proses; koreksi kembali ke staf.',
      'Penandatanganan berurutan atau paralel, sesuai kebutuhan surat.',
      'Surat diterbitkan dan dokumen finalnya tersimpan.',
      'Dokumen final masuk ke arsip untuk pencarian dan retensi.',
    ][index],
  })),
}

// ============================================================
// KONFIGURASI ANIMASI
// ============================================================

const AUTOPLAY_MS = 3600
const ORBIT_DURATION = 1000
const INTRO_DURATION = 850

// ============================================================
// STATE
// ============================================================

const selectedFlow = ref('incoming')
const activeStep = ref(0)
const windowWidth = ref(1024)

const rootEl = ref(null)
const orbitRoot = ref(null)

const revealed = ref(false)
const uiIn = ref(false)
const textIn = ref(false)
const ready = ref(false)

const reducedMotion = ref(false)
const hoverPaused = ref(false)
const tabHidden = ref(false)
const progressKey = ref(0)

const playing = computed(() => {
  return (
    ready.value &&
    !reducedMotion.value &&
    !hoverPaused.value &&
    !tabHidden.value
  )
})

// ============================================================
// ANIMATION STATE
// ============================================================

let orbitFrame = 0
let orbitStarted = false

const orbitAngles = new Map()
let orbitElements = new Map()

let autoTimer = 0
const timers = []

const later = (ms, fn) => {
  const id = window.setTimeout(fn, ms)
  timers.push(id)
  return id
}

// ============================================================
// COMPUTED
// ============================================================

const currentSteps = computed(() => {
  return flows[selectedFlow.value]
})

const currentStep = computed(() => {
  return currentSteps.value[activeStep.value]
})

const alternateFlow = computed(() => {
  return selectedFlow.value === 'incoming' ? 'outgoing' : 'incoming'
})

const alternateFlowLabel = computed(() => {
  return alternateFlow.value === 'incoming' ? 'Surat Masuk' : 'Surat Keluar'
})

const stepKey = computed(() => {
  return `${selectedFlow.value}-${activeStep.value}`
})

const stepCounter = computed(() => {
  return `${String(activeStep.value + 1).padStart(2, '0')} / ${String(
    currentSteps.value.length,
  ).padStart(2, '0')}`
})

// ============================================================
// TITLE ANIMATION DATA
// ============================================================

// ============================================================
// NAVIGASI
// ============================================================

function selectFlow(flow) {
  if (selectedFlow.value === flow) return

  selectedFlow.value = flow
  activeStep.value = 0
  orbitAngles.clear()
}

function setStep(index) {
  const total = currentSteps.value.length
  if (!total) return
  activeStep.value = ((index % total) + total) % total
}

let suppressClick = false

function goTo(index) {
  if (suppressClick) {
    suppressClick = false
    return
  }

  if (!ready.value) return
  if (index === activeStep.value) return

  setStep(index)
}

function goBy(delta) {
  if (!ready.value) return
  setStep(activeStep.value + delta)
}

// ============================================================
// ORBIT GEOMETRY (DIPERBAIKI AGAR TIDAK MENUMPUK & RAPAT)
// ============================================================

function targetAngle(index) {
  const total = currentSteps.value.length
  if (total <= 1) return Math.PI / 2

  // Perlebar penyebaran sudut berdasarkan jumlah item agar tidak berdesakan
  const spreadFactor = total > 4 ? 0.78 : total === 4 ? 0.55 : 0.95
  const angleStep = (Math.PI * spreadFactor) / (total - 1)

  const half = Math.floor(total / 2)
  const relativeIndex = (index - activeStep.value + total) % total
  const offset = relativeIndex > half ? relativeIndex - total : relativeIndex

  // Pusat busur disesuaikan agar pas di tengah layar melingkari mailbox
  return (Math.PI / 2) + (offset * angleStep)
}

// ============================================================
// RENDER POSISI KARTU
// ============================================================

function placeCard(card, angle) {
  if (!card || !orbitRoot.value) return

  const compact = windowWidth.value <= 767

  // Radius diperbesar agar jarak antar kartu lebih renggang dan tidak menumpuk
  const radiusX = Math.min(
    windowWidth.value * (compact ? 0.38 : 0.35),
    compact ? 190 : 440,
  )

  const radiusY = Math.min(
    orbitRoot.value.clientHeight * (compact ? 0.16 : 0.13),
    compact ? 105 : 130,
  )

  const x = -Math.cos(angle) * radiusX
  const y = -Math.sin(angle) * radiusY

  const depth = Math.sin(angle)
  const tilt = -Math.cos(angle) * (compact ? 6 : 8)
  const scale = 0.86 + depth * 0.14

  card.style.transform = `
    translate3d(${x}px, ${y}px, 0)
    translate(-50%, -50%)
    rotate(${tilt}deg)
    scale(${scale})
  `

  card.style.opacity = '1'
  card.style.zIndex = Math.round((depth + 1) * 100).toString()
}

// ============================================================
// STOP ANIMASI LAMA
// ============================================================

function cancelOrbitAnimation() {
  if (orbitFrame) {
    window.cancelAnimationFrame(orbitFrame)
    orbitFrame = 0
  }
}

// ============================================================
// ANIMASI ORBIT
// ============================================================

function animateOrbit({ intro = false } = {}) {
  const cards = orbitRoot.value?.querySelectorAll(
    '[data-stage-index]',
  )

  if (!cards?.length) return

  orbitStarted = true
  cancelOrbitAnimation()

  const targets = Array.from(cards).map((card) => {
    const index = Number(card.dataset.stageIndex)
    const to = targetAngle(index)
    let from = intro
      ? Math.PI / 2 + (to - Math.PI / 2) * 0.65
      : orbitAngles.has(index)
        ? orbitAngles.get(index)
        : to

    if (!intro) {
      if (to - from > Math.PI) from += Math.PI * 2
      if (from - to > Math.PI) from -= Math.PI * 2
    }

    return {
      card,
      index,
      from,
      to,
    }
  })

  orbitElements = new Map(
    targets.map(({ index, card }) => [
      index,
      card,
    ]),
  )

  const duration = intro
    ? INTRO_DURATION
    : ORBIT_DURATION

  let startedAt = null

  const frame = (now) => {
    if (!startedAt) startedAt = now
    
    const elapsed = Math.max(0, now - startedAt)
    const rawProgress = Math.min(elapsed / duration, 1)

    const progress = rawProgress < 0.5 
      ? 4 * rawProgress * rawProgress * rawProgress 
      : 1 - Math.pow(-2 * rawProgress + 2, 3) / 2

    targets.forEach(({ card, index, from, to }) => {
      const angle = from + (to - from) * progress
      placeCard(card, angle)
      orbitAngles.set(index, angle)
    })

    if (rawProgress < 1) {
      orbitFrame = window.requestAnimationFrame(frame)
    } else {
      orbitFrame = 0
      targets.forEach(({ card, index, to }) => {
        placeCard(card, to)
        orbitAngles.set(index, to)
      })
    }
  }

  orbitFrame = window.requestAnimationFrame(frame)
}

// ============================================================
// POINTER / SWIPE / PARALLAX
// ============================================================

let dragStartX = 0
let dragging = false

function onPointerDown(event) {
  dragStartX = event.clientX
  dragging = true
  suppressClick = false
}

function onPointerUp(event) {
  if (!dragging) return
  dragging = false

  const delta = event.clientX - dragStartX

  if (Math.abs(delta) > 48) {
    suppressClick = true
    goBy(delta < 0 ? 1 : -1)
  }
}

function onPointerMove(event) {
  if (
    event.pointerType !== 'mouse' ||
    reducedMotion.value ||
    !rootEl.value
  ) {
    return
  }

  const nx = (event.clientX / window.innerWidth - 0.5) * 2
  const ny = (event.clientY / window.innerHeight - 0.5) * 2

  rootEl.value.style.setProperty('--px', nx.toFixed(3))
  rootEl.value.style.setProperty('--py', ny.toFixed(3))
}

function onPointerLeave() {
  dragging = false
  rootEl.value?.style.setProperty('--px', '0')
  rootEl.value?.style.setProperty('--py', '0')
}

// ============================================================
// KEYBOARD & VISIBILITY & RESIZE
// ============================================================

function onKeydown(event) {
  if (
    event.target?.closest?.(
      'input, textarea, select, [contenteditable]',
    )
  ) {
    return
  }

  if (event.key === 'ArrowRight') {
    goBy(1)
  } else if (event.key === 'ArrowLeft') {
    goBy(-1)
  }
}

function onVisibility() {
  tabHidden.value = document.hidden
}

function updateWidth() {
  windowWidth.value = window.innerWidth
}

// ============================================================
// LIFECYCLE
// ============================================================

onMounted(() => {
  reducedMotion.value =
    window.matchMedia(
      '(prefers-reduced-motion: reduce)',
    ).matches

  updateWidth()

  window.addEventListener('resize', updateWidth)
  window.addEventListener('keydown', onKeydown)
  document.addEventListener('visibilitychange', onVisibility)

  window.requestAnimationFrame(() => {
    revealed.value = true
  })

  later(120, () => {
    uiIn.value = true
  })

  later(260, () => {
    textIn.value = true

    nextTick(() => {
      animateOrbit({
        intro: true,
      })
    })
  })

  later(1150, () => {
    ready.value = true
  })
})

onUnmounted(() => {
  window.removeEventListener('resize', updateWidth)
  window.removeEventListener('keydown', onKeydown)
  document.removeEventListener('visibilitychange', onVisibility)

  timers.forEach((id) => window.clearTimeout(id))
  window.clearTimeout(autoTimer)
  cancelOrbitAnimation()
})

watch(
  [activeStep, selectedFlow],
  async () => {
    if (!orbitStarted) return
    await nextTick()
    animateOrbit({ intro: false })
  },
  { flush: 'post' },
)

watch(
  windowWidth,
  () => {
    if (!orbitStarted) return
    for (const [index, card] of orbitElements) {
      const angle = orbitAngles.get(index)
      if (angle !== undefined) {
        placeCard(card, angle)
      }
    }
  },
  { flush: 'post' },
)

watch(
  [playing, activeStep, selectedFlow],
  () => {
    window.clearTimeout(autoTimer)
    if (!playing.value) return

    progressKey.value += 1

    autoTimer = window.setTimeout(() => {
      setStep(activeStep.value + 1)
    }, AUTOPLAY_MS)
  },
)
</script>

<template>
  <div
    ref="rootEl"
    class="sev-landing"
    :class="{
      'is-revealed': revealed,
      'is-ui-in': uiIn,
      'is-text-in': textIn,
      'is-ready': ready,
    }"
  >
    <header class="sev-lnav">
      <div class="sev-lnav__inner">
        <BrandMark
          variant="sevars"
          size="sm"
          to="/"
        />

        <div class="sev-lnav__cta">
          <AppButton
            variant="primary"
            to="/login"
            size="sm"
          >
            Masuk
          </AppButton>
        </div>
      </div>
    </header>

    <main id="main-content">
      <section
        class="sev-hero"
        aria-labelledby="hero-title"
      >
        <div
          class="sev-hero__inner"
          @pointerdown="onPointerDown"
          @pointerup="onPointerUp"
          @pointercancel="dragging = false"
          @pointermove="onPointerMove"
          @pointerleave="onPointerLeave"
        >
          <div
            class="sev-hero__backdrop"
            aria-hidden="true"
          >
            <img
              src="/11.jpeg"
              alt=""
              class="sev-hero__photo"
              fetchpriority="high"
              draggable="false"
            />
          </div>

          <!-- TOP NAV -->
          <div class="sev-frame-top">
            <div
              class="sev-flow-switch"
              role="group"
              aria-label="Jenis surat"
            >
              <button
                type="button"
                :aria-pressed="(selectedFlow === 'incoming').toString()"
                @click="selectFlow('incoming')"
              >
                Surat masuk
              </button>

              <button
                type="button"
                :aria-pressed="(selectedFlow === 'outgoing').toString()"
                @click="selectFlow('outgoing')"
              >
                Surat keluar
              </button>
            </div>
          </div>

          <button
            class="sev-mobile-flow"
            type="button"
            @click="selectFlow(alternateFlow)"
          >
            {{ alternateFlowLabel }}
          </button>

          <!-- VISUAL CAROUSEL -->
          <div
            class="sev-hero__visual"
            :class="`is-stage-${activeStep}`"
          >
            <!-- MAILBOX -->
            <div class="sev-mailbox-container">
              <div
                class="sev-mailbox"
                aria-hidden="true"
              >
                <div
                  :key="`flag-${stepKey}`"
                  class="sev-mailbox__flag"
                >
                  <span />
                </div>

                <div
                  :key="`body-${stepKey}`"
                  class="sev-mailbox__body"
                >
                  <div class="sev-mailbox__letter">
                    <span />
                    <span />
                    <span />
                    <b>
                      {{ currentStep.label }}
                    </b>
                  </div>

                  <div class="sev-mailbox__slot" />

                  <div class="sev-mailbox__seal">
                    <component
                      :is="currentStep.icon"
                    />
                  </div>
                </div>

                <div class="sev-mailbox__post" />
                <div class="sev-mailbox__foot" />
              </div>
            </div>

            <!-- ORBIT -->
            <div
              ref="orbitRoot"
              class="sev-orbit"
              role="group"
              aria-label="Tahap proses surat"
              @pointerenter="hoverPaused = true"
              @pointerleave="hoverPaused = false"
              @focusin="hoverPaused = true"
              @focusout="hoverPaused = false"
            >
              <button
                v-for="(step, index) in currentSteps"
                :key="`${selectedFlow}-${step.label}`"
                type="button"
                class="sev-orbit-card"
                :class="{
                  'is-active': index === activeStep,
                }"
                :data-stage-index="index"
                :aria-current="index === activeStep ? 'step' : undefined"
                @click="goTo(index)"
              >
                <span class="sev-orbit-card__content">
                  <span class="sev-orbit-card__icon">
                    <component
                      :is="step.icon"
                      aria-hidden="true"
                    />
                  </span>

                  <span class="sev-orbit-card__step">
                    {{ String(index + 1).padStart(2, '0') }}
                  </span>

                  <strong>
                    {{ step.label }}
                  </strong>

                  <span class="sev-orbit-card__rule" />
                </span>
              </button>
            </div>
          </div>

          <!-- CAPTION -->
          <div class="sev-stage-caption">
            <span class="sev-stage-caption__eyebrow">
              {{
                selectedFlow === 'incoming'
                  ? 'PERJALANAN SURAT MASUK'
                  : 'PERJALANAN SURAT KELUAR'
              }}

              <i />

              <span
                :key="stepCounter"
                class="sev-stage-caption__counter"
              >
                {{ stepCounter }}
              </span>
            </span>

            <div
              :key="stepKey"
              class="sev-stage-caption__copy"
            >
              <h1
                id="hero-title"
                class="sev-title"
                :aria-label="currentStep.title"
              >
                {{ currentStep.title }}
              </h1>

              <p>
                {{ currentStep.description }}
              </p>
            </div>
          </div>

          <!-- PROGRESS -->
          <div
            class="sev-progress"
            role="group"
            aria-label="Pilih tahap"
          >
            <button
              v-for="(step, index) in currentSteps"
              :key="`${selectedFlow}-dot-${index}`"
              type="button"
              :aria-label="`Tahap ${index + 1}: ${step.label}`"
              :aria-current="index === activeStep ? 'step' : undefined"
              @click="goTo(index)"
            >
              <span
                class="sev-progress__bar"
                :class="{ 'is-active': index === activeStep }"
              >
                <i
                  v-if="index === activeStep"
                  :key="progressKey"
                  class="sev-progress__fill"
                  :class="{
                    'is-running': ready && !reducedMotion,
                    'is-paused': !playing,
                  }"
                  :style="{ animationDuration: `${AUTOPLAY_MS}ms` }"
                />
              </span>
            </button>
          </div>

          <AppButton
            class="sev-frame-cta"
            variant="secondary"
            to="/login"
            size="sm"
          >
            Masuk ke SEVARS
            <ArrowRight aria-hidden="true" />
          </AppButton>
        </div>
      </section>
    </main>

    <!-- FOOTER -->
    <footer class="sev-footer">
      <div class="sev-wrap sev-footer__inner">
        <div class="sev-footer__heading">
          <span class="sev-footer__eyebrow">
            Ada pertanyaan?
          </span>
          <h2>Hubungi tim SEVARS</h2>
        </div>

        <div class="sev-footer__contacts">
          <a href="mailto:andarageifarra@gmail.com">
            <Mail />
            <span>andarageifarra@gmail.com</span>
          </a>
        </div>

        <div class="sev-footer__brand">
          <BrandMark
            variant="sevars"
            size="sm"
          />
        </div>
      </div>
    </footer>
  </div>
</template>

<style scoped>
.sev-landing {
  --px: 0;
  --py: 0;
  min-height: 100vh;
  overflow-x: hidden;
  background: #fff;
  color: var(--text-primary);
}

.sev-wrap {
  width: min(1200px, calc(100% - 3rem));
  margin: 0 auto;
}

.sev-lnav {
  position: absolute;
  inset: 0 0 auto;
  z-index: 60;
  height: 4.5rem;
  background: linear-gradient(180deg, rgb(9 27 49 / 0.42), transparent);
  border: 0;
  opacity: 0;
  pointer-events: none;
}

.sev-lnav__inner {
  width: min(1200px, calc(100% - 3rem));
  height: 100%;
  margin: 0 auto;
  display: flex;
  align-items: center;
  gap: 1.25rem;
  pointer-events: none;
}

.sev-lnav__inner > * {
  pointer-events: auto;
}

.sev-lnav :deep(.sev-brandmark) {
  padding: 0.4rem 0.7rem 0.4rem 0.45rem;
  border: 1px solid rgb(255 255 255 / 0.2);
  border-radius: 0.75rem;
  background: rgb(12 30 48 / 0.58);
  color: #fff;
  box-shadow: 0 2px 12px rgb(8 20 34 / 0.18);
  backdrop-filter: blur(8px);
}

.sev-lnav :deep(.sev-brandmark__title),
.sev-lnav :deep(.sev-brandmark__subtitle) {
  color: #fff;
  text-shadow: 0 1px 3px rgb(0 0 0 / 0.35);
}

.sev-lnav__cta {
  margin-left: auto;
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.sev-hero {
  position: relative;
  min-height: 100svh;
  overflow: hidden;
  background: #132f54;
  color: #fff;
}

.sev-hero__inner {
  position: relative;
  display: flex;
  flex-direction: column;
  width: 100%;
  height: 100svh;
  margin: 0;
  padding: 0;
  touch-action: pan-y;
  user-select: none;
  -webkit-user-select: none;
  cursor: grab;
}

.sev-hero__inner:active {
  cursor: grabbing;
}

.sev-hero__backdrop {
  position: absolute;
  inset: 0;
  z-index: 0;
  opacity: 0;
  transform: scale(1.05);
  transition:
    opacity 0.65s ease,
    transform 2.2s cubic-bezier(0.22, 1, 0.36, 1);
}

.is-revealed .sev-hero__backdrop {
  opacity: 1;
  transform: scale(1);
}

.sev-hero__backdrop::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(
    180deg,
    rgb(12 31 56 / 0.48) 0%,
    rgb(14 37 66 / 0.25) 35%,
    rgb(10 27 50 / 0.85) 100%
  );
}

.sev-hero__photo {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center center;
  transform: translate3d(
      calc(var(--px) * -14px),
      calc(var(--py) * -10px),
      0
    )
    scale(1.06);
  transition: transform 0.8s cubic-bezier(0.22, 1, 0.36, 1);
}

.sev-frame-top {
  position: absolute;
  z-index: 50;
  inset: 1.25rem 1.5rem auto;
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: center;
  gap: 1rem;
  width: calc(100% - 3rem);
  opacity: 0;
}

.sev-mobile-flow {
  display: none;
}

.sev-flow-switch {
  grid-column: 2;
  display: flex;
  justify-self: center;
  gap: 0.2rem;
  padding: 0.25rem;
  border: 1px solid rgb(255 255 255 / 0.18);
  border-radius: 0.85rem;
  background: rgb(13 32 57 / 0.45);
  backdrop-filter: blur(12px);
}

.sev-flow-switch button {
  min-height: 2.2rem;
  padding: 0 0.9rem;
  border: 0;
  border-radius: 0.6rem;
  background: transparent;
  color: #d6e2f1;
  font-size: 0.72rem;
  font-weight: 650;
  cursor: pointer;
  transition: all 0.2s ease;
}

.sev-flow-switch button:hover {
  color: #fff;
}

.sev-flow-switch button[aria-pressed='true'] {
  background: #f7f9fc;
  color: #1b3f6e;
  box-shadow: 0 2px 8px rgb(8 24 44 / 0.18);
}

.sev-hero__visual {
  position: absolute;
  inset: 0;
  z-index: 10;
}

.sev-orbit {
  position: absolute;
  inset: 0;
  z-index: 1;
  pointer-events: none;
  translate: calc(var(--px) * -8px) calc(var(--py) * -5px);
  transition: translate 0.6s ease-out;
}

.sev-orbit-card {
  position: absolute;
  top: 52%;
  left: 50%;
  display: flex;
  width: clamp(10rem, 12vw, 12rem);
  min-height: clamp(12rem, 16vw, 14rem);
  align-items: center;
  flex-direction: column;
  justify-content: center;
  gap: 0.6rem;
  padding: 1rem 0.8rem;
  border-radius: 1.5rem;
  background: rgba(255, 255, 255, 0.95);
  backdrop-filter: blur(10px);
  border: 1px solid rgba(255, 255, 255, 0.6);
  color: #253d5b;
  cursor: pointer;
  pointer-events: auto;
  transform-origin: center center;
  will-change: transform;
  opacity: 0;
  box-shadow: 0 10px 28px rgba(5, 20, 40, 0.18);
  transition: opacity 0.65s ease, box-shadow 0.3s ease, background 0.3s ease;
}

.sev-orbit-card:hover {
  background: #fff;
  box-shadow: 0 18px 40px rgba(5, 20, 40, 0.32);
}

.sev-orbit-card:focus-visible {
  outline: 3px solid #a9c8f2;
  outline-offset: 3px;
}

.sev-orbit-card.is-active {
  background: #fff;
  border: 2px solid #fff;
  box-shadow: 0 20px 45px rgba(5, 20, 40, 0.4), 0 0 0 5px rgba(255, 255, 255, 0.15);
}

.sev-orbit-card__content {
  display: flex;
  width: 100%;
  height: 100%;
  align-items: center;
  flex-direction: column;
  justify-content: center;
  gap: 0.6rem;
}

.sev-orbit-card__icon {
  display: grid;
  width: 3rem;
  height: 3rem;
  place-items: center;
  border-radius: 0.9rem;
  background: #e4edf9;
  color: #2d5e9c;
  transition: transform 0.45s cubic-bezier(0.34, 1.56, 0.64, 1), background 0.3s ease;
}

.sev-orbit-card__icon svg {
  width: 1.35rem;
  height: 1.35rem;
}

.sev-orbit-card:hover .sev-orbit-card__icon {
  transform: translateY(-4px) rotate(-7deg) scale(1.1);
  background: #d4e4f8;
}

.sev-orbit-card.is-active .sev-orbit-card__icon {
  animation: iconPulse 2.6s ease-in-out infinite;
  background: #d4e4f8;
}

.sev-orbit-card__step {
  color: #8290a1;
  font-family: monospace;
  font-size: 0.68rem;
  font-weight: 700;
  letter-spacing: 0.09em;
}

.sev-orbit-card strong {
  color: #172b48;
  font-size: 0.95rem;
  font-weight: 700;
  text-align: center;
}

.sev-orbit-card__rule {
  width: 1.8rem;
  height: 2px;
  border-radius: 99px;
  background: #83a5d1;
  transition: width 0.5s cubic-bezier(0.22, 1, 0.36, 1), background 0.3s ease;
}

.sev-orbit-card:hover .sev-orbit-card__rule {
  width: 2.6rem;
}

.sev-orbit-card.is-active .sev-orbit-card__rule {
  width: 3.2rem;
  background: #2d5e9c;
}

.sev-mailbox-container {
  position: absolute;
  z-index: 2;
  inset: 0;
  display: flex;
  justify-content: center;
  align-items: center;
  pointer-events: none;
  background: transparent;
  opacity: 0;
  transform: translateY(3rem) scale(0.94);
  translate: calc(var(--px) * 10px) calc(var(--py) * 6px);
  transition: opacity 0.8s 0.2s ease, transform 0.9s 0.2s cubic-bezier(0.22, 1, 0.36, 1), translate 0.6s ease-out;
}

.is-revealed .sev-mailbox-container {
  opacity: 1;
  transform: none;
}

.sev-mailbox {
  position: absolute;
  top: 43%;
  width: clamp(15rem, 24vw, 20rem);
  height: clamp(23rem, 38vw, 30rem);
  transform: translateY(-50%);
}

.sev-mailbox__body {
  position: absolute;
  top: 15%;
  left: 5%;
  width: 90%;
  height: 50%;
  border: 1px solid #c7d8ee;
  border-radius: 48% 48% 16% 16% / 28% 28% 13% 13%;
  background: linear-gradient(142deg, #fdfefe, #eaf2fc 60%, #d4e2f4);
  box-shadow: inset -1rem -1rem 2rem rgb(36 87 166 / 0.08);
  transform-origin: 50% 100%;
}

.sev-mailbox__body::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 35%;
  border: 1px solid #4778b3;
  border-radius: 50% 50% 0 0 / 80% 80% 0 0;
  background: linear-gradient(135deg, #6792c7, #24558f 76%);
}

.sev-mailbox__slot {
  position: absolute;
  z-index: 2;
  left: 24%;
  right: 24%;
  top: 41%;
  height: 0.65rem;
  border: 2px solid #aebfd7;
  border-radius: 999px;
  background: #1c3658;
}

.sev-mailbox__letter {
  position: absolute;
  z-index: 3;
  top: 12%;
  left: 25%;
  width: 50%;
  height: 46%;
  padding: 0.8rem 0.6rem;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.4rem;
  border: 1px solid #d9e2ee;
  border-radius: 0.5rem;
  background: #fff;
  transform: translateY(2rem) rotate(-4deg);
  animation: letterIn 0.95s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.sev-mailbox__letter span {
  display: block;
  width: 100%;
  height: 0.15rem;
  border-radius: 9px;
  background: #dae4f1;
}

.sev-mailbox__letter b {
  position: absolute;
  top: 0.3rem;
  left: 50%;
  z-index: 5;
  margin: 0;
  padding: 0.12rem 0.38rem;
  border-radius: 999px;
  background: #fff;
  transform: translateX(-50%);
  white-space: nowrap;
  color: #203c60;
  font-size: 0.58rem;
  font-weight: 800;
  line-height: 1.2;
}

.sev-mailbox__seal {
  position: absolute;
  z-index: 5;
  left: 50%;
  bottom: 9%;
  display: grid;
  width: 2.8rem;
  height: 2.8rem;
  place-items: center;
  transform: translateX(-50%);
  border-radius: 50%;
  background: linear-gradient(145deg, #4179ba, #1b4b86);
  color: white;
}

.sev-mailbox__seal svg {
  width: 1.2rem;
  height: 1.2rem;
  animation: sealPop 0.7s 0.15s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}

.sev-mailbox__post {
  position: absolute;
  z-index: -1;
  top: 60%;
  bottom: 0;
  left: 45%;
  width: 10%;
  background: linear-gradient(90deg, #b8cde7, #fff 48%, #c6d7eb);
}

.sev-mailbox__foot {
  position: absolute;
  z-index: 2;
  left: 30%;
  bottom: 0;
  width: 40%;
  height: 1rem;
  border-radius: 50%;
  background: linear-gradient(180deg, #fff, #c4d6ee);
}

.sev-mailbox__flag {
  position: absolute;
  z-index: 4;
  right: 3%;
  top: 26%;
  width: 0.3rem;
  height: 3.4rem;
  border-radius: 99px;
  background: #b8cde7;
  transform-origin: 50% 100%;
  animation: flagWave 1s cubic-bezier(0.22, 1, 0.36, 1);
}

.sev-mailbox__flag span {
  position: absolute;
  top: 0.1rem;
  left: 0.25rem;
  width: 1.5rem;
  height: 0.95rem;
  border-radius: 0.2rem 0.55rem 0.55rem 0.2rem;
  background: #e5533d;
}

.sev-stage-caption {
  position: absolute;
  z-index: 20;
  right: 1.5rem;
  bottom: 5rem;
  left: 1.5rem;
  display: flex;
  align-items: center;
  flex-direction: column;
  text-align: center;
  pointer-events: none;
}

.sev-stage-caption::before {
  content: '';
  position: absolute;
  z-index: -1;
  inset: -1.25rem -2rem -1rem;
  background: linear-gradient(180deg, transparent, rgb(8 19 31 / 0.62) 22%, rgb(8 19 31 / 0.72) 78%, transparent);
  filter: blur(10px);
}

.sev-stage-caption__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 0.55rem;
  color: #a9c8f2;
  font-size: 0.65rem;
  font-weight: 750;
  letter-spacing: 0.14em;
  text-shadow: 0 1px 5px rgb(0 0 0 / 0.9);
  opacity: 0;
}

.is-text-in .sev-stage-caption__eyebrow {
  animation: fadeUp 0.7s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.sev-stage-caption__eyebrow i {
  width: 0.27rem;
  height: 0.27rem;
  border-radius: 50%;
  background: #a9c8f2;
}

.sev-stage-caption__counter {
  display: inline-block;
  animation: fadeUp 0.5s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.sev-stage-caption__copy {
  display: flex;
  width: min(100%, 48rem);
  height: 8.5rem;
  align-items: center;
  flex-direction: column;
  justify-content: center;
  overflow: hidden;
}

.sev-stage-caption__copy h1 {
  margin: 0;
  opacity: 0;
  transform: translateY(0.55rem);
  color: #fff;
  font-family: Georgia, serif;
  font-size: clamp(2rem, 4vw, 3.2rem);
  font-weight: 600;
  letter-spacing: -0.04em;
  line-height: 1.1;
  text-shadow: 0 2px 4px rgb(0 0 0 / 0.95), 0 5px 18px rgb(0 0 0 / 0.9);
}

.is-text-in .sev-stage-caption__copy h1 {
  animation: fadeUp 0.65s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.sev-stage-caption__copy p {
  margin: 0.6rem 0 0;
  color: #e5edf8;
  font-weight: 550;
  font-size: 0.9rem;
  line-height: 1.5;
  text-shadow: 0 1px 3px rgb(0 0 0 / 0.95), 0 3px 10px rgb(0 0 0 / 0.9);
  opacity: 0;
}

.is-text-in .sev-stage-caption__copy p {
  animation: fadeUp 0.55s 0.16s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.sev-progress {
  position: absolute;
  z-index: 50;
  left: 1.5rem;
  bottom: 1.85rem;
  display: flex;
  align-items: center;
  opacity: 0;
}

.is-ui-in .sev-progress {
  animation: uiFade 0.8s 0.4s ease both;
}

.sev-progress button {
  padding: 0.6rem 0.2rem;
  border: 0;
  background: none;
  cursor: pointer;
}

.sev-progress__bar {
  position: relative;
  display: block;
  width: 0.45rem;
  height: 0.3rem;
  overflow: hidden;
  border-radius: 99px;
  background: rgb(255 255 255 / 0.35);
  transition: width 0.55s cubic-bezier(0.22, 1, 0.36, 1), background 0.3s ease;
}

.sev-progress button:hover .sev-progress__bar {
  background: rgb(255 255 255 / 0.6);
}

.sev-progress__bar.is-active {
  width: 2.4rem;
}

.sev-progress__fill {
  position: absolute;
  inset: 0;
  border-radius: inherit;
  background: #fff;
  transform-origin: left center;
}

.sev-progress__fill.is-running {
  transform: scaleX(0);
  animation: progressFill linear forwards;
}

.sev-progress__fill.is-paused {
  animation-play-state: paused;
}

.sev-frame-cta {
  position: absolute;
  z-index: 50;
  right: 1.5rem;
  bottom: 1.5rem;
  pointer-events: auto;
  background: rgba(255, 255, 255, 0.1);
  border-color: rgba(255, 255, 255, 0.4);
  color: #fff;
  backdrop-filter: blur(8px);
  opacity: 0;
}

.sev-frame-cta.sev-btn--secondary {
  border: 1px solid rgb(255 255 255 / 0.82);
  background: #fff;
  color: #174fa8;
  box-shadow: 0 4px 16px rgb(8 20 34 / 0.28);
  font-weight: 750;
}

.sev-frame-cta.sev-btn--secondary:hover {
  border-color: #fff;
  background: #f1f6fc;
  color: #123d7c;
}

.is-ui-in .sev-lnav {
  animation: uiDown 0.8s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.is-ui-in .sev-frame-top {
  animation: uiDown 0.8s 0.12s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.is-ui-in .sev-frame-cta {
  animation: uiUp 0.8s 0.3s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.sev-footer {
  border-top: 1px solid #e0e7f0;
  background: #fbfcfe;
}

.sev-footer__inner {
  min-height: 3.5rem;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 1.5rem 0;
}

.sev-footer__heading h2 {
  margin: 0;
  font-size: 1.2rem;
  color: #172b48;
}

.sev-footer__eyebrow {
  color: #1761d2;
  font-size: 0.68rem;
  font-weight: 800;
  text-transform: uppercase;
}

.sev-footer__contacts a {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  color: #596a81;
  font-size: 0.85rem;
  text-decoration: none;
}

@keyframes uiDown {
  from { opacity: 0; translate: 0 -0.8rem; }
  to { opacity: 1; translate: 0 0; }
}

@keyframes uiUp {
  from { opacity: 0; translate: 0 0.8rem; }
  to { opacity: 1; translate: 0 0; }
}

@keyframes uiFade {
  from { opacity: 0; }
  to { opacity: 1; }
}

@keyframes fadeUp {
  from { opacity: 0; transform: translateY(0.6rem); }
  to { opacity: 1; transform: translateY(0); }
}

@keyframes progressFill {
  from { transform: scaleX(0); }
  to { transform: scaleX(1); }
}

@keyframes iconPulse {
  0%, 100% { transform: scale(1); }
  50% { transform: scale(1.08); }
}

@keyframes sealPop {
  from { opacity: 0; transform: scale(0.3) rotate(-30deg); }
  to { opacity: 1; transform: scale(1) rotate(0); }
}

@keyframes letterIn {
  0% { opacity: 0; transform: translateY(4.5rem) rotate(-9deg); }
  55% { opacity: 1; transform: translateY(0.2rem) rotate(3deg); }
  100% { opacity: 1; transform: translateY(2rem) rotate(-4deg); }
}

@keyframes flagWave {
  0% { transform: rotate(0); }
  30% { transform: rotate(-16deg); }
  60% { transform: rotate(9deg); }
  100% { transform: rotate(0); }
}

@media (max-width: 767px) {
  .sev-lnav {
    height: 0;
    opacity: 1;
  }

  .sev-lnav__inner {
    position: absolute;
    top: 0.65rem;
    left: 0;
    width: 100%;
    height: auto;
    margin: 0;
    padding: 0 0.75rem;
    justify-content: space-between;
  }

  .sev-lnav :deep(.sev-brandmark) {
    gap: 0.45rem;
    padding: 0.35rem 0.6rem 0.35rem 0.4rem;
    color: #fff;
  }

  .sev-frame-top {
    display: none;
  }

  .sev-mobile-flow {
    position: absolute;
    z-index: 50;
    left: 50%;
    bottom: 1rem;
    display: inline-flex;
    min-height: 2.5rem;
    align-items: center;
    justify-content: center;
    padding: 0 1rem;
    border: 1px solid rgb(255 255 255 / 0.82);
    border-radius: 0.65rem;
    background: #fff;
    box-shadow: 0 4px 16px rgb(8 20 34 / 0.28);
    color: #174fa8;
    font: inherit;
    font-size: 0.75rem;
    font-weight: 750;
    cursor: pointer;
    transform: translateX(calc(-100% - 0.35rem));
  }

  .sev-orbit-card {
    top: 46%;
    width: 7.5rem;
    min-height: 8rem;
    padding: 0.8rem 0.55rem;
  }

  .sev-mailbox {
    top: 42%;
    width: clamp(14rem, 48vw, 17rem);
    height: clamp(21rem, 72vw, 25rem);
  }

  .sev-stage-caption {
    bottom: 5rem;
    right: 1rem;
    left: 1rem;
  }

  .sev-stage-caption__copy h1 {
    font-size: clamp(1.8rem, 6vw, 2.5rem);
  }

  .sev-progress {
    left: 50%;
    bottom: 4.1rem;
    translate: -50% 0;
  }

  .sev-frame-cta {
    right: 50%;
    bottom: 1rem;
    transform: translateX(calc(100% + 0.35rem));
    min-height: 2.5rem;
    padding-inline: 1rem;
  }

  .sev-frame-cta svg {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sev-landing .sev-lnav,
  .sev-landing .sev-frame-top,
  .sev-landing .sev-frame-cta,
  .sev-landing .sev-progress,
  .sev-landing .sev-stage-caption__eyebrow,
  .sev-landing .sev-stage-caption__copy h1,
  .sev-landing .sev-stage-caption__copy p {
    animation-duration: 0.65s !important;
  }

  .sev-landing .sev-hero__backdrop,
  .sev-landing .sev-mailbox-container,
  .sev-landing .sev-orbit-card {
    transition-duration: 0.65s !important;
  }
}
</style>