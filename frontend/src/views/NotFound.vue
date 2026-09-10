<script setup>
import AppButton from '@/components/AppButton.vue'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
</script>

<template>
  <div>
    <PageHeader
      title="Halaman tidak ditemukan"
      description="Alamat yang Anda tuju tidak tersedia di SEVARS."
      :breadcrumb="[{ label: 'SEVARS', to: '/app/dashboard' }, { label: '404' }]"
    />
    <div class="sev-card">
      <EmptyState
        title="404 — Halaman tidak ditemukan"
        description="Periksa kembali alamat, atau kembali ke dasbor untuk melanjutkan."
      >
        <template #action>
          <AppButton variant="primary" to="/app/dashboard">Ke Dashboard</AppButton>
        </template>
      </EmptyState>
    </div>
  </div>
</template>
