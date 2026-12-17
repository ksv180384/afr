<script setup>
import { useMediaVolume } from '@/App/Components/Player/useAudioVolume.js';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrCloseBtn from '@/App/Components/Form/AfrCloseBtn.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import { clock } from './reading.js';
import { useBookReader } from './useBookReader.js';
import BookTransport from './BookTransport.vue';

const props = defineProps({ book: Object, chapter: Object, audioUrl: String, userId: Number, resume: Boolean });
const { audio, paper, controls, current, word, time, duration, paragraphs, lines, playing, single, speed, speeds,
  failed, help, translation, pronunciation, notes, play, stop, update, ended, inspect, closeHelp, jump, setSpeed, reveal, bookmark, mark, forget, bookmarkError } = useBookReader(props);
useMediaVolume(audio);

const next = computed(() => props.book.chapters[props.book.chapters.findIndex(c => c.number === props.chapter.number) + 1]);
const removing = ref(false);
const deleting = ref(false);
const markedChapter = computed(() => props.book.chapters.find(part => part.number === mark.value?.number));
const markedHere = computed(() => mark.value?.number === props.chapter.number
  && mark.value.ms >= current.value.start && mark.value.ms < current.value.end);
const focusNote = ref(null);
const highlighted = computed(() => {
  const target = focusNote.value;
  return target?.line === current.value.index ? current.value.notes[target.index] : null;
});

const helpPanel = ref(null);
let panelMotion;
// Measure only when the contents change. Word highlighting updates much more often.
watch(() => help.value
  ? [translation.value, pronunciation.value, notes.value, highlighted.value, current.value.index, playing.value]
  : null, async () => {
  const panel = helpPanel.value;
  if (!panel?.animate) return;
  const from = panel.getBoundingClientRect().height;
  panelMotion?.cancel();
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  // Let the reader measure the final layout for autoscroll before starting the transition.
  await nextTick();
  if (!panel.isConnected) return;
  const to = panel.getBoundingClientRect().height;
  if (Math.abs(to - from) < 1) return;
  panelMotion = panel.animate({ height: [from + 'px', to + 'px'] }, {
    duration: 180, easing: 'cubic-bezier(.25,.65,.3,1)',
  });
});
onBeforeUnmount(() => panelMotion?.cancel());

function askToRemove() {
  stop();
  removing.value = true;
}
async function removeBookmark() {
  deleting.value = true;
  if (await forget()) removing.value = false;
  deleting.value = false;
}
function select(event, line) {
  const token = event.target.closest('.annotated');
  focusNote.value = token ? { line: line.index, index: Number(token.dataset.note) } : null;
  inspect(line, Boolean(token));
}
function toggle(which) {
  focusNote.value = null;
  if (!help.value) {
    translation.value = pronunciation.value = notes.value = false;
    help.value = true;
  }
  which.value = !which.value;
  if (which === notes && which.value) stop();
  if (!translation.value && !pronunciation.value && !notes.value) closeHelp();
  nextTick(reveal);
}
const options = [
  { title: 'Перевод', state: translation, icon: 'languages' },
  { title: 'Как звучит', state: pronunciation, icon: 'wave' },
  { title: 'Разбор', state: notes, icon: 'book' },
];
</script>

<template>
  <main class="reader" @keydown.esc="closeHelp">
    <article>
      <header>
        <div class="book-actions">
          <Link :href="route('books.index')" class="back"><daily-practice-icon name="chevron" class="rotate-180" /> Книги</Link>
          <afr-button v-if="mark" text size="small" class="remove-bookmark" aria-haspopup="dialog" @click="askToRemove">
            <daily-practice-icon name="bookmark" />Удалить закладку
          </afr-button>
        </div>
        <div class="mt-4 text-sm font-medium text-sky-700">{{ book.author }} · {{ book.title }}</div>
        <h1 lang="fr">{{ book.fr }}</h1>
        <nav class="mt-4 flex flex-wrap gap-2" aria-label="Главы книги">
          <Link v-for="part in book.chapters" :key="part.number" :href="route('books.read',[book.slug,part.number])"
            :aria-current="part.number === chapter.number ? 'page' : null">{{ part.chapter }}</Link>
        </nav>
      </header>
      <div ref="paper" v-memo="[current.index, word, time < duration]" lang="fr" class="paper">
        <p v-for="group in paragraphs" :key="group[0].index"><template v-for="line in group" :key="line.index">
          <button type="button" class="sentence" :aria-label="line.fr" :aria-current="current.index === line.index ? 'true' : null"
            @click="select($event,line)"><span v-for="(token,i) in line.tokens" :key="i"
              :data-note="token.note" :class="{ annotated: token.note != null, spoken: current.index === line.index && token.index >= 0 && token.index === word && time < duration }">{{ token.text }}</span></button>{{ ' ' }}</template></p>
      </div>
      <div class="end">
        <Link v-if="next" :href="route('books.read',[book.slug,next.number])" class="back">Дальше · {{ next.chapter }} <daily-practice-icon name="chevron" /></Link>
        <Link v-else :href="route('books.index')" class="back">Вернуться к книгам</Link>
        <a v-if="chapter.source" :href="chapter.source" target="_blank" rel="noopener noreferrer">Французский оригинал</a>
        <small class="w-full text-slate-600">Озвучено с помощью Drama 3 · Built with Fish Audio</small>
      </div>
    </article>
    <aside ref="controls" aria-label="Чтение и подсказки">
      <audio ref="audio" :src="audioUrl" preload="metadata" @timeupdate="update" @ended="ended"
        @pause="playing && !audio?.ended && audio?.paused && stop()" @error="failed = true" />
      <book-transport class="transport-panel" :book="book" :chapter="chapter.chapter" :current="current.index" :count="lines.length"
        :time="time" :duration="duration" :speed="speed" :speeds="speeds" :playing="playing" :single="single" :failed="failed"
        @toggle="playing ? stop() : play()" @previous="jump(lines[current.index-1].start)" @next="jump(current.end)"
        @repeat="play(true)" @jump="jump" @speed="setSpeed" />
      <p v-if="bookmarkError && !removing" role="status" class="px-4 py-2 text-sm text-amber-800">{{ bookmarkError }}</p>
      <div class="tools" :class="{expanded:help}">
        <afr-button v-for="option in options" :key="option.title" text size="small"
          :aria-pressed="help && option.state.value" @click="toggle(option.state)">
          <daily-practice-icon :name="option.icon" />{{ option.title }}
        </afr-button>
        <afr-close-btn v-if="help" size="large" aria-label="Закрыть подсказку" @click="closeHelp" />
      </div>
      <div ref="helpPanel" class="help-panel">
        <section v-if="help" class="details" :key="current.index + ':' + highlighted?.phrase" aria-label="Разбор фразы">
          <p v-if="notes && highlighted"><b lang="fr">{{ highlighted.phrase }}</b> — {{ highlighted.body }}</p>
          <p v-if="translation">{{ current.translation }}</p>
          <p v-if="pronunciation" class="phonetics">{{ current.transcription }}</p>
          <template v-if="notes && !highlighted">
            <p v-for="(note,i) in current.notes" :key="i"><b lang="fr">{{ note.phrase }}</b> — {{ note.body }}</p>
            <p v-if="!current.notes.length">К этой фразе пояснений нет.</p>
          </template>
          <template v-if="!playing">
            <afr-button v-if="markedHere" text size="small" class="bookmark" aria-haspopup="dialog" @click="askToRemove">
              <daily-practice-icon name="bookmark" />Удалить закладку
            </afr-button>
            <afr-button v-else text size="small" class="bookmark" @click="bookmark">Продолжить отсюда в следующий раз</afr-button>
          </template>
        </section>
        <p v-else class="hint">Нажмите на фразу, чтобы увидеть перевод. Подчёркнутые выражения откроют разбор.</p>
      </div>
      <Link v-if="time >= duration && next" class="back p-3" :href="route('books.read',[book.slug,next.number])">Дальше · {{ next.chapter }} <daily-practice-icon name="chevron" /></Link>
    </aside>
    <afr-dialog v-model="removing" width="25rem">
      <template #header>Удалить закладку?</template>
      <p v-if="mark" class="font-semibold text-sky-950">«{{ book.title }}» · {{ markedChapter?.chapter }} · {{ clock(mark.ms) }}</p>
      <p class="mt-2 text-sm leading-relaxed">При следующем прослушивании книги появится новая закладка. Закладки в других книгах сохранятся.</p>
      <p v-if="bookmarkError" class="mt-2 text-sm text-red-700" role="alert">{{ bookmarkError }}</p>
      <template #footer>
        <div class="flex justify-end gap-3">
          <afr-button class="min-h-11" autofocus @click="removing = false">Отмена</afr-button>
          <afr-button class="min-h-11" type="danger" :loading="deleting" @click="removeBookmark">Удалить</afr-button>
        </div>
      </template>
    </afr-dialog>
  </main>
</template>
<style scoped>
.reader { @apply mx-auto grid max-w-6xl items-start gap-4 p-2 text-slate-800 sm:p-5; }
.reader article,.reader aside { @apply min-w-0 rounded-xl border border-sky-100 bg-white shadow-sm; }
.reader article { @apply px-4 sm:px-9; }
.reader header { @apply border-b border-sky-100 py-5; }
.book-actions { @apply -my-2 flex min-h-11 flex-wrap items-center justify-between gap-x-2; }
.book-actions .remove-bookmark { @apply min-h-11 gap-1.5 rounded-lg border-0 px-1.5 text-sm font-medium text-sky-800 hover:bg-sky-50; }
.reader .remove-bookmark svg,.details .bookmark svg { @apply m-0 h-4 w-4 fill-current; }
.reader h1 { @apply mt-1 text-sky-950; font: 600 clamp(1.7rem,4vw,2.4rem)/1.2 Georgia,serif; }
.reader nav a { @apply rounded-lg bg-sky-50 px-4 py-2.5 text-sm font-semibold text-sky-800 hover:bg-blue-100; }
.reader nav [aria-current] { @apply bg-blue-100 text-blue-900 underline underline-offset-4; }
.reader .back { @apply inline-flex items-center gap-1 font-semibold text-sky-800 hover:underline; }
.reader svg { width: 1.2rem; height: 1.2rem; }
.paper { padding:1.4rem 0; font:1.28rem/1.94 Georgia,serif; overflow-wrap:anywhere; }
.paper p + p { margin-top:1rem; }
.sentence { display:inline; font:inherit; text-align:left; white-space:pre-wrap; border-radius:.18em; box-decoration-break:clone; -webkit-box-decoration-break:clone; }
.sentence[aria-current] { @apply bg-blue-100 text-sky-950; box-shadow:0 0 0 2px #dbeafe; }
.sentence:focus-visible { @apply outline outline-2 outline-sky-600; }
@media(hover:hover) { .sentence:not([aria-current]):hover { @apply bg-sky-50; } }
.annotated { text-decoration:underline dotted #3782b0 1.5px; text-underline-offset:.22em; }
.spoken { @apply rounded bg-sky-700 text-white; box-shadow:0 0 0 2px #0369a1; }
.end { @apply flex flex-wrap items-center justify-between gap-4 border-t border-sky-100 py-6 text-sm text-sky-700; }
.reader aside { @apply sticky top-[74px] flex flex-col overflow-hidden; max-height:calc(100dvh - 90px); border-radius:20px; box-shadow:0 6px 25px #0f518810; }
.tools { @apply flex items-center gap-1 px-2 py-2; }
.tools button[aria-pressed],.details .bookmark { min-height:44px; border:0; color:#075985; font-weight:600; }
.tools button[aria-pressed] { flex:1; border-radius:10px; padding:0 5px; gap:5px; font-size:.82rem; }
.tools button[aria-pressed] :deep(svg) { margin:0; width:17px; height:17px; }
.tools button[aria-pressed=true] { background:#e2f1ff; color:#075985; box-shadow:inset 0 0 0 1px #bfdefa; }
.tools button[aria-pressed=false]:hover { background:#f0f9ff; }
.help-panel { display:flex; flex-direction:column; min-height:0; overflow:hidden; }
.details { @apply grid gap-3 overflow-y-auto mx-4 border-t border-sky-100 pt-4 pb-2 text-base leading-relaxed; overflow-wrap:anywhere; }
.details b { @apply font-semibold text-sky-900; }
.details p { white-space:pre-line; }
.phonetics { color:#085783; }
.details .bookmark { @apply gap-1.5 justify-self-start whitespace-normal px-0 text-left hover:underline; }
.hint { @apply px-5 pb-5 text-sm leading-relaxed text-slate-600; }
@media(min-width:1024px) { .reader { grid-template-columns:minmax(0,1fr) 23.5rem; } }
@media(max-width:1023px) {
  .reader { padding-bottom:calc(124px + env(safe-area-inset-bottom)); }
  .reader:has(.details) { padding-bottom:calc(54dvh + 10px); }
  .reader aside {
    @apply fixed inset-x-0 bottom-0 top-auto z-[1] mx-auto max-w-2xl rounded-b-none;
    max-height:54dvh;
    padding-bottom:env(safe-area-inset-bottom);
    border-color:#a6cdea;
    box-shadow:0 -4px 16px #0c4a6e26, 0 -1px 3px #0c4a6e10;
  }
  .transport-panel { order:3; }
  .tools { order:1; padding-block:0; background:#d6eafa; box-shadow:inset 0 -1px 0 #bddcf2; }
  .reader aside .tools button[aria-pressed] {
    border-block:4px solid transparent;
    border-radius:12px;
    box-shadow:none;
    background:#ffffffc9 padding-box;
    color:#075985;
    transition:none;
  }
  .reader aside .tools button[aria-pressed=true] { background:#0369a1 padding-box; color:white; }
  .tools button[aria-pressed]:focus-visible { outline:2px solid #0c4a6e; outline-offset:-2px; }
  .tools .afr-close-btn:not(:hover) { color:#075985; }
  .help-panel { order:2; }
  .details { gap:.4rem; padding-block:.4rem; border-top:0; }
  .hint { display:none; }
  .paper { font-size:1.15rem; }
}
@media(max-width:400px) {
  .tools button[aria-pressed] { font-size:.78rem; padding-inline:4px; }
}
@media(max-width:380px) {
  .reader nav a { padding-inline:.5rem; }
  .tools.expanded button[aria-pressed] :deep(svg) { display:none; }
  .tools button { padding-inline:.25rem; }
}
@media(max-height:500px) and (max-width:1023px) {
  .reader aside { max-height:66dvh; }
  .reader:has(.details) { padding-bottom:70dvh; }

  .reader .details { display:block; min-height:2.5rem; }
  .reader .details p+p { margin-top:.5rem; }
}
</style>
