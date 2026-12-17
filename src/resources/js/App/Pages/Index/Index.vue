<script setup>
import PostFilters from '@/App/Components/Post/PostFilters.vue';
import Pagination from '@/App/Components/Pagination/Pagination.vue';
import DefaultLayout from '@/App/Layouts/DefaultLayout.vue';
import AfrPostItem from '@/App/Components/Post/AfrPostItem.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';

defineProps({
  pageSeo: { type: Object, required: true },
  availableTags: { type: Array, required: true },
  selectedTags: { type: Array, required: true },
  authUser: { type: Object, default: null },
  wordTraining: { type: Object, required: true },
  proverb: { type: Object, default: {} },
  posts: { type: Array, required: true },
  paginate: { type: Object, required: true },
});
</script>

<template>
<default-layout class="home-layout" show-daily-practice
  :auth-user="authUser"
  :word-training="wordTraining"
  :proverb="proverb"
>
  <SeoHead v-bind="pageSeo.head" />

  <main class="post-feed">
    <post-filters feed :heading="pageSeo.h1" :tags="availableTags" :selected="selectedTags" route-name="index" />
    <afr-post-item v-for="post in posts" :key="post.id" :current-user-id="authUser?.id" :post="post" />
    <p v-if="!posts.length" class="feed-empty">
      {{ paginate.current_page > 1 ? 'На этой странице нет постов.' : selectedTags.length ? 'Постов с выбранными тегами пока нет.' : 'Публикаций пока нет.' }}
    </p>
    <pagination route-name="index" :current-page="paginate.current_page" :has-more="paginate.has_more" />
  </main>
</default-layout>
</template>

<style scoped>
.post-feed { @apply grid min-w-0 gap-1; }
.feed-empty { @apply rounded-sm border border-sky-100 bg-blue-50 px-4 py-8 text-center text-sm text-slate-600; }
</style>
