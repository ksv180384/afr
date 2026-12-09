<script setup>
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import widgets from '@/App/Store/widgetsMenu.js';

defineProps({ compact: Boolean, disabled: Boolean });
defineEmits(['open-widget']);
</script>

<template>
  <ul class="grid" :class="compact ? 'compact gap-2' : 'gap-3'">
    <li v-for="widget in widgets" :key="widget.name">
      <afr-button class="widget-card" aria-haspopup="dialog" :disabled="disabled" @click="$emit('open-widget', widget)">
        <img :src="widget.icon" alt="" width="48" height="48" />
        <span class="min-w-0">
          <span class="block font-semibold text-sky-950">{{ widget.title }}</span>
          <span v-if="!compact" class="mt-1 block text-sm leading-snug text-slate-600">{{ widget.description }}</span>
        </span>
        <daily-practice-icon name="chevron" class="widget-arrow" />
      </afr-button>
    </li>
  </ul>
</template>

<style scoped>
button.widget-card {
  @apply grid w-full grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3 whitespace-normal rounded-xl
    border-sky-200 bg-white p-3 text-left shadow-sm hover:border-sky-400 hover:bg-sky-50
    focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-700;
  overflow-wrap: anywhere;
}
.widget-card .widget-arrow { @apply m-0 size-4 text-sky-700; }
.compact .widget-card { @apply min-h-11 gap-2 rounded-lg px-2.5 py-2 text-sm; }
.compact .widget-card img { @apply size-7; }
</style>
