<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import client from '@/api/client'

const props = defineProps({
  src: { type: String, default: '' },
})

const imageSource = ref('')
let requestController = null
let objectUrl = null

function clearObjectUrl() {
  if (objectUrl) {
    URL.revokeObjectURL(objectUrl)
    objectUrl = null
  }
}

async function loadImage(source) {
  requestController?.abort()
  requestController = null
  clearObjectUrl()
  imageSource.value = ''

  if (!source) return
  if (source.startsWith('data:image/')) {
    imageSource.value = source
    return
  }

  const apiBase = new URL(client.defaults.baseURL, window.location.origin)
  const imageUrl = new URL(source, apiBase)
  if (imageUrl.origin !== apiBase.origin) return

  const controller = new AbortController()
  requestController = controller
  try {
    const response = await client.get(imageUrl.toString(), {
      responseType: 'blob',
      signal: controller.signal,
      skipGlobalLoading: true,
    })
    if (controller.signal.aborted) return

    objectUrl = URL.createObjectURL(response.data)
    imageSource.value = objectUrl
  } catch (error) {
    if (!controller.signal.aborted) {
      imageSource.value = ''
    }
  } finally {
    if (requestController === controller) requestController = null
  }
}

watch(() => props.src, loadImage, { immediate: true })
onBeforeUnmount(() => {
  requestController?.abort()
  clearObjectUrl()
})
</script>

<template>
  <img v-if="imageSource" :src="imageSource" @error="imageSource = ''">
</template>
