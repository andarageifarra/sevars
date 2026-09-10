<script setup>
import AppButton from './AppButton.vue'
import BaseModal from './BaseModal.vue'

defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: 'Konfirmasi' },
  message: { type: String, default: 'Apakah Anda yakin ingin melanjutkan?' },
  confirmLabel: { type: String, default: 'Ya, lanjutkan' },
  cancelLabel: { type: String, default: 'Batal' },
  danger: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
})

defineEmits(['close', 'confirm'])
</script>

<template>
  <BaseModal :open="open" :title="title" size="sm" @close="$emit('close')">
    <p class="sev-confirm__message">{{ message }}</p>
    <template #footer>
      <AppButton variant="secondary" :disabled="loading" @click="$emit('close')">
        {{ cancelLabel }}
      </AppButton>
      <AppButton
        :variant="danger ? 'danger' : 'primary'"
        :loading="loading"
        @click="$emit('confirm')"
      >
        {{ confirmLabel }}
      </AppButton>
    </template>
  </BaseModal>
</template>

<style scoped>
.sev-confirm__message { margin: 0; font-size: var(--text-sm); color: var(--text-secondary); line-height: var(--leading-relaxed); }
</style>
