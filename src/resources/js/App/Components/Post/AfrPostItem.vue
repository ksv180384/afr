<script setup>
import PostTags from '@/App/Components/Post/PostTags.vue';
import { Link } from '@inertiajs/vue3';
import { Icon } from '@iconify/vue';

import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrPostInfoItem from '@/App/Components/Post/AfrPostInfoItem.vue';

defineProps({
  currentUserId: { type: Number, default: null },
  post: { type: Object, default: {} },
});
</script>

<template>
<article class="post-item">
  <header>
    <div class="header-info">
      <div class="header-info-user">
        <img :src="post.user.avatar_link" :alt="post.user.name" loading="lazy" />
        <div class="min-w-0 flex-1">
          <h2>
            <Link
              :href="route('post.show', { id: post.id })"
              class="text-sky-800"
            >
              {{ post.title }}
            </Link>
          </h2>
          <div class="post-byline">
            <div class="author-date">
              <Link :href="route('user.show', { id: post.user.id })">{{ post.user.name }}</Link>
              <span class="header-info-date" :title="post.created_at">{{ post.created }}</span>
            </div>
            <post-tags :tags="post.tags" inline route-name="index" />
          </div>
        </div>
      </div>
    </div>
  </header>

  <div v-html="post.preview" class="post-content"></div>

  <div class="post-footer">
    <div class="flex gap-5 text-sky-800">
      <afr-post-info-item>
        <Icon icon="mdi:show" width="18" height="18" /> {{ post.views_count }}
      </afr-post-info-item>

      <afr-post-info-item>
        <Icon icon="mdi:comments-text-outline" width="18" height="18" /> {{ post.comments_count }}
      </afr-post-info-item>
    </div>
    <div>
      <template v-if="currentUserId === post.user.id">
        <Link :href="route('post.edit', { id: post.id })">
          <afr-button class="flex gap-2" size="small" title="Редактировать">
            <Icon icon="lucide:edit" width="18" height="18" /> Редактировать
          </afr-button>
        </Link>
      </template>
    </div>
  </div>
</article>
</template>

<style scoped>
.post-item{
  @apply min-w-0 rounded bg-sky-50 p-3 shadow sm:p-4;
}

.post-item header{
  @apply mb-4;
}

.post-item header h2 { overflow-wrap: anywhere; }

.post-item header h2 a{
  @apply text-2xl font-semibold;
}

.header-info{
  @apply flex items-center gap-5 text-sm;
}

.header-info-user { @apply flex min-w-0 flex-1 items-center gap-3 sm:gap-4; }

.header-info-user img{
  @apply shrink-0 rounded-md w-[52px] h-[68px] object-cover object-center;
}

.post-byline { @apply mt-1 flex flex-wrap items-center gap-x-4 text-[13px] leading-6; }
.author-date { @apply flex min-w-0 flex-wrap items-baseline gap-x-2; }
.author-date a { @apply break-words font-semibold text-sky-900; overflow-wrap: anywhere; }
.header-info-date { @apply text-slate-600; }
.header-info-date::before { content: '·'; @apply mr-2 text-slate-400; }
@media (max-width: 640px) {
  .header-info-user { @apply items-start; }
  .post-byline { @apply flex-col items-start; }
}

.post-footer{
  @apply flex justify-between border-t border-blue-200 pt-2 mt-2;
}
</style>
