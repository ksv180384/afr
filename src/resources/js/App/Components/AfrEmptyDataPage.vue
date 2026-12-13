<script setup>
defineProps({
  text: { type: String, required: true },
});
</script>

<template>
  <div v-if="$slots.default" class="empty-card">
    <slot name="icon" />
    <h2>{{ text }}</h2>
    <slot />
  </div>
  <div v-else class="flex-1 flex py-24 justify-center text-3xl text-gray-500 bg-sky-100">
    {{ text }}
  </div>
</template>

<style scoped>
.empty-card { @apply grid justify-items-center gap-3 rounded-xl border border-slate-200 bg-white px-5 py-10 text-center sm:py-14; }
.empty-card h2 { @apply text-xl font-bold tracking-tight text-sky-950; }
</style>
