<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import MyPostsLayout from '@/App/Layouts/MyPostsLayout.vue';
import AfrEmptyDataPage from '@/App/Components/AfrEmptyDataPage.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import AfrMenuSimple from '@/App/Components/Menu/MenuSimple/AfrMenuSimple.vue';
import Pagination from '@/App/Components/Pagination/Pagination.vue';
import PostFilters from '@/App/Components/Post/PostFilters.vue';
import statusMenu from '@/App/Store/menuMyPosts.js';
import AfrUserPostItem from './AfrUserPostItem.vue';

const props = defineProps({
  availableTags: { type: Array, required: true },
  selectedTags: { type: Array, required: true },
  authUser: { type: Object, required: true },
  posts: { type: Array, required: true },
  pagination: { type: Object, required: true },
});

const page = usePage();
const status = computed(() => page.props.query?.status);
const menu = computed(() => statusMenu.map(item => ({
  ...item,
  params: { ...item.params, tags: props.selectedTags.length ? props.selectedTags : undefined },
})));
const plural = new Intl.PluralRules('ru');
const postCount = computed(() => {
  const count = props.pagination.total;
  const noun = { one: 'пост', few: 'поста', many: 'постов' };
  return count + ' ' + noun[plural.select(count)];
});
const pageMissing = computed(() => props.pagination.current_page > props.pagination.last_page);
const emptyTitle = computed(() => {
  if (pageMissing.value) return 'На этой странице нет постов';
  if (props.selectedTags.length) return 'По выбранным тегам ничего не найдено';
  if (!status.value) return 'У вас пока нет постов';
  return { draft: 'Черновиков пока нет', published: 'Опубликованных постов пока нет', hidden: 'Скрытых постов пока нет' }[status.value]
    || 'Постов с таким статусом пока нет';
});
</script>

<template>
  <MyPostsLayout :auth-user="authUser">
    <Head title="Мои посты">
      <meta name="description" content="Мои посты" />
      <meta property="og:title" content="Мои посты" />
      <meta property="og:description" content="Мои посты" />
    </Head>
    <main class="journal">
      <header class="journal-cover">
        <Link :href="route('profile.edit')" class="profile-link"><span aria-hidden="true">←</span> В профиль</Link>
        <h1>Мои посты</h1>
        <Link :href="route('post.create')" class="write-link">
          <DailyPracticeIcon name="pencil" /> Написать пост
        </Link>
      </header>

      <div class="journal-toolbar">
        <AfrMenuSimple :menu="menu" horizontal />
        <PostFilters :tags="availableTags" :selected="selectedTags" route-name="user.posts" class="journal-filters" />
      </div>

      <template v-if="posts.length">
        <div class="list-summary">
          <p aria-live="polite">{{ postCount }}</p>
          <span><DailyPracticeIcon name="clock" /> По дате изменения</span>
        </div>
        <div class="entries">
          <AfrUserPostItem v-for="post in posts" :key="post.id" :post="post" :current-user-id="authUser.id" />
        </div>
        <div v-if="pagination.last_page > 1" class="page-controls">
          <Pagination :current-page="pagination.current_page" :last-page="pagination.last_page" route-name="user.posts" />
        </div>
      </template>

      <AfrEmptyDataPage v-else :text="emptyTitle" class="journal-empty">
        <template #icon>
          <span class="empty-icon"><DailyPracticeIcon :name="selectedTags.length ? 'search' : 'book'" /></span>
        </template>
        <Link v-if="pageMissing" :href="route('user.posts', { status, tags: selectedTags })" class="empty-link">На первую страницу</Link>
        <Link v-else-if="selectedTags.length" :href="route('user.posts', { status })" class="empty-link">Сбросить теги</Link>
        <Link v-else-if="status" :href="route('user.posts')" class="empty-link">Посмотреть все посты</Link>
        <p v-else class="empty-note">Начните с черновика. Пока вы пишете, его видите только вы.</p>
      </AfrEmptyDataPage>
    </main>
  </MyPostsLayout>
</template>

<style scoped>
.journal { @apply mx-auto w-full max-w-6xl px-3 py-4 text-slate-800 sm:px-6 sm:py-7 lg:px-8; }
.journal-cover {
  @apply relative isolate flex flex-col items-start overflow-hidden rounded-2xl border border-slate-200 px-5 py-5 sm:px-9 sm:py-7;
  background: #f0f3f6;
}
.journal-cover::before {
  content: '';
  position: absolute;
  z-index: -1;
  inset: 0 0 0 auto;
  width: min(81%, 53rem);
  background: url('./writing-desk.webp') right center / cover no-repeat;
  mask-image: linear-gradient(to right, transparent, black 27%);
}
.profile-link { @apply inline-flex min-h-8 items-center gap-2 rounded text-xs font-semibold text-slate-600 hover:text-sky-900 hover:underline; }
.journal-cover h1 {
  @apply mb-5 mt-1 text-[2.4rem] font-bold leading-tight tracking-tight text-sky-950 sm:text-5xl;
}
.write-link { @apply inline-flex min-h-11 items-center gap-2 rounded-lg bg-sky-900 px-4 text-sm font-bold text-white shadow-sm hover:bg-sky-950; }
.write-link svg { @apply size-4; }
.journal-toolbar { @apply mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white p-2; }
.journal-toolbar .journal-filters { @apply ml-auto rounded-none border-0 bg-transparent p-0; }
.list-summary { @apply mb-3 mt-6 flex flex-wrap items-center justify-between gap-2; }
.list-summary p { @apply font-bold text-sky-950; }
.list-summary span { @apply inline-flex items-center gap-1.5 text-xs text-slate-600; }
.list-summary svg { @apply size-4; }
.entries { @apply grid gap-4 lg:grid-cols-2; }
.entries > :only-child { @apply col-span-full; }
.page-controls { @apply mt-5 flex justify-end; }
.journal-empty { @apply mt-4; }
.empty-icon { @apply mb-1 grid size-14 place-items-center rounded-full bg-sky-50 text-sky-800; }
.empty-icon svg { @apply size-7; }
.empty-note { @apply max-w-sm text-sm leading-relaxed text-slate-600; }
.empty-link { @apply inline-flex min-h-11 items-center rounded px-2 text-sm font-semibold text-sky-800 underline underline-offset-4; }
.journal a:focus-visible { @apply outline outline-2 outline-offset-2 outline-sky-700; }
@media (max-width: 639px) {
  .journal-cover h1 { font-size: clamp(2rem, 9.5vw, 2.4rem); }
  .journal-cover::before { width: 65%; mask-image: linear-gradient(to right, transparent 4%, rgb(0 0 0 / 22%) 48%, black); }
  .journal-toolbar { @apply flex-nowrap items-start; }
  .journal-toolbar nav { @apply min-w-0 flex-1; }
  .journal-toolbar .journal-filters { @apply border-l border-slate-200 pl-1; }
}
</style>
