<script setup>
import { ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import Shell from '@/Admin/Pages/DailySession/Shell.vue';
import AfrPostItem from '@/Admin/Components/Post/AfrPostItem.vue';
import PostFilters from '@/App/Components/Post/PostFilters.vue';
import Pagination from '@/App/Components/Pagination/Pagination.vue';

const props = defineProps({
  availableTags: Array, selectedTags: Array, paginate: Object,
  authUser: Object, posts: Array, postStatuses: Array, pendingPostsCount: Number,
});
const page = usePage();
const update = useForm({ status_id: null });
const updatedPostId = ref(null);

function filterByStatus(status) {
  router.get(route('admin.posts'), { tags: props.selectedTags, status: status || undefined }, { preserveState: true });
}

function changeStatus(postId, statusId) {
  if (update.processing) return;
  updatedPostId.value = postId;
  update.clearErrors();
  update.status_id = statusId;
  update.post(route('admin.post.update-status', postId), { preserveScroll: true });
}
</script>

<template>
  <Shell :auth-user="authUser" title="Посты" heading="Посты" :show-practice-nav="false">
    <template #summary>
      <div class="section-stat"><span>Ожидают подтверждения</span><strong>{{ pendingPostsCount }}</strong></div>
    </template>
    <main class="section-card" aria-labelledby="post-list-heading">
      <div class="section-toolbar">
        <h2 id="post-list-heading">Список постов <span class="list-count">{{ paginate.total }}</span></h2>
        <div class="post-controls">
          <el-select class="status-filter" aria-label="Фильтр по статусу" placeholder="Все статусы"
            :model-value="page.props.query?.status || ''" @change="filterByStatus">
            <el-option value="" label="Все статусы" />
            <el-option v-for="status in postStatuses" :key="status.id" :label="status.title" :value="status.alias" />
          </el-select>
          <PostFilters class="tag-filter" :tags="availableTags" :selected="selectedTags" route-name="admin.posts" />
        </div>
      </div>
      <AfrPostItem v-for="post in posts" :key="post.id" :post="post" :post-statuses="postStatuses"
        :viewer-id="authUser?.id" :status-filter="page.props.query?.status" :disabled="update.processing"
        :saving="update.processing && updatedPostId === post.id"
        :error="updatedPostId === post.id ? update.errors.status_id : ''" @change-status="changeStatus" />
      <p v-if="!posts.length" class="empty">{{ selectedTags.length || page.props.query?.status ? 'Постов с такими фильтрами нет.' : 'Постов пока нет.' }}</p>
      <div v-if="paginate.last_page > 1" class="list-pages">
        <Pagination route-name="admin.posts" :current-page="paginate.current_page" :last-page="paginate.last_page"
          :total="paginate.total" :per-page="paginate.per_page" />
      </div>
    </main>
  </Shell>
</template>

<style scoped>
.list-count { display: inline-block; vertical-align: middle; margin-left: .3rem; padding: .18rem .55rem; border-radius: 1rem; background: var(--practice-accent); color: var(--practice-muted); font-size: .78rem; }
.post-controls, .list-pages { display: flex; flex-wrap: wrap; align-items: center; gap: .55rem; }
.post-controls { max-width: 100%; }
.status-filter { width: 13.5rem; max-width: 100%; }
.tag-filter { max-width: 100%; padding: 0; border: 0; background: transparent; }
.list-pages { justify-content: flex-end; padding-top: .75rem; border-top: 1px solid var(--practice-border); }
.empty { padding: 1.5rem 0; color: var(--practice-muted); text-align: center; }
@container (max-width: 540px) {
  .post-controls { width: 100%; }
  .status-filter { flex: 1 1 10rem; }
}
</style>
