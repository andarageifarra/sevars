<script setup>
import { nextTick, ref, watch } from 'vue'
import { toApiError } from '@/api/client'
import { saveSignatureData } from '@/api/users'
import AppButton from '@/components/AppButton.vue'
import BaseModal from '@/components/BaseModal.vue'
import { useAuthStore } from '@/stores/auth'

const props = defineProps({
  open: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
})
const emit = defineEmits(['close', 'saved'])

const auth = useAuthStore()
const canvas = ref(null)
const drawing = ref(false)
const hasInk = ref(false)
const saving = ref(false)
const error = ref('')
let context = null

function prepareCanvas() {
  const element = canvas.value
  if (!element) return

  const ratio = Math.max(window.devicePixelRatio || 1, 1)
  const bounds = element.getBoundingClientRect()
  element.width = Math.round(bounds.width * ratio)
  element.height = Math.round(bounds.height * ratio)
  context = element.getContext('2d')
  context.setTransform(ratio, 0, 0, ratio, 0, 0)
  context.strokeStyle = '#142a4f'
  context.lineWidth = 2.5
  context.lineCap = 'round'
  context.lineJoin = 'round'
  hasInk.value = false
}

function pointerPosition(event) {
  const bounds = canvas.value.getBoundingClientRect()
  return { x: event.clientX - bounds.left, y: event.clientY - bounds.top }
}

function startDrawing(event) {
  if (saving.value) return
  event.preventDefault()
  canvas.value.setPointerCapture(event.pointerId)
  const point = pointerPosition(event)
  drawing.value = true
  hasInk.value = true
  context.beginPath()
  context.moveTo(point.x, point.y)
  context.lineTo(point.x + 0.1, point.y + 0.1)
  context.stroke()
}

function continueDrawing(event) {
  if (!drawing.value) return
  event.preventDefault()
  const point = pointerPosition(event)
  context.lineTo(point.x, point.y)
  context.stroke()
}

function stopDrawing() {
  drawing.value = false
}

function clearCanvas() {
  const element = canvas.value
  if (!element || !context || saving.value) return
  const ratio = Math.max(window.devicePixelRatio || 1, 1)
  context.clearRect(0, 0, element.width / ratio, element.height / ratio)
  hasInk.value = false
  error.value = ''
}

async function save() {
  if (!hasInk.value || saving.value) {
    if (!hasInk.value) error.value = 'Gambar tanda tangan terlebih dahulu.'
    return
  }
  if (!auth.user?.id) {
    error.value = 'Sesi akun tidak tersedia. Silakan masuk kembali.'
    return
  }

  saving.value = true
  error.value = ''
  try {
    await saveSignatureData(auth.user.id, canvas.value.toDataURL('image/png'))
    await auth.fetchUser()
    emit('saved')
  } catch (requestError) {
    error.value = toApiError(requestError).message
  } finally {
    saving.value = false
  }
}

watch(
  () => props.open,
  async (open) => {
    if (!open) return
    error.value = ''
    await nextTick()
    prepareCanvas()
  },
  { immediate: true },
)
</script>

<template>
  <BaseModal
    :open="open"
    title="Simpan Tanda Tangan Digital"
    size="md"
    :persistent="required"
    :show-close="!required"
    @close="emit('close')"
  >
    <div class="sev-signature-pad">
      <p class="sev-caption">
        Gambar tanda tangan pada area di bawah menggunakan mouse, stylus, atau layar sentuh.
        Gambar akan disematkan pada surat yang Anda setujui. QR verifikasi TTE adalah elemen terpisah.
      </p>
      <canvas
        ref="canvas"
        class="sev-signature-pad__canvas"
        aria-label="Area kanvas tanda tangan"
        @pointerdown="startDrawing"
        @pointermove="continueDrawing"
        @pointerup="stopDrawing"
        @pointercancel="stopDrawing"
        @lostpointercapture="stopDrawing"
      />
      <p v-if="error" class="sev-signature-pad__error" role="alert">{{ error }}</p>
      <div class="sev-signature-pad__actions">
        <AppButton variant="secondary" :disabled="saving" @click="clearCanvas">Hapus tanda tangan</AppButton>
      </div>
    </div>
    <template #footer>
      <AppButton v-if="!required" variant="secondary" :disabled="saving" @click="emit('close')">Batal</AppButton>
      <AppButton variant="primary" :loading="saving" @click="save">Simpan Tanda Tangan</AppButton>
    </template>
  </BaseModal>
</template>

<style scoped>
.sev-signature-pad { display: flex; flex-direction: column; gap: var(--space-sm); }
.sev-signature-pad .sev-caption { margin: 0; }
.sev-signature-pad__canvas {
  display: block;
  width: 100%;
  height: 14rem;
  border: 1px solid var(--border-strong, var(--border));
  border-radius: var(--radius-md);
  background-color: #fff;
  background-image: linear-gradient(#fff, #fff), repeating-linear-gradient(transparent 0 2.7rem, #d8dee8 2.7rem 2.76rem);
  background-origin: border-box;
  background-clip: padding-box, border-box;
  touch-action: none;
  cursor: crosshair;
}
.sev-signature-pad__error { margin: 0; color: var(--danger); font-size: var(--text-sm); }
.sev-signature-pad__actions { display: flex; justify-content: flex-end; }
</style>
