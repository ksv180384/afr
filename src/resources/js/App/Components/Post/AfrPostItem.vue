<script setup>
import PostTags from '@/App/Components/Post/PostTags.vue';
import PostContent from '@/App/Components/Post/PostContent.vue';
import { Link } from '@inertiajs/vue3';
import AfrAvatar from '@/App/Components/AfrAvatar.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import AfrPostInfoItem from '@/App/Components/Post/AfrPostInfoItem.vue';

defineProps({
  currentUserId: { type: Number, default: null },
  post: { type: Object, required: true },
});
</script>

<template>
<article class="post-item">
  <header class="post-header">
    <h2><Link :href="route('post.show', post.id)">{{ post.title }}</Link></h2>
    <post-tags :tags="post.tags" inline route-name="index" />
  </header>

  <post-content v-if="post.preview" :html="post.preview" :image-count="post.images_count"
    :images-url="post.images_count > 1 ? route('post.images', post.id, false) : null" />

  <footer class="post-footer">
    <div class="post-byline">
      <afr-avatar :src="post.user?.avatar ? post.user.avatar_link : null" :name="post.user?.name"
        :color-key="post.user?.id" aria-hidden="true" class="size-6 text-xs" />
      <span class="author-name">{{ post.user?.name || 'Автор не указан' }}</span>
      <span v-if="post.created" class="post-date" :title="post.created_at">{{ post.created }}</span>
    </div>
    <div class="post-actions">
      <div class="post-stats">
        <afr-post-info-item title="Просмотры">
          <daily-practice-icon name="eye" /><span class="sr-only">Просмотры</span>{{ post.views_count }}
        </afr-post-info-item>
        <afr-post-info-item title="Комментарии">
          <daily-practice-icon name="message" /><span class="sr-only">Комментарии</span>{{ post.comments_count }}
        </afr-post-info-item>
      </div>
      <Link v-if="currentUserId && currentUserId === post.user?.id" :href="route('post.edit', post.id)" class="post-action">
        <daily-practice-icon name="pencil" /> Редактировать
      </Link>
      <Link :href="route('post.show', post.id)" class="post-action font-semibold" :aria-label="'Читать публикацию «' + post.title + '»'">
        Читать <daily-practice-icon name="chevron" />
      </Link>
    </div>
  </footer>
</article>
</template>

<style scoped>
.post-item { @apply grid min-w-0 overflow-hidden rounded-sm border border-sky-100 bg-blue-50; }
.post-header {
  @apply flex flex-wrap items-baseline gap-x-4 gap-y-0.5 border-b border-blue-100 bg-gradient-to-r from-blue-100/60 to-blue-50 px-3 py-2 sm:px-5;
}
.post-content, .post-footer { @apply mx-3 sm:mx-5; }
h2 { @apply min-w-0 text-lg font-semibold leading-snug text-sky-950 sm:text-xl; overflow-wrap: anywhere; }
h2 a:hover, .post-action:hover { @apply text-sky-800 underline underline-offset-4; }
.post-content { @apply min-w-0 py-2 leading-relaxed text-slate-800; }
.post-content :deep(p) { @apply max-w-[80ch] py-1; }
.post-content :deep(img) { max-height: 20rem; object-fit: contain; object-position: left; }
.post-footer { @apply flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-blue-100 text-sm; }
.post-byline { @apply flex min-w-0 max-w-full flex-wrap items-center gap-x-1.5 gap-y-1 py-1 text-xs text-slate-600; }
.author-name { @apply min-w-0 font-semibold text-slate-700; overflow-wrap: anywhere; }
.post-date::before { content: '·'; @apply mr-1.5; }
.post-actions { @apply ml-auto flex max-w-full flex-wrap items-center justify-end gap-x-3; }
.post-stats { @apply flex gap-2.5 text-xs tabular-nums text-slate-600; }
.post-action { @apply inline-flex min-h-11 items-center gap-1 text-sky-800; }
.post-footer :deep(svg) { @apply size-4; }
@media (max-width: 480px) {
  .post-byline { @apply grid grid-cols-[auto_minmax(0,1fr)] gap-y-0; }
  .post-byline .afr-avatar { @apply row-span-2; }
  .post-date::before { content: none; }
}
</style>
