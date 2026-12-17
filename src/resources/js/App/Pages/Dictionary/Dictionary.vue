<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import MiniLayout from '@/App/Layouts/MiniLayout.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import Pagination from '@/App/Components/Pagination/Pagination.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrSelect from '@/App/Components/Form/Select/AfrSelect.vue';
import AfrVolume from '@/App/Components/Player/AfrVolume.vue';
import AfrPlayerWord from '@/App/Components/AfrPlayerWord.vue';
import AfrWordDialog from '@/App/Components/Words/AfrWordDialog.vue';
import DictionarySearch from '@/App/Components/Words/DictionarySearch.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';

const props = defineProps({
  pageSeo: { type: Object, required: true },
  authUser: { type: Object, default: null },
  partOfSpeechList: { type: Array, required: true },
  dictionaryWords: { type: Array, required: true },
  lang: { type: String, required: true },
  pagination: { type: Object, required: true },
  query: { type: Object, required: true },
});

const formattedTotal = computed(() => {
  const total = props.pagination.total;
  const forms = { one: 'слово', few: 'слова', many: 'слов' };
  return total.toLocaleString('ru-RU') + ' ' + forms[new Intl.PluralRules('ru').select(total)];
});
const searchText = ref(props.query.text ?? '');
const language = ref(props.query.lang);
const partOfSpeech = ref(String(props.query.parts_of_speech ?? ''));
const busy = ref(false);
const activeWord = ref(null);
const dialogOpen = ref(false);
let timer;
let visit;
let removeNavigationListener;

function cancelSearch() {
  clearTimeout(timer);
  visit?.cancel();
}

function applyFilters(replace = false) {
  cancelSearch();
  const params = {};
  if (searchText.value.trim()) params.text = searchText.value.trim();
  if (partOfSpeech.value) params.parts_of_speech = partOfSpeech.value;
  if (language.value) params.lang = language.value;

  busy.value = true;
  let token;
  router.get(route('dictionary'), params, {
    only: ['dictionaryWords', 'pagination', 'lang', 'query', 'pageSeo'],
    preserveState: true,
    preserveScroll: true,
    replace,
    onCancelToken(value) { token = visit = value; },
    onFinish() {
      if (visit === token) {
        visit = null;
        busy.value = false;
      }
    },
  });
}

function editSearch(value) {
  cancelSearch();
  searchText.value = value;
  busy.value = true;
  timer = setTimeout(() => applyFilters(Boolean(props.query.text)), 350);
}

function selectLanguage(value) {
  language.value = value;
  applyFilters();
}

function openWord(word) {
  activeWord.value = word;
  dialogOpen.value = true;
}

onMounted(() => {
  removeNavigationListener = router.on('start', () => clearTimeout(timer));
});
onBeforeUnmount(() => {
  cancelSearch();
  removeNavigationListener?.();
});
</script>

<template>
  <MiniLayout :auth-user="authUser">
    <SeoHead v-bind="pageSeo.head" />

    <main class="dictionary">
      <section class="search-panel" aria-labelledby="dictionary-title">
        <div class="dictionary-cover">
          <h1 id="dictionary-title">{{ pageSeo.h1 }}</h1>
          <DictionarySearch :model-value="searchText" @update:model-value="editSearch" @submit="applyFilters()" />
        </div>
        <div class="dictionary-filters">
          <div class="language-filter" role="group" aria-labelledby="language-label">
            <span id="language-label" class="filter-label">Язык слова</span>
            <div class="language-options">
              <AfrButton :aria-pressed="lang === 'fr'" @click="selectLanguage('fr')">Французский</AfrButton>
              <AfrButton :aria-pressed="lang === 'ru'" @click="selectLanguage('ru')">Русский</AfrButton>
            </div>
          </div>
          <div class="speech-filter">
            <label for="dictionary-part" class="filter-label">Часть речи</label>
            <AfrSelect id="dictionary-part" v-model="partOfSpeech" native @change="applyFilters()">
              <option value="">Все части речи</option>
              <option v-for="part in partOfSpeechList" :key="part.id" :value="String(part.id)">{{ part.title }}</option>
            </AfrSelect>
          </div>
        </div>
      </section>

      <section class="catalog" aria-labelledby="catalog-heading" :aria-busy="busy">
        <div class="catalog-toolbar">
          <div class="catalog-title">
            <div class="catalog-heading" role="status">
              <h2 id="catalog-heading">{{ query.text ? 'Результаты поиска' : 'Слова по алфавиту' }}</h2>
              <span>{{ formattedTotal }}</span>
            </div>
            <AfrVolume class="dictionary-volume" inline-on-desktop show-value />
          </div>
          <Pagination v-if="pagination.last_page > 1" :current-page="pagination.current_page"
            :last-page="pagination.last_page" :disabled="busy" route-name="dictionary" />
        </div>

        <ul v-if="dictionaryWords.length" class="entry-list">
          <li v-for="item in dictionaryWords" :key="item.id" class="entry">
            <AfrPlayerWord class="entry-audio" :word="item.word_original" :lang="lang === 'ru' ? 'ru-RU' : 'fr-FR'"
              :recordings="lang === 'fr' ? item.recordings : undefined" />
            <button type="button" class="entry-details" aria-haspopup="dialog" @click="openWord(item)">
              <span v-if="item.part_of_speech_name" class="entry-part">{{ item.part_of_speech_name }}</span>
              <span class="entry-word" :lang="lang">{{ item.word_original }}</span>
              <span v-if="item.transcription && lang === 'fr'" class="entry-sounds">{{ item.transcription }}</span>
              <span class="entry-translation" :lang="lang === 'fr' ? 'ru' : 'fr'">{{ item.translation }}</span>
              <DailyPracticeIcon class="entry-chevron" name="chevron" />
            </button>
            <AfrPlayerWord v-if="lang === 'ru' && (item.recordings?.lea || item.recordings?.paul)" class="translation-audio"
              :word="item.fr" :recordings="item.recordings" />
          </li>
        </ul>
        <div v-else class="empty-state">
          <DailyPracticeIcon name="search" />
          <h3>Слова не найдены</h3>
          <p>Попробуйте другое написание или выберите другую часть речи.</p>
          <Link :href="route('dictionary')">Показать весь словарь</Link>
        </div>

        <Pagination v-if="pagination.last_page > 1 && dictionaryWords.length" class="bottom-pagination"
          :current-page="pagination.current_page" :last-page="pagination.last_page" :disabled="busy" route-name="dictionary" />
      </section>
    </main>

    <AfrWordDialog v-model="dialogOpen" :word="activeWord?.word_original" :transcription="activeWord?.transcription"
      :translation="activeWord?.translation" :example="activeWord?.example" :first-lang="lang" :recordings="activeWord?.recordings">
      <template #footer>
        <Link v-if="activeWord" class="article-link" :href="route('dictionary.show', { id: activeWord.id })">
          Открыть страницу слова <DailyPracticeIcon name="chevron" />
        </Link>
      </template>
    </AfrWordDialog>
  </MiniLayout>
</template>

<style scoped>
.dictionary { @apply mx-auto max-w-6xl px-3 pb-10 pt-4 text-slate-700 sm:px-6 sm:pt-6; }
.search-panel { @apply overflow-hidden rounded-xl border border-sky-200 bg-white shadow-sm; }
.dictionary-cover { @apply relative isolate bg-sky-950 px-4 py-6 sm:px-8 sm:py-8; }
.dictionary-cover::before {
  content: '';
  position: absolute;
  z-index: -1;
  inset: 0 0 0 42%;
  background: linear-gradient(90deg, #082f49 0%, #082f49b5 38%, #082f490a 85%),
    url('../../Components/Learning/assets/daily-practice-paris.webp') center 22% / cover;
}
.dictionary-cover h1 { @apply mb-5 max-w-3xl text-2xl font-bold leading-tight tracking-tight text-white sm:mb-6 sm:text-4xl; }
.dictionary-cover form { @apply max-w-xl; }
.dictionary-filters { @apply flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-3 sm:px-8; }
.language-filter, .speech-filter { @apply flex items-center gap-2.5; }
.filter-label { @apply text-sm font-medium text-slate-600; }
.language-options { @apply flex gap-1 rounded-lg bg-sky-50 p-1; }
.language-options button { @apply min-h-9 rounded-md border-0 bg-transparent px-3 text-sm font-semibold text-sky-800 hover:bg-sky-100; }
.language-options button[aria-pressed="true"] { @apply bg-sky-800 text-white; }
.speech-filter :deep(.afr-select) { @apply rounded-lg border-sky-200 text-sky-950; }
.speech-filter :deep(select) { @apply min-h-10 pl-3 text-sm; }
.catalog { @apply mt-6; }
.catalog-toolbar { @apply mb-3 flex flex-wrap items-center justify-between gap-2; }
.catalog-title { @apply flex items-center justify-between gap-2 sm:gap-4; }
.dictionary-volume { @apply shrink-0 rounded-xl border border-sky-100 bg-white shadow-sm lg:w-56 lg:pr-3; }
.catalog-heading { @apply flex flex-wrap items-baseline gap-x-3 gap-y-1; }
.catalog-heading h2 { @apply text-xl font-bold tracking-tight text-sky-950 sm:text-2xl; }
.catalog-heading span { @apply text-sm text-slate-600; }
.entry-list { @apply grid gap-2.5 md:grid-cols-2; }
.entry { @apply flex min-w-0 items-start gap-3 rounded-xl border border-sky-100 bg-white px-3 py-3 shadow-sm sm:px-4; }
.entry:hover, .entry:focus-within { @apply border-sky-300; }
.entry-audio { @apply mt-1 shrink-0; }
.entry-audio :deep(button), .translation-audio :deep(button) {
  @apply size-11 rounded-full bg-sky-50 text-sky-800 hover:bg-sky-100;
}
.entry :deep(.player-error) { @apply max-w-24; }
.entry-details { @apply relative block min-w-0 flex-1 self-stretch rounded-md py-0.5 pr-5 text-left; overflow-wrap: anywhere; }
.entry-part { @apply mb-1 block text-xs font-medium text-slate-500; }
.entry-word { @apply text-lg font-bold leading-snug text-sky-950; }
.entry-sounds { @apply ml-2 inline-block text-sm text-slate-500; }
.entry-translation { @apply mt-0.5 block text-sm leading-relaxed text-slate-700; }
.entry-chevron { @apply absolute right-0 top-1/2 size-4 -translate-y-1/2 text-sky-500; }
.entry-details:hover .entry-word { @apply text-sky-800 underline decoration-sky-300 underline-offset-4; }
.translation-audio { @apply self-end; }
.bottom-pagination { @apply ml-auto mt-5; }
.empty-state { @apply flex flex-col items-center gap-2 rounded-xl border border-sky-100 bg-white px-4 py-10 text-center; }
.empty-state > svg { @apply mb-1 text-sky-700; }
.empty-state h3 { @apply text-lg font-bold text-sky-950; }
.empty-state p { @apply text-sm; }
.empty-state a, .article-link { @apply inline-flex min-h-11 items-center gap-2 font-semibold text-sky-800 underline underline-offset-4; }
.article-link svg { @apply size-4; }
@media (max-width: 639px) {
  .catalog-title { width:100%; }
  .catalog-heading { @apply min-w-0; }
  .dictionary-cover::before { left: 30%; opacity: .48; }
  .language-filter, .speech-filter { @apply w-full justify-between; }
  .language-options button, .speech-filter :deep(select) { @apply min-h-11; }
}
</style>
