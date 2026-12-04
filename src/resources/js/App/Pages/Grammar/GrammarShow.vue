<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

import MiniLayout from '@/App/Layouts/MiniLayout.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import AfrMenuFullPage from '@/App/Components/Menu/MenuFullPage/AfrMenuFullPage.vue';
import AfrMenuFullPageItem from '@/App/Components/Menu/MenuFullPage/AfrMenuFullPageItem.vue';
import GrammarPractice from '@/App/Components/Grammar/GrammarPractice.vue';

const props = defineProps({
  authUser: { type: Object, default: null },
  menu: { type: Array, default: [] },
  grammarContent: { type: Object, default: {} },
  exercises: { type: Array, default: () => [] },
});

const subMenu = computed(() => props.menu.map(item => ({
  ...item,
  href: route('grammar.show', { id: item.id }),
  is_active: route().current('grammar.show', { id: item.id })
})));

const titlePage = computed(() => `${props.grammarContent.title} - грамматика французского языка`);
const currentUrl = computed(() => typeof window === 'undefined' ? 'https://apprendrefr.ru' : window.location.href);

const jsonLd = computed(() => [
  {
    '@context': 'https://schema.org',
    '@type': 'Article',
    '@id': `${currentUrl.value}#article`,
    'headline': props.grammarContent.title,
    'description': props.grammarContent.description,
    'inLanguage': 'ru',
    'mainEntityOfPage': currentUrl.value,
    'url': currentUrl.value,
    'isPartOf': {
      '@type': 'WebSite',
      'name': 'ApprendreFr',
      'url': 'https://apprendrefr.ru',
    },
  },
  {
    '@context': 'https://schema.org',
    '@type': 'BreadcrumbList',
    '@id': `${currentUrl.value}#breadcrumbs`,
    'itemListElement': [
      { '@type': 'ListItem', 'position': 1, 'name': 'Главная', 'item': 'https://apprendrefr.ru' },
      { '@type': 'ListItem', 'position': 2, 'name': 'Грамматика', 'item': 'https://apprendrefr.ru/grammar' },
      { '@type': 'ListItem', 'position': 3, 'name': props.grammarContent.title, 'item': currentUrl.value },
    ],
  },
]);
</script>

<template>
  <mini-layout
    :auth-user="authUser"
    :sub-menu="subMenu"
  >
    <seo-head
      :title="titlePage"
      :description="grammarContent.description"
      :json-ld="jsonLd"
    />

    <main class="grammar-reader">
      <nav class="grammar-menu" aria-label="Темы грамматики">
        <afr-menu-full-page variant="contents">
          <afr-menu-full-page-item
            v-for="menuItem in subMenu"
            :key="menuItem.id"
            :href="menuItem.href"
            :title="menuItem.title"
            :is-active="menuItem.is_active"
          >
            {{ menuItem.title }}
          </afr-menu-full-page-item>
        </afr-menu-full-page>
      </nav>

      <article class="grammar-article">
        <header class="grammar-heading">
          <Link class="grammar-back" :href="route('grammar')">Грамматика</Link>
          <h1>{{ grammarContent.title }}</h1>
        </header>
        <div class="grammar-prose" v-html="grammarContent.content"></div>
        <grammar-practice
          v-if="exercises.length"
          :key="grammarContent.id"
          :title="grammarContent.title"
          :rules="exercises"
        />
      </article>
    </main>
  </mini-layout>
</template>

<style scoped>
.grammar-reader {
  @apply mx-auto grid max-w-6xl items-start gap-5 px-2 py-3 sm:px-6 sm:py-6 lg:grid-cols-[16rem_minmax(0,1fr)];
}

.grammar-menu {
  @apply sticky top-[4.5rem] hidden overflow-y-auto rounded-xl border border-sky-200 bg-white p-2 lg:block;
  max-height: calc(100dvh - 5.5rem);
}

.grammar-article {
  @apply mx-auto w-full min-w-0 max-w-[52rem] rounded-xl border border-sky-200 bg-white px-4 pb-8 pt-3 text-slate-800 sm:px-8 sm:pb-10 sm:pt-5;
  container-type: inline-size;
}

.grammar-heading {
  @apply mb-5 border-b border-sky-100 pb-4;
}

.grammar-back {
  @apply inline-flex min-h-11 items-center gap-2 rounded text-sm font-semibold text-sky-700 hover:underline focus-visible:outline-sky-700;
}

.grammar-back::before {
  content: '';
  @apply size-2 rotate-45 border-b-2 border-l-2 border-current;
}

.grammar-heading h1 {
  font-size: clamp(1.6rem, 3vw, 2.25rem);
  @apply font-bold leading-tight tracking-tight text-sky-950;
}

.grammar-prose {
  @apply leading-7;
  overflow-wrap: anywhere;
}

.grammar-prose :deep(:is(p, div, table)) {
  margin-block: .85rem;
}

.grammar-prose :deep(p:empty) {
  display: none;
}

.grammar-prose :deep(.zagolovki2) {
  @apply font-semibold text-sky-950;
}

.grammar-prose :deep(.Pervod) {
  @apply text-emerald-800;
}

.grammar-prose :deep(:is(h2, h3)) {
  @apply mb-2 mt-8 text-left text-xl font-bold leading-snug text-sky-950;
}

.grammar-prose :deep(:is(.prim_gramm2, .prim_gramm, .prim_gramm + :is(div, span), div[align="center"])) {
  @apply block rounded-lg border-l-[3px] border-sky-300 bg-sky-50 px-3 py-2 text-left sm:px-4;
  line-height: 1.8 !important;
}

.grammar-prose :deep(div[align="center"]:has(+ div[align="center"])) {
  @apply mb-0 rounded-b-none;
}

.grammar-prose :deep(div[align="center"] + div[align="center"]) {
  @apply mt-0 rounded-t-none border-t border-t-sky-100;
}

@container (max-width: 38.99rem) {
  /* These legacy rows separate the two forms with nonbreaking spaces. */
  .grammar-prose :deep(div[align="center"] > .Pervod:has(~ .Pervod)::after) {
    content: '';
    display: block;
  }
}

@container (min-width: 39rem) {
  .grammar-prose :deep(.prim_gramm:has(+ :is(div, span))),
  .grammar-prose :deep(.prim_gramm + :is(div, span)) {
    display: table-cell;
    width: 50cqw;
    vertical-align: top;
  }
}

/* Older articles store borders and cell padding inline. Keep scrolling inside the table. */
.grammar-prose :deep(table) {
  display: block;
  max-width: 100%;
  overflow-x: auto;
  border: 0 !important;
  @apply rounded-lg text-sm;
}

.grammar-prose :deep(tbody) {
  display: table;
  width: 100%;
  border-collapse: collapse;
}

.grammar-prose :deep(:is(th, td)) {
  padding: .5rem .75rem !important;
  border: 1px solid #cbdde8 !important;
  @apply text-center;
  overflow-wrap: normal;
}

.grammar-prose :deep(th),
.grammar-prose :deep(tr:first-child > td),
.grammar-prose :deep(tr:has(> td[colspan]) + tr > td) {
  @apply bg-sky-100 font-semibold text-sky-950;
}

.grammar-prose :deep(tr:not(:first-child) > td[rowspan]) {
  @apply bg-slate-50 font-semibold;
}
</style>
