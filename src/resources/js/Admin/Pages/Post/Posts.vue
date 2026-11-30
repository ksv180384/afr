<script setup>
import PostFilters from '@/App/Components/Post/PostFilters.vue';
import Pagination from '@/App/Components/Pagination/Pagination.vue';
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import api from '@/Admin/Services/Api';

import AdminLayout from '@/Admin/Layouts/AdminLayout.vue';
import AfrPostItem from '@/Admin/Components/Post/AfrPostItem.vue';

const props = defineProps({
  availableTags: { type: Array, required: true },
  selectedTags: { type: Array, required: true },
  paginate: { type: Object, required: true },
  authUser: { type: Object, default: null },
  posts: { type: Array, default: [] },
  postStatuses: { type: Array, default: [] },
});

const updatedPostId = ref(0);

const changeStatus = async (postId, params) => {

  try {
    updatedPostId.value = postId;
    const res = await api.post.updateStatus(postId, params);
  }
  catch (e) {
    console.error(e);
  }
  finally {
    updatedPostId.value = 0;
  }
}
</script>

<template>
  <admin-layout
    :auth-user="authUser"
    title="Посты"
  >
    <Head>
      <title>Посты - Панель администратора</title>
      <meta name="description" content="Посты - Добавить статус поста" />
      <meta property="og:title" content="Посты - Добавить статус поста" />
      <meta property="og:description" content="Посты - Добавить статус поста" />
    </Head>

    <div class="flex flex-col gap-4 px-2">
      <post-filters :tags="availableTags" :selected="selectedTags" route-name="admin.posts" />
      <template v-for="post in posts" :key="post.id">
        <afr-post-item
          :post="post"
          :post-statuses="postStatuses"
          :is-updating-status="post.id === updatedPostId"
          @change-status="changeStatus"
        />
      </template>
      <p v-if="selectedTags.length && !posts.length" class="rounded bg-sky-50 px-4 py-6 text-center text-slate-600">Постов с выбранными тегами пока нет.</p>
      <div v-if="paginate.last_page > 1" class="flex justify-end">
        <pagination route-name="admin.posts" :current-page="paginate.current_page" :last-page="paginate.last_page"
          :total="paginate.total" :per-page="paginate.per_page" />
      </div>
    </div>
  </admin-layout>
</template>

<style scoped>

</style>
