<script setup>
defineProps({
  avatar: { type: String, default: '' },
});
</script>

<template>
  <div class="afr-sidebar-avatar">
    <img v-if="avatar" :src="avatar" alt="" width="44" height="44" />
  </div>
</template>

<style scoped>
.afr-sidebar-avatar{
  @apply size-11 shrink-0 overflow-hidden rounded-full bg-sky-100;
}

.afr-sidebar-avatar img{
  @apply w-full h-full object-cover object-top;
}
</style>
