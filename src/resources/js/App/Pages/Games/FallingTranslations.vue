<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import GameLayout from '@/App/Layouts/GameLayout.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import GameIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import AlpineRoute from '@/App/Games/FallingTranslations/AlpineRoute.vue';
import FallingCards from '@/App/Games/FallingTranslations/FallingCards.vue';
import { useFallingTranslations } from '@/App/Games/FallingTranslations/useFallingTranslations.js';

const rules = ref(false);
const {
  effects, field, state, error, wordLimit, score, streak, doubleLeft, question, paused, sound, audioError,
  progress, frozen, hints, boosts, wrong, removed, hintUsed, feedback, review,
  playing, total, completed, answers, summary, difficult, options, correct, canHint, seconds, bonus,
  start, reset, choose, pause, freeze, hint,
} = useFallingTranslations();

const intro = computed(() => ['ready', 'loading'].includes(state.value));
const places = ['Долина', 'Озеро', 'Деревня', 'Монблан', 'Закат'];
const location = computed(() => {
  if (intro.value) return 0;
  if (review.value) return 1;
  return Math.floor((question.value.level - 1) / 2);
});
const number = computed(() => Math.min(total.value, completed.value + (feedback.value ? 0 : 1)));
const message = computed(() => {
  if (feedback.value) {
    if (!feedback.value.matched) return 'Запомните перевод';
    if (feedback.value.extraFreeze && completed.value < total.value) {
      return streak.value % 10 === 0 ? '+1 заморозка и ×2 на 3 слова' : '+1 заморозка за серию';
    }
    return feedback.value.firstTry ? 'Верно!' : 'Получилось!';
  }
  if (wrong.value.length) return review.value ? 'Попробуйте ещё' : 'Промах · −35 очков';
  if (hintUsed.value) return 'Подсказка использована';
  return 'Поймайте перевод';
});
</script>

<template>
  <GameLayout>
    <SeoHead title="Падающие переводы — игра" description="Выберите перевод французского слова до того, как карточки достигнут линии." no-index />
    <section class="game" :class="['place-' + location, { intro, paused }]">
      <div class="landscape" aria-hidden="true" />
      <div ref="effects" class="effects" aria-hidden="true" />
      <header class="top">
        <Link v-if="intro" class="back" :href="route('games')"><GameIcon name="chevron" /> Все игры</Link>
        <div v-else class="score">
          <span v-if="!review" aria-label="Очки"><GameIcon name="star" />{{ score.toLocaleString('ru-RU') }}</span>
          <span v-if="!review" aria-label="Серия без ошибок"><GameIcon name="flame" />{{ wrong.length || hintUsed ? 0 : streak }}</span>
          <span v-else>Повтор</span>
        </div>
        <div v-if="!intro" class="status">
          <small v-if="!review">{{ places[location] }} · Этап {{ question.level }}</small>
          <strong>{{ number }} из {{ total }}</strong>
        </div>
        <div class="actions">
          <button type="button" class="circle" :aria-label="sound ? 'Выключить озвучку' : 'Включить озвучку'" :aria-pressed="sound" @click="sound = !sound">
            <GameIcon :name="sound ? 'volume' : 'muted'" />
          </button>
          <button v-if="!intro" type="button" class="circle" :disabled="state !== 'playing'" aria-label="Пауза" @click="pause(true)">
            <GameIcon name="pause" />
          </button>
        </div>
      </header>
      <AlpineRoute :total="total" :completed="completed" :stage-size="review ? Math.max(1, Math.ceil(total / 10)) : 4" />

      <div v-if="intro" class="landing">
        <div class="welcome">
          <p class="eyebrow">Французский в Альпах</p>
          <h1>Падающие<br>переводы</h1>
          <p class="intro-text">Поймайте перевод французского слова, пока карточки не дошли до линии.</p>
          <div class="modes" role="group" aria-label="Длина партии">
            <button v-for="limit in [10, 40]" :key="limit" type="button" :disabled="state === 'loading'"
              :aria-pressed="wordLimit === limit" @click="wordLimit = limit">
              {{ limit === 10 ? 'Спринт' : 'Восхождение' }}<small>{{ limit }} слов</small>
            </button>
          </div>
          <AfrButton class="launch" size="large" round type="success" :disabled="state === 'loading'" @click="start()">
            <GameIcon name="play" />{{ state === 'loading' ? 'Загрузка…' : 'Начать игру' }}
          </AfrButton>
          <AfrButton v-if="difficult.length" class="retry" round plain type="primary" :disabled="state === 'loading'" @click="start(true)">
            Повторить сложные слова
          </AfrButton>
          <button class="more" type="button" :disabled="state === 'loading'" @click="rules = true">Как играть</button>
          <p v-if="error" class="error" role="alert">{{ error }}</p>
        </div>
      </div>

      <template v-else-if="!summary">
        <FallingCards ref="field" :options="options" :removed="removed" :wrong="wrong" :locked="!playing"
          :review="review" :revealed="feedback ? correct.id : undefined" @choose="choose" />
        <div class="line" :class="{ icy: frozen, urgent: progress > .76 && !frozen }">
          <div class="track"><span :style="{ transform: 'scaleX(' + (1 - progress) + ')' }" /></div>
          <div class="time">
            <template v-if="feedback">
              {{ !feedback.matched ? 'Время вышло' : review ? 'Верно' : '+' + feedback.points }}
              <span v-if="feedback.doubled">×2 учтено</span>
            </template>
            <template v-else-if="review">Без таймера</template>
            <template v-else-if="frozen">Заморозка · {{ frozen }} с</template>
            <template v-else>
              {{ seconds }} с
              <span v-if="bonus">Бонус +{{ bonus }}</span>
              <span v-if="doubleLeft">×2</span>
            </template>
          </div>
        </div>
        <footer class="dock" :class="{ reviewing: review }">
          <button type="button" class="power" :disabled="review || !playing || !boosts || !!frozen"
            aria-label="Заморозить падение на пять секунд" @click="freeze">
            <span class="icon"><GameIcon name="snowflake" /><b>{{ boosts }}</b></span>
            +5 секунд
          </button>
          <div class="target" aria-live="polite" :class="{ solved: feedback }">
            <p :class="{ error: (wrong.length && !feedback) || (feedback && !feedback.matched) }">{{ message }}</p>
            <strong lang="fr" :class="{ long: question.word.text.length > 10 }">{{ question.word.text }}</strong>
            <span v-if="feedback">{{ correct.text }}</span>
          </div>
          <button type="button" class="power" :disabled="!canHint" aria-label="Убрать один неверный перевод" @click="hint">
            <span class="icon"><GameIcon name="bulb" /><b>{{ hints }}</b></span>
            Подсказка
          </button>
        </footer>
        <span v-if="audioError && sound" class="audio-error" role="status">Озвучка недоступна</span>
      </template>

      <AfrDialog v-model="rules" width="28rem" scroll-body>
        <template #header>Как играть</template>
        <ul class="guide">
          <li>Прочитайте французское слово внизу и нажмите на карточку с его переводом. На компьютере подойдут и клавиши 1–7.</li>
          <li>Каждые четыре слова карточки ускоряются или появляется ещё один вариант.</li>
          <li>Чем быстрее ответ, тем больше очков. Промах стоит 35 очков. Можно попробовать ещё раз.</li>
          <li>Заморозка даёт 5 секунд на выбор. Подсказка убирает один из неверных вариантов и лишает бонусов за скорость и серию.</li>
          <li>Пять ответов подряд с первой попытки дают заморозку, десять — ещё и двойные очки на три слова.</li>
          <li>В конце вы увидите итоги партии и сможете повторить сложные слова без таймера. Результаты не сохраняются.</li>
        </ul>
        <template #footer><AfrButton class="launch" round type="success" @click="rules = false">Понятно</AfrButton></template>
      </AfrDialog>
      <AfrDialog :model-value="paused" width="24rem" @update:model-value="pause">
        <template #header>Пауза</template>
        <AfrButton class="launch" round type="success" @click="pause(false)">Продолжить</AfrButton>
        <Link class="more" :href="route('games')">Выйти к играм</Link>
      </AfrDialog>
      <AfrDialog :model-value="!!summary" width="28rem" scroll-body @update:model-value="reset">
        <template #header>{{ review ? 'Итоги повтора' : 'Итоги партии' }}</template>
        <div v-if="summary" class="summary">
          <dl v-if="!review" class="totals">
            <div>
              <dt>Очки</dt>
              <dd><GameIcon name="star" />{{ score.toLocaleString('ru-RU') }}</dd>
            </div>
            <div>
              <dt>Точность</dt>
              <dd>{{ summary.accuracy }}%</dd>
            </div>
          </dl>
          <dl class="metrics">
            <div v-if="!review"><dt>Верных ответов</dt><dd>{{ summary.correct }} из {{ total }}</dd></div>
            <div><dt>С первой попытки без подсказки</dt><dd>{{ summary.firstTry }} из {{ total }}</dd></div>
            <div><dt>Лучшая серия</dt><dd>{{ summary.bestStreak }}</dd></div>
            <div v-if="!review"><dt>Пропущено</dt><dd>{{ summary.missed }}</dd></div>
          </dl>
        </div>
        <details class="breakdown">
          <summary>Разбор слов</summary>
          <ul>
            <li v-for="answer in answers" :key="answer.word">
              <span><b lang="fr">{{ answer.word }}</b> — {{ answer.translation }}</span>
              <span v-if="answer.firstTry" class="clean"><GameIcon name="check" /><span class="sr-only">С первой попытки</span></span>
              <small v-else-if="!answer.matched">Пропуск</small>
              <small v-else>{{ answer.hintUsed ? 'С подсказкой' : 'После ошибки' }}</small>
            </li>
          </ul>
        </details>
        <template #footer>
          <AfrButton class="launch" round type="success" @click="start()">
            <GameIcon name="play" />Играть ещё раз
          </AfrButton>
          <AfrButton v-if="difficult.length" class="retry" round plain type="primary" @click="start(true)">
            Повторить сложные слова
          </AfrButton>
        </template>
      </AfrDialog>
    </section>
  </GameLayout>
</template>

<style scoped src="@/App/Games/FallingTranslations/game.css"></style>
