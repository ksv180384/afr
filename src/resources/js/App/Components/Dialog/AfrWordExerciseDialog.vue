<script setup>
import { inject, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrWordDictionarySelect from '@/App/Components/Words/AfrWordDictionarySelect.vue';
import PracticeErrorNotice from '@/App/Components/Learning/PracticeErrorNotice.vue';
import api from '@/App/Services/Api';
import { usePracticeHome } from '@/App/Learning/practiceHome.js';
import { guestWordDictionary, guestWordPreview, listeningQuestions, saveGuestWordSource } from '@/App/Learning/wordTraining.js';
import AfrDialog from './AfrDialog.vue';

defineProps({
  title: { type: String, required: true },
  exercise: { type: Object, required: true },
  showTrigger: { type: Boolean, default: true },
  showDictionary: { type: Boolean, default: true },
});
const open = defineModel({ type: Boolean, default: false });
const dictionary = ref(null);
const pendingSource = ref(null);
const saveError = ref('');
const roundKey = ref(0);
const page = usePage();
const home = inject('homeWordTraining', null);
const { guestRepository } = usePracticeHome();
let guestId = null;

async function loadBatch(mode) {
  const fetchWords = mode === 'listening' ? api.word.getWordsTestYourself : api.word.getWordsLearningWrite;
  if (page.props.auth?.user) return fetchWords();
  const state = await guestRepository.read().catch(() => null);
  const local = guestWordDictionary(state);
  guestId = local?.guestId;
  if (!local) return fetchWords();
  const dictionary = { source: local.source, has_personal: true };
  if (local.source === 'site') return { ...await fetchWords(), dictionary };
  const { words } = guestWordPreview(state, null, 10);
  return { dictionary, words: mode === 'listening' ? listeningQuestions(words) : words };
}

function openExercise() {
  dictionary.value = null;
  saveError.value = '';
  open.value = true;
}

async function changeDictionary(source) {
  if (home) return home.changeDictionary(source);
  pendingSource.value = source;
  saveError.value = '';
  try {
    if (page.props.auth?.user) await api.word.setExerciseDictionary(source);
    else await saveGuestWordSource(guestRepository, guestId, source);
    dictionary.value = { ...dictionary.value, source };
    roundKey.value++;
  } catch {
    saveError.value = 'Не удалось сохранить выбор словаря. Попробуйте ещё раз.';
  } finally {
    pendingSource.value = null;
  }
}
</script>

<template>
  <div class="w-full">
    <afr-button v-if="showTrigger" type="primary" class="w-full py-2" aria-haspopup="dialog" @click="openExercise">
      {{ title }}
    </afr-button>
    <afr-dialog v-model="open" width="32rem">
      <template #header>
        <h2 tabindex="-1" autofocus class="outline-none">{{ title }}</h2>
      </template>
      <afr-word-dictionary-select v-if="showDictionary && dictionary?.has_personal" class="mb-4"
        :source="home?.source.value ?? pendingSource ?? dictionary.source"
        :disabled="home?.saving.value || pendingSource !== null" @change="changeDictionary" />
      <practice-error-notice v-if="showDictionary && (home?.error.value || saveError)" :message="home?.error.value || saveError" />
      <component :is="exercise" :key="home?.training.value?.dictionary.source ?? roundKey" :load-batch="loadBatch" @dictionary="dictionary = $event" />
    </afr-dialog>
  </div>
</template>
