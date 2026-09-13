<script setup>
import AppButton from '@/components/AppButton.vue'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
</script>

<template>
  <div>
    <PageHeader
      title="Akses ditolak"
      description="Peran Anda tidak diizinkan membuka halaman ini."
      :breadcrumb="[{ label: 'SEVARS', to: '/app/dashboard' }, { label: '403' }]"
    />
    <div class="sev-card">
      <EmptyState
        title="403 — Akses ditolak"
        description="Anda tidak memiliki kewenangan untuk halaman ini. Kembali ke dasbor untuk melanjutkan."
      >
        <template #action>
          <AppButton variant="primary" to="/app/dashboard">Ke Dashboard</AppButton>
        </template>
      </EmptyState>
    </div>
  </div>
</template>
