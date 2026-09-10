<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import AppButton from '@/components/AppButton.vue'
import EmptyState from '@/components/EmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'

const route = useRoute()

const title = computed(() => route.meta.title || 'Modul')
const subtitle = computed(() => route.meta.subtitle || '')
</script>

<template>
  <div>
    <PageHeader
      :title="title"
      :description="subtitle"
      :breadcrumb="[{ label: 'SEVARS', to: '/app/dashboard' }, { label: title }]"
    />
    <div class="sev-card">
      <EmptyState
        :title="`${title} dalam persiapan`"
        description="Modul ini akan dibangun pada fase berikutnya mengikuti alur bisnis SEVARS yang telah ditetapkan."
      >
        <template #action>
          <AppButton variant="secondary" to="/app/dashboard">Kembali ke Dashboard</AppButton>
        </template>
      </EmptyState>
    </div>
  </div>
</template>
