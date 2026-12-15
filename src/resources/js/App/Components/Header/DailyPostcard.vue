<script setup>
import { onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { storeToRefs } from 'pinia';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import FrenchText from '@/App/Components/Learning/FrenchText.vue';
import PostcardStamp from './PostcardStamp.vue';
import { useDailyPostcardStore } from '@/App/Store/dailyPostcard.js';
import { dayKey, dayLabel } from '@/Helpers/dailyPostcards.js';

const postcards = useDailyPostcardStore();
const { card } = storeToRefs(postcards);
const open = ref(false);
const answerVisible = ref(false);
const titleId = useId();
let midnightTimer;

function refresh() {
  const now = new Date();
  const key = dayKey(now);
  const midnight = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
  clearTimeout(midnightTimer);
  midnightTimer = setTimeout(refresh, midnight - now);
  if (card.value?.day_key !== key) open.value = false;
  postcards.load(key, now.getFullYear());
}

function resume() {
  if (!document.hidden) refresh();
}

onMounted(() => {
  refresh();
  document.addEventListener('visibilitychange', resume);
  window.addEventListener('online', refresh);
});
onBeforeUnmount(() => {
  clearTimeout(midnightTimer);
  document.removeEventListener('visibilitychange', resume);
  window.removeEventListener('online', refresh);
});
</script>

<template>
  <template v-if="card">
    <afr-button class="postcard-trigger" :class="{ 'is-unopened': !postcards.opened }"
      text size="small" title="Открытка дня" aria-label="Открытка дня"
      aria-haspopup="dialog" :aria-expanded="open" @click="answerVisible = false; open = true">
      <postcard-stamp :category="card.category" class="trigger-stamp" />
    </afr-button>
    <afr-dialog v-model="open" width="31rem" class-style="daily-postcard-dialog" scroll-body
      :aria-labelledby="titleId" @open="postcards.markOpened()">
      <template #header>
        <div class="postcard-heading">
          <postcard-stamp :category="card.category" class="heading-stamp" />
          <div class="min-w-0">
            <h2 :id="titleId" class="postcard-title">Открытка дня</h2>
            <div class="postcard-date">
              <span>{{ dayLabel(card.day_key) }}</span>
              <template v-if="card.category"><span aria-hidden="true">·</span><span>{{ card.category }}</span></template>
            </div>
          </div>
        </div>
      </template>
      <article class="postcard">
        <french-text compact :text="card.french" :transcription-ru="card.transcription" />
        <p class="postcard-translation"><span class="sr-only">Перевод. </span>{{ card.translation }}</p>
        <template v-if="card.answer">
          <afr-button text size="small" class="mt-3" :aria-expanded="answerVisible" @click="answerVisible = !answerVisible">
            {{ answerVisible ? 'Скрыть ответ' : 'Показать ответ' }}
          </afr-button>
          <p v-if="answerVisible" class="postcard-answer">{{ card.answer }}</p>
        </template>
      </article>
    </afr-dialog>
  </template>
  <span v-else class="size-11 shrink-0" aria-hidden="true"></span>
</template>

<style scoped>
.postcard-trigger[aria-haspopup] {
  @apply size-11 rounded-md p-0 hover:bg-sky-50
    focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-500;
}
.postcard-trigger .trigger-stamp { width: 30px; height: 34px; margin: 0; flex: none; transform: rotate(-7deg); }
@media (prefers-reduced-motion: no-preference) {
  .postcard-trigger.is-unopened:not(:hover, :focus-visible) .trigger-stamp {
    animation: postcard-peek 5s ease-in-out infinite;
  }
}
@keyframes postcard-peek {
  0%, 45%, 100% { translate: 0 0; rotate: 0deg; }
  22% { translate: 0 -3px; rotate: 6deg; }
}
.postcard-heading { @apply flex items-center gap-3; }
.heading-stamp { width: 43px; height: 49px; flex: none; transform: rotate(-7deg); }
.postcard-title { @apply text-lg font-semibold leading-snug text-sky-950; }
.postcard-date { @apply mt-0.5 flex flex-wrap items-baseline gap-x-1.5 text-sm font-normal text-slate-600; }
:global(.daily-postcard-dialog .dialog-header) {
  position: relative;
  background: linear-gradient(110deg, #f3f8fa, #fcfaf5);
  border-bottom: 0;
}
:global(.daily-postcard-dialog .dialog-header::after) {
  content: '';
  position: absolute;
  inset: auto 0 0;
  height: 2px;
  background: repeating-linear-gradient(120deg, #9cb8c9 0 7px, transparent 7px 15px, #dba896 15px 22px, transparent 22px 30px);
}
.postcard { @apply py-1; overflow-wrap: anywhere; --practice-transcription: var(--afr-transcription-color); }
.postcard :deep(.french-line) { @apply font-medium text-sky-950; }
.postcard :deep(.transcription-line) { @apply mt-2 whitespace-pre-line; }
.postcard-translation { @apply mt-4 whitespace-pre-line border-t border-slate-200 pt-3 text-base leading-relaxed text-slate-700; }
.postcard-answer { @apply mt-2 whitespace-pre-line rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-950; }
</style>
