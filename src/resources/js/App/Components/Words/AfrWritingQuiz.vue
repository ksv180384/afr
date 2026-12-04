<script setup>
import { computed, onMounted, ref, useId, watch } from 'vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrHelpPopover from '@/App/Components/Info/AfrHelpPopover.vue';
import FrenchAnswerInput from '@/App/Components/Learning/FrenchAnswerInput.vue';
import PracticeErrorNotice from '@/App/Components/Learning/PracticeErrorNotice.vue';
import { normalizeSurface } from '@/App/Learning/answerChecker.js';
import { writingHint } from '@/App/Learning/writingHint.js';
import api from '@/App/Services/Api';
import AfrWordProgress from './AfrWordProgress.vue';

const emit = defineEmits(['dictionary']);
const inputId = useId();
const words = ref([]);
const index = ref(0);
const current = computed(() => words.value[index.value]);
const answer = ref('');
const hintModes = [
  { mode: 'off', icon: 'bulb-off', label: 'Выключить подсказки', description: 'Вы будете вводить слово по памяти.' },
  { mode: 'next', icon: 'letter-a', label: 'Подсказывать следующую букву', description: 'После введённого текста серым появится одна буква.' },
  { mode: 'rest', icon: 'letters-abc', label: 'Подсказывать остаток слова', description: 'Серым появятся все буквы, которые осталось ввести.' },
];
const hintIndex = ref(0);
const hintMode = computed(() => hintModes[hintIndex.value]);
const nextHintIndex = computed(() => (hintIndex.value + 1) % hintModes.length);
const nextHintMode = computed(() => hintModes[nextHintIndex.value]);
const hint = computed(() => writingHint(current.value?.word ?? '', answer.value, hintMode.value.mode));
const loading = ref(false);
const error = ref('');
let nextRound = null;

async function loadRound() {
  loading.value = true;
  error.value = '';
  try {
    const batch = (await nextRound) ?? await api.word.getWordsLearningWrite();
    emit('dictionary', batch.dictionary);
    words.value = batch.words ?? [];
    index.value = 0;
    if (!words.value.length) error.value = 'Пока нет слов для тренировки.';
  } catch {
    words.value = [];
    error.value = 'Не удалось загрузить слова. Попробуйте ещё раз.';
  } finally {
    nextRound = null;
    loading.value = false;
  }
}

watch(answer, (value) => {
  if (!value || loading.value || !current.value) return;
  if (normalizeSurface(value).toLowerCase() !== normalizeSurface(current.value.word).toLowerCase()) return;

  answer.value = '';
  if (index.value + 1 === words.value.length) {
    loadRound();
  } else {
    index.value++;
    if (index.value === Math.floor(words.value.length / 2)) {
      nextRound = api.word.getWordsLearningWrite().catch(() => null);
    }
  }
}, { flush: 'post' });

onMounted(loadRound);
</script>

<template>
  <div class="writing-quiz">
    <div v-if="error">
      <practice-error-notice :message="error" />
      <afr-button @click="loadRound">Попробовать снова</afr-button>
    </div>
    <template v-else-if="current">
      <afr-word-progress :position="index + 1" :total="words.length" />
      <p class="translation" lang="ru" aria-live="polite" aria-atomic="true">{{ current.translation }}</p>
      <french-answer-input
        :id="inputId"
        v-model="answer"
        label="Напишите по-французски"
        :inline-hint="hint"
        :readonly="loading"
        spacious
      >
        <template #suffix>
          <afr-help-popover
            :label="nextHintMode.label"
            :icon="nextHintMode.icon"
            tooltip
            @activate="hintIndex = nextHintIndex"
          >
            <strong class="block text-sky-950">{{ nextHintMode.label }}</strong>
            {{ nextHintMode.description }}
          </afr-help-popover>
        </template>
      </french-answer-input>
    </template>
    <p v-if="loading" class="loading-message" role="status">Подбираем слова…</p>
  </div>
</template>

<style scoped>
.writing-quiz {
  @apply grid min-w-0 gap-4;
}

.translation {
  @apply break-words rounded-xl border border-sky-100 bg-sky-50 px-4 py-3 text-xl font-bold leading-snug text-sky-950;
}

.loading-message {
  @apply py-3 text-center text-sm text-slate-600;
}
</style>
