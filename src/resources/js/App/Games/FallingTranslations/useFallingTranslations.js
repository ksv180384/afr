import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import { createAudioPlayer } from '@/App/Learning/audioPlayer.js';
import { createRoundClock } from './roundClock.js';
import { scoreAnswer, speedBonus, summarizeRound } from './scoring.js';

const audioKey = 'falling-translations-audio';

export function useFallingTranslations() {
  const effects = ref(null);
  const field = ref(null);
  const state = ref('ready');
  const error = ref('');
  const wordLimit = ref(10);
  const score = ref(0);
  const streak = ref(0);
  const doubleLeft = ref(0);
  const question = ref(null);
  const paused = ref(false);
  const sound = ref(true);
  const audioError = ref(false);
  const progress = ref(0);
  const frozen = ref(0);
  const hints = ref(2);
  const boosts = ref(3);
  const removed = ref([]);
  const wrong = ref([]);
  const hintUsed = ref(false);
  const feedback = ref(null);
  const answers = ref([]);
  const completed = computed(() => answers.value.length);
  const summary = computed(() => state.value === 'finished' ? summarizeRound(answers.value) : null);
  const difficult = ref([]);
  const review = ref(false);
  const queue = ref([]);
  const player = createAudioPlayer();
  let scene, clock, delay, destroyed = false;

  const playing = computed(() => state.value === 'playing' && !paused.value);
  const total = computed(() => review.value ? queue.value.length : wordLimit.value);
  const options = computed(() => question.value?.options ?? []);
  const correct = computed(() => options.value.find(item => item.id === question.value.word.id));
  const canHint = computed(() => playing.value && hints.value > 0 && !hintUsed.value
    && options.value.length - removed.value.length > 2);
  const seconds = computed(() => Math.ceil((question.value?.duration_ms ?? 0) * (1 - progress.value) / 1000));
  const bonus = computed(() => review.value || !question.value ? 0
    : speedBonus(question.value.level, progress.value, hintUsed.value, doubleLeft.value > 0));

  function pronounce() {
    player.stop();
    audioError.value = false;
    if (!sound.value || !playing.value) return;
    const { word, recordings } = question.value;
    player.play({ text: word.text, lang: 'fr-FR', recordings }, {
      onState: ({ state }) => { audioError.value = state === 'error'; },
    });
  }

  watch(sound, value => {
    try { localStorage.setItem(audioKey, value ? 'on' : 'off'); } catch {}
    pronounce();
  });

  function tick() {
    if (destroyed || !clock || !playing.value) return;
    const time = clock.read();
    field.value?.move(time.progress);
    progress.value = time.progress;
    frozen.value = Math.ceil(time.frozen / 1000);
    if (time.progress >= 1) resolveWord(false);
  }

  function pause(value) {
    if (state.value !== 'playing') return;
    paused.value = value;
    clock?.pause(value);
    if (value) player.stop();
  }

  function freeze() {
    if (!playing.value || !boosts.value || !clock?.freeze()) return;
    boosts.value--;
    tick();
  }

  function hint() {
    if (!canHint.value) return;
    const available = options.value.filter(o => !removed.value.includes(o.id) && o.id !== correct.value.id);
    hints.value--;
    hintUsed.value = true;
    removed.value.push(available[Math.floor(Math.random() * available.length)].id);
  }

  async function showQuestion() {
    question.value = queue.value[completed.value];
    feedback.value = null;
    progress.value = frozen.value = 0;
    removed.value = [];
    wrong.value = [];
    hintUsed.value = false;
    state.value = 'playing';
    await nextTick();
    if (destroyed) return;
    // The grid has its final size and every option is present before time starts.
    field.value.move(0);
    clock = review.value ? null : createRoundClock(question.value.duration_ms);
    if (document.hidden) pause(true);
    else pronounce();
  }

  function stopScene() {
    player.stop();
    clock = null;
    scene?.destroy();
    scene = null;
  }

  function reset() {
    stopScene();
    score.value = streak.value = doubleLeft.value = 0;
    answers.value = [];
    feedback.value = question.value = null;
    review.value = paused.value = false;
    queue.value = [];
    removed.value = [];
    wrong.value = [];
    hintUsed.value = false;
    state.value = 'ready';
  }

  async function start(asReview = false) {
    if (state.value === 'finished') reset();
    if (state.value !== 'ready') return;
    state.value = 'loading';
    error.value = '';
    boosts.value = 3;
    hints.value = 2;
    try {
      const { mountFallingTranslations } = await import('./bootstrap.js');
      if (destroyed) return;
      scene = mountFallingTranslations(effects.value, tick);
      await scene.ready;
      if (destroyed) return;

      if (asReview) {
        queue.value = difficult.value.map(shuffleOptions);
        review.value = true;
      } else {
        const { data } = await axios.get('/api/v1/games/falling-translations/questions', {
          params: { word_limit: wordLimit.value },
        });
        if (destroyed) return;
        queue.value = data.questions;
      }
      difficult.value = [];
      await showQuestion();
    } catch (err) {
      if (destroyed) return;
      reset();
      error.value = err.response?.data?.message || 'Не удалось загрузить игру. Попробуйте ещё раз.';
    }
  }

  function choose(index) {
    const option = options.value[index];
    if (!playing.value || !option || removed.value.includes(option.id)) return;
    tick();
    if (!playing.value) return;
    const matched = option.id === correct.value.id;
    scene.burst(field.value.card(index), matched);
    if (matched) return resolveWord(true);
    wrong.value.push(option.id);
    removed.value.push(option.id);
  }

  function resolveWord(matched) {
    state.value = 'feedback';
    clock = null;
    frozen.value = 0;
    const firstTry = matched && !wrong.value.length && !hintUsed.value;
    if (!firstTry) difficult.value.push(question.value);
    const reward = review.value ? null : scoreAnswer({
      level: question.value.level, progress: progress.value, matched,
      misses: wrong.value.length, hintUsed: hintUsed.value,
      streak: streak.value, doubleLeft: doubleLeft.value,
    });
    if (reward) {
      score.value += reward.points;
      streak.value = reward.streak;
      doubleLeft.value = reward.doubleLeft;
      if (reward.extraFreeze) boosts.value++;
    }
    feedback.value = { matched, firstTry, ...reward };
    answers.value.push({
      word: question.value.word.text, translation: correct.value.text,
      matched, firstTry, hintUsed: hintUsed.value,
    });
    delay = window.setTimeout(() => {
      if (completed.value < total.value) return showQuestion();
      stopScene();
      state.value = 'finished';
    }, matched ? 1450 : 2400);
  }

  function shuffleOptions(item) {
    const shuffled = [...item.options];
    for (let i = shuffled.length - 1; i > 0; i--) {
      const j = Math.floor(Math.random() * (i + 1));
      [shuffled[i], shuffled[j]] = [shuffled[j], shuffled[i]];
    }
    return { ...item, options: shuffled };
  }

  function handleKey(event) {
    if (!playing.value || event.repeat || event.altKey || event.ctrlKey || event.metaKey) return;
    if (event.key === 'Escape') {
      event.preventDefault();
      pause(true);
    } else if (/^[1-7]$/.test(event.key)) choose(Number(event.key) - 1);
  }

  function handleVisibility() {
    if (document.hidden) pause(true);
  }

  onMounted(() => {
    try { sound.value = localStorage.getItem(audioKey) !== 'off'; } catch {}
    document.addEventListener('keydown', handleKey);
    document.addEventListener('visibilitychange', handleVisibility);
  });
  onBeforeUnmount(() => {
    destroyed = true;
    window.clearTimeout(delay);
    stopScene();
    document.removeEventListener('keydown', handleKey);
    document.removeEventListener('visibilitychange', handleVisibility);
  });

  return {
    effects, field, state, error, wordLimit, score, streak, doubleLeft, question, paused, sound, audioError,
    progress, frozen, hints, boosts, removed, wrong, hintUsed, feedback, review,
    playing, total, completed, answers, summary, difficult, options, correct, canHint, seconds, bonus,
    start, reset, choose, pause, freeze, hint,
  };
}
