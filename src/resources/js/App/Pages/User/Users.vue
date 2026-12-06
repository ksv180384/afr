<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';

import DefaultLayout from '@/App/Layouts/DefaultLayout.vue';
import AfrEmptyDataPage from '@/App/Components/AfrEmptyDataPage.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrInput from '@/App/Components/Form/AfrInput.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import Pagination from '@/App/Components/Pagination/Pagination.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import AfrUserCard from '@/App/Pages/User/Components/AfrUserCard.vue';

const props = defineProps({
  authUser: { type: Object, default: null },
  words: { type: Array, default: () => [] },
  proverb: { type: Object, default: null },
  users: { type: Array, required: true },
  pagination: { type: Object, required: true },
  search: { type: String, default: '' },
});

const query = ref(props.search);
watch(() => props.search, (value) => { query.value = value; });

const submitSearch = () => {
  const search = query.value.trim();
  query.value = search;
  router.get(route('users'), search ? { search } : {}, { preserveState: true });
};

const pageControls = computed(() => ({
  currentPage: props.pagination.current_page,
  lastPage: props.pagination.last_page,
  routeName: 'users',
}));
</script>

<template>
  <DefaultLayout :auth-user="authUser" :words="words" :proverb="proverb">
    <SeoHead title="Пользователи" description="Каталог участников сайта" :no-index="true" />

    <main class="directory">
      <header class="directory-header">
        <div class="header-content">
          <h1>Пользователи</h1>
          <form
            class="directory-search"
            role="search"
            aria-label="Поиск пользователей"
            :action="route('users')"
            @submit.prevent="submitSearch"
          >
            <AfrInput
              v-model="query"
              name="search"
              inputmode="search"
              enterkeyhint="search"
              maxlength="255"
              placeholder="Поиск по имени"
              aria-label="Имя пользователя"
              autocomplete="off"
            >
              <template #suffix>
                <AfrButton class="search-submit" native-type="submit">
                  <DailyPracticeIcon name="search" />
                  Найти
                </AfrButton>
              </template>
            </AfrInput>
          </form>
        </div>
        <div class="header-art" aria-hidden="true">
          <DailyPracticeIcon name="message" />
          <DailyPracticeIcon name="message" />
        </div>
      </header>

      <section class="directory-list" aria-labelledby="directory-results">
        <div class="list-toolbar">
          <div class="result-summary">
            <h2 id="directory-results" aria-live="polite">
              {{ search ? 'Результаты поиска' : 'Все участники' }}
              <span class="result-count">{{ pagination.total.toLocaleString('ru-RU') }}</span>
            </h2>
            <Link v-if="search" :href="route('users')" class="link-small py-1">Сбросить поиск</Link>
          </div>
          <Pagination v-bind="pageControls" />
        </div>

        <ul v-if="users.length" class="user-grid">
          <li v-for="user in users" :key="user.id">
            <AfrUserCard :user="user" />
          </li>
        </ul>
        <AfrEmptyDataPage
          v-else
          class="empty-state"
          :text="search ? 'Пользователи с таким именем не найдены.' : 'На этой странице пока нет участников.'"
        />
        <div v-if="pagination.last_page > 1" class="list-footer">
          <Pagination v-bind="pageControls" />
        </div>
      </section>
    </main>
  </DefaultLayout>
</template>

<style scoped>
.directory {
  @apply min-w-0 flex-1 bg-sky-50;
}

.directory-header {
  @apply relative isolate overflow-hidden px-4 py-6 sm:px-7 sm:py-8;
  background: linear-gradient(110deg, #123f62, #175b86 65%, #267799);
}

.header-content {
  @apply relative z-10 max-w-md;
}

.directory-header h1 {
  @apply mb-4 text-3xl font-bold leading-tight tracking-tight text-white sm:mb-5 sm:text-4xl;
}

.header-art {
  @apply pointer-events-none absolute inset-y-0 right-[5%] hidden w-40 select-none sm:block;
}

.header-art svg {
  @apply absolute h-24 w-24 rotate-12;
  top: 16%;
  right: 0;
  color: #bce6ee;
  fill: #428aa6;
  stroke-width: .8;
}

.header-art svg + svg {
  @apply bottom-[8%] left-0 top-auto h-28 w-28 -rotate-12;
  color: #80c4d7;
  fill: #24698f;
}

.directory-search :deep(.afr-input) {
  @apply rounded-xl border-0 bg-white p-1 shadow-sm;
}

.directory-search :deep(.afr-input:focus-within) {
  @apply ring-2 ring-sky-200 ring-offset-2 ring-offset-sky-800;
}

.directory-search :deep(input) {
  @apply h-11 border-0 bg-transparent text-base text-slate-900 placeholder:text-slate-500 focus:ring-0;
}

.directory-search .search-submit {
  @apply min-h-11 gap-2 rounded-lg border-0 bg-sky-800 px-3.5 text-sm font-semibold text-white hover:bg-sky-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-sky-900;
}

.search-submit :deep(svg) {
  @apply m-0 h-4 w-4;
}

.directory-list {
  @apply px-3 pb-6 sm:px-6 sm:pb-8;
}

.list-toolbar, .result-summary {
  @apply flex flex-wrap items-center gap-x-4 gap-y-2;
}

.list-toolbar {
  @apply justify-between py-4;
}

.result-summary h2 {
  @apply flex items-center gap-2 text-base font-bold text-sky-950;
}

.result-count {
  @apply rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-semibold tabular-nums text-sky-800;
}

.user-grid {
  @apply grid grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-3;
}

.directory .empty-state {
  @apply rounded-xl border border-dashed border-sky-200 bg-white px-4 py-12 text-center text-base text-slate-600;
}

.list-footer {
  @apply mt-4 flex justify-end;
}
</style>
