<script setup>
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrCheckbox from '@/App/Components/Form/AfrCheckbox.vue';

defineProps({ source: { type: String, required: true }, disabled: Boolean });
defineEmits(['change']);
</script>

<template>
  <div class="dictionary-controls">
    <div role="group" aria-label="Словарь для упражнений" class="dictionary-switch">
      <afr-button aria-label="Личный словарь" :aria-pressed="source !== 'site'" :disabled="disabled"
        @click="source === 'site' && $emit('change', 'personal')">Личный</afr-button>
      <afr-button aria-label="Общий словарь" :aria-pressed="source === 'site'" :disabled="disabled"
        @click="source !== 'site' && $emit('change', 'site')">Общий</afr-button>
    </div>
    <afr-checkbox v-if="source !== 'site'" class="difficult-only" :model-value="source === 'difficult'"
      :disabled="disabled" label="Только сложные слова" @change="$emit('change', $event ? 'difficult' : 'personal')" />
  </div>
</template>

<style scoped>
.dictionary-switch { @apply grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1; }
.dictionary-switch button { @apply min-h-9 rounded-lg border-0 bg-transparent px-2 text-sm font-medium text-slate-600 hover:bg-white/60 focus-visible:outline-sky-700; }
.dictionary-switch button[aria-pressed="true"] { @apply bg-white font-semibold text-sky-900 shadow-sm ring-1 ring-black/5; }
.difficult-only { @apply min-h-10 px-1 text-slate-700; }
</style>
