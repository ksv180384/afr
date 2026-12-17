<script setup>
import { computed } from 'vue';

import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import AfrPlayerWord from '@/App/Components/AfrPlayerWord.vue';

const props = defineProps({
  word: { type: String },
  transcription: { type: String },
  translation: { type: String },
  example: { type: String },
  firstLang: { type: String, default: 'fr' },
  recordings: [Object, Array],
});

const model = defineModel();

const wordText = computed(() => {
  return props.firstLang === 'ru' ? props.translation : props.word;
});
const translationText = computed(() => {
  return props.firstLang === 'ru' ? props.word : props.translation;
});
</script>

<template>
  <afr-dialog v-model="model" width="32rem" scroll-body>
    <template #header>
      <span class="word" lang="fr">{{ wordText }}</span>
      <span v-if="transcription" class="transcription">{{ transcription }}</span>
    </template>
    <template #header-actions>
      <afr-player-word class="word-audio" prepare :word="wordText" :recordings="recordings" />
    </template>

    <p class="translation" lang="ru">{{ translationText }}</p>
    <div v-if="example" class="examples">
      <h3>Примеры</h3>
      <div v-html="example"></div>
    </div>
    <template v-if="$slots.footer" #footer><slot name="footer" /></template>
  </afr-dialog>
</template>

<style scoped>
.word-audio :deep(button) { @apply size-11 rounded-full bg-white text-sky-800 hover:bg-sky-100; }
.word { @apply break-words text-xl font-bold text-sky-950; }
.transcription { @apply mt-0.5 block text-sm font-normal text-slate-500; }
.translation { @apply break-words text-base text-slate-700; }
.examples { @apply mt-4 border-t border-sky-100 pt-4 leading-relaxed; overflow-wrap: anywhere; }
.examples h3 { @apply mb-2 text-sm font-bold text-sky-950; }
</style>
