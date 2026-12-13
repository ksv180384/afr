<script setup>
import MiniLayout from '@/App/Layouts/MiniLayout.vue';

defineProps({
  authUser: { type: Object, default: null },
});
</script>

<template>
  <MiniLayout :auth-user="authUser" class="journal-layout">
    <slot />
  </MiniLayout>
</template>

<style scoped>
.journal-layout :deep(.mini-layout-container) { background: #f5f7fa; }
</style>
