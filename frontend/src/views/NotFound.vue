<script setup>
import AppButton from '@/components/AppButton.vue'
import EmptyState from '@/components/EmptyState.vue'
</script>

<template>
  <div>
    <div>
      <EmptyState
        title="Halaman tidak ditemukan"
        description="Periksa kembali alamat yang dimasukkan."
      >
        <template #action>
          <AppButton variant="primary" to="/app/dashboard">Ke Dashboard</AppButton>
        </template>
      </EmptyState>
    </div>
  </div>
</template>
