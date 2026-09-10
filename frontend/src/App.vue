<script setup>
import { RouterView } from 'vue-router'
import ToastHost from '@/components/ToastHost.vue'
</script>

<template>
  <a class="skip-link" href="#main-content">Lewati ke konten utama</a>
  <RouterView />
  <ToastHost />
</template>

<style>
.skip-link {
  position: absolute;
  left: -9999px;
  top: 0;
  z-index: 100;
  background: var(--primary);
  color: #fff;
  padding: var(--space-sm) var(--space-md);
  border-radius: 0 0 var(--radius-md) 0;
  font-size: var(--text-sm);
}
.skip-link:focus {
  left: 0;
}
</style>
