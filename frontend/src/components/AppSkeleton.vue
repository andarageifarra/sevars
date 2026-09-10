<script setup>
defineProps({
  variant: { type: String, default: 'rect' },
  width: { type: String, default: '100%' },
  height: { type: String, default: '1rem' },
})
</script>

<template>
  <span
    class="sev-skeleton"
    :class="`sev-skeleton--${variant}`"
    :style="{ width, height }"
    aria-hidden="true"
  />
</template>

<style scoped>
.sev-skeleton {
  display: inline-block;
  background: linear-gradient(90deg, var(--border) 25%, var(--divider) 50%, var(--border) 75%);
  background-size: 200% 100%;
  animation: sev-shimmer 1.4s ease infinite;
  vertical-align: middle;
}
.sev-skeleton--rect { border-radius: var(--radius-sm); }
.sev-skeleton--text { border-radius: var(--radius-pill); }
.sev-skeleton--circle { border-radius: 50%; }
@keyframes sev-shimmer {
  from { background-position: 200% 0; }
  to { background-position: -200% 0; }
}
</style>
