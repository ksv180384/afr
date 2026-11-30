<script setup>
import PostFilters from '@/App/Components/Post/PostFilters.vue';
import Pagination from '@/App/Components/Pagination/Pagination.vue';
import DefaultLayout from '@/App/Layouts/DefaultLayout.vue';
import AfrPostItem from '@/App/Components/Post/AfrPostItem.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';

const props = defineProps({
  availableTags: { type: Array, required: true },
  selectedTags: { type: Array, required: true },
  authUser: { type: Object, default: null },
  words: { type: Array, default: [] },
  proverb: { type: Object, default: {} },
  posts: { type: Array, default: [] },
  paginate: { type: Object, default: {} },
});

const jsonLd = {
  '@context': 'https://schema.org',
  '@type': 'WebSite',
  'name': 'ApprendreFr',
  'url': 'https://apprendrefr.ru',
  'description': 'Изучайте французский язык онлайн: грамматика, уроки, словарь с переводом, транскрипцией и примерами.',
  'inLanguage': 'ru',
};
</script>

<template>
<default-layout :show-daily-practice="true"
  :auth-user="authUser"
  :words="words"
  :proverb="proverb"
>
  <seo-head
    title="Французский язык — изучение, переводы, транскрипция"
    description="Изучайте французский язык онлайн: грамматика, уроки, словарь с переводом, транскрипцией и примерами."
    :json-ld="jsonLd"
  />

  <div class="flex flex-col gap-1">
    <post-filters feed :tags="availableTags" :selected="selectedTags" route-name="index" />
    <template v-for="post in posts" :key="post.id">
      <afr-post-item
        :current-user-id="authUser?.id"
        :post="post"
      />
    </template>
    <p v-if="selectedTags.length && !posts.length" class="rounded bg-sky-50 px-4 py-6 text-center text-slate-600">Постов с выбранными тегами пока нет.</p>
    <div v-if="paginate.last_page > 1" class="flex justify-end">
      <pagination route-name="index" :current-page="paginate.current_page" :last-page="paginate.last_page"
        :total="paginate.total" :per-page="paginate.per_page" />
    </div>
  </div>
</default-layout>
</template>

<style scoped>

</style>
