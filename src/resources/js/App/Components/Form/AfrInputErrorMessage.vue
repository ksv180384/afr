<script setup>
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';

defineProps({ notice: Boolean });
</script>

<template>
  <div class="error-text" :class="{ 'field-notice': notice }">
    <DailyPracticeIcon v-if="notice" name="info" />
    <slot />
  </div>
</template>

<style scoped>
.error-text{
  @apply text-red-500 text-xs;
}
.field-notice {
  @apply mt-2 flex items-start gap-2 rounded-lg bg-rose-50 px-3 py-2 text-[13px] leading-5 text-rose-800;
  overflow-wrap: anywhere;
}
.field-notice svg { @apply mt-0.5 size-4 shrink-0 text-rose-600; }
</style>
