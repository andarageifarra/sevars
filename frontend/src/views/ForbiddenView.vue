<script setup>
import AppButton from '@/components/AppButton.vue'
import EmptyState from '@/components/EmptyState.vue'
</script>

<template>
  <div>
    <div>
      <EmptyState
        title="Akses ditolak"
        description="Peran akun Anda tidak memiliki izin untuk membuka halaman ini."
      >
        <template #action>
          <AppButton variant="primary" to="/app/dashboard">Ke Dashboard</AppButton>
        </template>
      </EmptyState>
    </div>
  </div>
</template>
