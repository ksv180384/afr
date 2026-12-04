<script setup>
import { computed, nextTick, provide, ref, shallowRef, useId } from 'vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrInput from '@/App/Components/Form/AfrInput.vue';
import AudioControl from '@/App/Components/Learning/AudioControl.vue';
import FrenchAnswerInput from '@/App/Components/Learning/FrenchAnswerInput.vue';
import TaskFeedback from '@/App/Components/Learning/TaskFeedback.vue';
import SingleChoiceTask from '@/App/Components/Learning/Tasks/SingleChoiceTask.vue';
import WordOrderTask from '@/App/Components/Learning/Tasks/WordOrderTask.vue';
import AfrWordProgress from '@/App/Components/Words/AfrWordProgress.vue';
import { checkAnswer, normalizeAnswer } from '@/App/Learning/answerChecker.js';
import { createAudioPlayer } from '@/App/Learning/audioPlayer.js';
import { grammarRound, grammarTask, reviewGrammarRound } from '@/App/Learning/grammarPractice.js';
import { answerComplete, emptyAnswer, reportAnswerText } from '@/App/Learning/playerUi.js';
import { lookupRecording } from '@/App/Learning/recordingLookup.js';
import { PRACTICE_CONTRACT } from '@/App/Learning/types/index.js';

const props = defineProps({
  title: { type: String, required: true },
  rules: { type: Array, required: true },
});
const uid = useId();
const player = createAudioPlayer({ lookupRecording, resolveAsset: name => '/grammar-audio/' + name });
provide('practiceAudioPlayer', player);

const open = ref(false);
const round = shallowRef([]);
const difficult = shallowRef([]);
const index = ref(0);
const current = computed(() => round.value[index.value]);
const example = computed(() => current.value.rule.examples[current.value.variant]);
const task = computed(() => grammarTask(current.value));
const listening = computed(() => current.value.rule.mode === 'listen');
const draft = shallowRef(null);
const result = shallowRef(null);
const hintUsed = ref(false);
const transcript = ref(false);
const reviewing = ref(false);
const heading = ref(null);
const feedback = ref(null);
const focusStep = () => nextTick(() => (feedback.value ?? heading.value)?.focus());

const ready = computed(() => {
  if (!current.value || result.value || !answerComplete(task.value, draft.value)) return false;
  if (listening.value) return /^\d+$/.test(draft.value.value.trim());
  return task.value.type !== 'short_answer' || !!normalizeAnswer(draft.value.value);
});

function resetStep() {
  result.value = null;
  hintUsed.value = false;
  transcript.value = false;
  draft.value = current.value ? emptyAnswer(task.value) : null;
  focusStep();
}

function startRound(review = false) {
  reviewing.value = review;
  round.value = review ? reviewGrammarRound(difficult.value, round.value) : grammarRound(props.rules);
  difficult.value = [];
  index.value = 0;
  resetStep();
}

function launch() {
  if (!round.value.length) startRound();
  open.value = true;
}

function submit() {
  if (!ready.value) return;
  const answer = listening.value ? { value: draft.value.value.trim().replace(/^0+(?=\d)/, '') } : draft.value;
  const checked = checkAnswer(task.value, answer, PRACTICE_CONTRACT.checking.current_version);
  const independent = checked.correct && !hintUsed.value;
  if (!independent) difficult.value = [...difficult.value, current.value];
  result.value = {
    ...checked,
    first_independent_success: independent,
    help_used: hintUsed.value,
    feedback: { message: current.value.rule.explanation },
  };
  nextTick(() => feedback.value?.focus());
}

function advance() {
  if (!result.value) return;
  index.value++;
  resetStep();
}
</script>

<template>
  <div class="practice-entry">
    <afr-button class="practice-action" type="primary" aria-haspopup="dialog" @click="launch">Потренироваться</afr-button>
  </div>
  <afr-dialog v-model="open" width="36rem" scroll-body @opened="focusStep" @close="player.stop">
    <template #header><h2>{{ title }}</h2></template>
    <form v-if="current" :id="uid" class="grammar-exercise" @submit.prevent="submit">
      <afr-word-progress :label="reviewing ? 'Повторение' : 'Задание'" :position="index + 1" :total="round.length" />
      <h3 ref="heading" tabindex="-1" class="step-heading">{{ current.rule.instruction }}</h3>
      <ol v-if="example.lineup" class="finish-order" aria-label="Порядок финиша" lang="fr">
        <li v-for="name in example.lineup" :key="name">{{ name }}</li>
      </ol>
      <div v-if="listening && !result" class="listening-controls">
        <audio-control :audio="{ text: example.prompt, lang: 'fr-FR', asset_id: example.recording }" label="Прослушать число" @unavailable="transcript = true" />
        <afr-button v-if="!transcript" text @click="transcript = true">Без звука</afr-button>
      </div>
      <p v-if="!listening || transcript || result" class="exercise-prompt" lang="fr">{{ example.prompt }}</p>
      <template v-if="!result">
        <details v-if="current.rule.hint" :key="index" class="hint" @toggle="hintUsed ||= $event.target.open">
          <summary>Подсказка</summary><p>{{ current.rule.hint }}</p>
        </details>
        <single-choice-task v-if="task.type === 'single_choice'" v-model="draft" :task="task" :uid="uid + '-' + index" :show-transcription="false" />
        <word-order-task v-else-if="task.type === 'word_order'" :key="index" v-model="draft" :task="task" :uid="uid" :show-transcription="false" />
        <afr-input v-else-if="listening" :id="uid + '-number'" :model-value="draft.value" inputmode="numeric" maxlength="10" autocomplete="off" label="Число цифрами" @update:model-value="draft = { value: $event }" />
        <french-answer-input v-else :id="uid + '-answer'" :model-value="draft.value" spacious @update:model-value="draft = { value: $event }" />
      </template>
      <div v-else ref="feedback" tabindex="-1" class="answer-feedback">
        <p v-if="!result.correct">Ваш ответ — <span lang="fr">{{ reportAnswerText(task, draft) }}</span></p>
        <task-feedback :task="task" :result="result" :show-transcription="false" />
      </div>
    </form>
    <section v-else class="grammar-exercise">
      <h3 ref="heading" tabindex="-1" class="step-heading">{{ reviewing ? 'Повторение завершено' : 'Тренировка завершена' }}</h3>
      <p>Самостоятельно решено <strong>{{ round.length - difficult.length }} из {{ round.length }}</strong>.</p>
      <p v-if="difficult.length">Потренируйте ещё раз правила, в которых была ошибка или понадобилась подсказка.</p>
    </section>
    <template #footer>
      <div class="exercise-actions">
        <template v-if="current">
          <afr-button v-if="!result" class="practice-action" type="primary" native-type="submit" :form="uid" :disabled="!ready">Проверить</afr-button>
          <afr-button v-else class="practice-action" type="primary" @click="advance">{{ index + 1 === round.length ? 'Показать результат' : 'Дальше' }}</afr-button>
        </template>
        <template v-else>
          <afr-button v-if="difficult.length" class="practice-action" type="primary" @click="startRound(true)">Повторить сложное</afr-button>
          <afr-button @click="startRound()">Пройти заново</afr-button>
          <afr-button text @click="open = false">К статье</afr-button>
        </template>
      </div>
    </template>
  </afr-dialog>
</template>

<style scoped>
.practice-entry { @apply mt-6 border-t border-sky-100 pt-5; }
.practice-action:not(:disabled) { @apply rounded-lg bg-sky-800 px-5 font-semibold text-white hover:bg-sky-900; }
.practice-entry :deep(button), .exercise-actions :deep(button) { @apply min-h-11 rounded-lg px-4; }
.grammar-exercise { @apply grid min-w-0 gap-4 text-slate-700; overflow-wrap: anywhere; }
.step-heading { @apply text-lg font-bold leading-snug text-sky-950; }
.step-heading:focus, .answer-feedback:focus { outline: none; }
.exercise-prompt { @apply whitespace-pre-line rounded-lg border-l-4 border-sky-300 bg-sky-50 px-4 py-3 text-lg leading-relaxed text-sky-950; }
.hint { @apply text-sm text-sky-800; }
.hint summary { @apply w-fit cursor-pointer py-2 font-semibold; }
.listening-controls, .exercise-actions { @apply flex flex-wrap items-center gap-2; }
.finish-order { @apply flex list-decimal flex-wrap gap-x-8 gap-y-1 pl-6 font-semibold text-sky-900; }
.answer-feedback { @apply grid gap-2 rounded-lg bg-slate-50 p-3; }
.answer-feedback > p { @apply text-sm text-slate-600; }
</style>
