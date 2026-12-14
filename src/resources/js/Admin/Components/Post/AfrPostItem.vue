<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChatDotRound, View } from '@element-plus/icons-vue';
import PostTags from '@/App/Components/Post/PostTags.vue';

const props = defineProps({
  post: { type: Object, required: true }, postStatuses: Array, statusFilter: String,
  viewerId: Number, disabled: Boolean, saving: Boolean, error: String,
});
defineEmits(['changeStatus']);
const canOpen = computed(() => props.post.status?.alias === 'published'
  || (props.post.status?.alias === 'draft' && props.post.user?.id === props.viewerId));
const scheduled = computed(() => props.post.status?.alias === 'scheduled');
const pending = computed(() => props.post.status?.alias === 'under-moderation');
const statusOptions = computed(() => props.postStatuses.filter(status =>
  scheduled.value ? status.alias !== 'published' : status.alias !== 'scheduled'));
</script>

<template>
  <article class="post-row">
    <header class="post-heading">
      <img v-if="post.user?.avatar_link" :src="post.user.avatar_link" alt="" width="44" height="44" loading="lazy" />
      <div class="identity">
        <h3><a v-if="canOpen" :href="route('post.show', post.id)">{{ post.title }}</a><template v-else>{{ post.title }}</template></h3>
        <div v-if="post.user" class="byline">
          <Link :href="route('admin.user.show', post.user.id)">{{ post.user.name }}</Link>
          <span v-if="post.user.rang">· {{ post.user.rang.title }}</span>
        </div>
        <p v-if="post.scheduled_at" class="publication-time">
          {{ pending ? 'Желаемое время публикации' : 'Публикация' }} {{ post.scheduled_at }}
        </p>
      </div>
      <div class="moderation">
        <label :for="'post-status-' + post.id">Статус поста</label>
        <el-select :id="'post-status-' + post.id" :model-value="post.status?.id" :aria-label="'Статус поста «' + post.title + '»'"
          :disabled="disabled" :loading="saving" @change="$emit('changeStatus', post.id, $event)">
          <el-option
            v-for="status in statusOptions"
            :key="status.id"
            :label="pending && status.alias === 'published' ? 'Одобрить' : status.title"
            :value="status.id"
            :disabled="status.alias === 'scheduled'"
          />
        </el-select>
        <span v-if="error" role="alert" class="error">{{ error }}</span>
      </div>
    </header>
    <PostTags :tags="post.tags" route-name="admin.posts" :status="statusFilter" inline />
    <div v-if="post.preview" class="post-content" v-html="post.preview"></div>
    <footer>
      <div class="counts">
        <span><el-icon aria-hidden="true"><View /></el-icon><span class="sr-only">Просмотры: </span>{{ post.views_count }}</span>
        <span><el-icon aria-hidden="true"><ChatDotRound /></el-icon><span class="sr-only">Комментарии: </span>{{ post.comments_count }}</span>
      </div>
      <div class="dates">
        <span :title="post.created_at">Добавлено {{ post.created }}</span>
        <span :title="post.updated_at">Обновлено {{ post.updated }}</span>
      </div>
    </footer>
  </article>
</template>

<style scoped>
.post-row { display: grid; gap: .65rem; min-width: 0; padding: 1.1rem 0; border-top: 1px solid var(--practice-border); }
.post-heading, .byline, footer, .dates, .counts, .counts > span { display: flex; align-items: center; }
.post-heading { gap: .75rem; }
.post-heading img { flex: none; width: 44px; height: 44px; border-radius: .65rem; object-fit: cover; background: var(--practice-accent); }
.identity { min-width: 0; flex: 1; }
h3 { margin: 0; color: var(--practice-ink); font-size: 1.13rem; font-weight: 650; line-height: 1.35; }
h3 a { color: var(--practice-blue-hover); }
a:hover, a:focus-visible { text-decoration: underline; }
.byline { flex-wrap: wrap; gap: .3rem; margin-top: .2rem; color: var(--practice-muted); font-size: .82rem; }
.byline a { color: var(--practice-blue); }
.publication-time { margin: .35rem 0 0; color: var(--practice-ink); font-size: .85rem; font-variant-numeric: tabular-nums; }
.moderation { flex: 0 1 14rem; min-width: 0; }
.moderation label { display: block; margin-bottom: .15rem; color: var(--practice-muted); font-size: .77rem; }
.error { color: var(--el-color-danger-dark-2); font-size: .85rem; }
.post-content { color: var(--practice-ink); line-height: 1.55; }
.post-content :deep(p) { margin: 0; padding: .2rem 0; }
footer { justify-content: space-between; flex-wrap: wrap; gap: .4rem 1rem; color: var(--practice-muted); font-size: .78rem; }
.counts, .dates { flex-wrap: wrap; gap: .25rem .9rem; }
.counts > span { gap: .35rem; }
.counts .el-icon { color: var(--practice-blue); font-size: 1rem; }
@container (max-width: 580px) {
  .post-heading { flex-wrap: wrap; }
  .moderation { flex-basis: 100%; }
  .post-row { padding-block: .9rem; }
}
</style>
