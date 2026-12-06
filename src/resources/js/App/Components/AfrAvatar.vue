<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
  src: { type: String, default: null },
  name: { type: String, default: '' },
  loading: { type: String, default: 'lazy' },
  fallback: { type: String, default: '?' },
  colorKey: { type: Number, default: null },
});

const tones = ['sky', 'teal', 'violet', 'peach'];
const failedSrc = ref(null);
const initials = computed(() => {
  const parts = props.name.trim().split(/\s+/u).filter(Boolean);

  if (!parts.length) return props.fallback;

  return parts
    .slice(0, 2)
    .map((part) => Array.from(part)[0])
    .join('')
    .toLocaleUpperCase('ru-RU');
});
</script>

<template>
  <span class="afr-avatar" :data-tone="colorKey === null ? null : tones[colorKey % tones.length]">
    <img
      v-if="src && failedSrc !== src"
      :src="src"
      :alt="name"
      :loading="loading"
      decoding="async"
      width="312"
      height="312"
      @error="failedSrc = src"
    >
    <span v-else aria-hidden="true">{{ initials }}</span>
  </span>
</template>

<style scoped>
.afr-avatar {
  @apply inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-gradient-to-br from-sky-100 to-blue-200 font-bold text-sky-800;
}

.afr-avatar img {
  @apply h-full w-full object-cover;
}

.afr-avatar[data-tone="teal"] {
  @apply from-teal-50 to-teal-200 text-teal-800;
}

.afr-avatar[data-tone="violet"] {
  @apply from-violet-50 to-violet-200 text-violet-800;
}

.afr-avatar[data-tone="peach"] {
  @apply from-orange-50 to-orange-200 text-orange-900;
}
</style>
