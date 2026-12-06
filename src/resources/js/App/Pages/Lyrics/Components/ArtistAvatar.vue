<script setup>
import AfrAvatar from '@/App/Components/AfrAvatar.vue';

defineProps({
  src: { type: String, default: null },
  name: { type: String, default: '' },
  loading: { type: String, default: 'lazy' },
});
</script>

<template>
  <AfrAvatar
    :src="src"
    :name="name"
    :loading="loading"
    :aria-label="src ? null : 'Изображение исполнителя не добавлено'"
    fallback="♪"
  />
</template>
