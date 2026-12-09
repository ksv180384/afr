<script setup>
import { ref, computed } from 'vue';
import { useIntersectionObserver } from '@vueuse/core';

import AfrPlayerWord from '@/App/Components/AfrPlayerWord.vue';
import AfrWordDialog from '@/App/Components/Words/AfrWordDialog.vue';

const props = defineProps({
  words: { type: Array, default: [] },
  prepareAudio: Boolean,
});
const list = ref(null);
const visible = ref(false);
if (props.prepareAudio) {
  const { stop } = useIntersectionObserver(list, ([entry]) => {
    if (!entry?.isIntersecting) return;
    visible.value = true;
    window.speechSynthesis?.getVoices();
    stop();
  });
}

const activeWordId = ref(0);
const activeWord = computed(() => props.words.find(item => item.id === activeWordId.value));
const isShowModal = ref(false);

const showInfo = (id) => {
  isShowModal.value = !isShowModal.value;
  activeWordId.value = id;
}
</script>

<template>
  <div ref="list" class="afr-words-component">
    <ul>
      <li
        v-for="word in words"
        :key="word.id"
        class="afr-words-item"
      >
        <afr-player-word :word="word.word" :recordings="word.recordings" :prepare="visible" class="me-2 shrink-0" />
        <button type="button" class="word-details" :title="word.transcription" aria-haspopup="dialog" @click="showInfo(word.id)">
          <strong lang="fr">{{ word.word }}</strong> — <span lang="ru">{{ word.translation }}</span>
        </button>
      </li>
    </ul>

    <afr-word-dialog
      v-model="isShowModal"
      :word="activeWord?.word"
      :transcription="activeWord?.transcription"
      :translation="activeWord?.translation"
      :example="activeWord?.example"
      :recordings="activeWord?.recordings"
    />
  </div>
</template>

<style scoped>
.afr-words-component{
  @apply text-sm -mx-2;
}

li.afr-words-item{
  @apply flex items-center rounded px-2 hover:bg-sky-50;
}
.word-details { @apply min-h-9 min-w-0 flex-1 py-1 text-left leading-snug text-slate-700 focus-visible:outline-sky-700; overflow-wrap: anywhere; }
.word-details strong { @apply font-semibold text-sky-950; }
</style>
