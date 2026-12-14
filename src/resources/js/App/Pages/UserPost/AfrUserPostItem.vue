<script setup>
import { computed, inject } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import AfrPostInfoItem from '@/App/Components/Post/AfrPostInfoItem.vue';
import PostTags from '@/App/Components/Post/PostTags.vue';
import PostContent from '@/App/Components/Post/PostContent.vue';

const props = defineProps({
  currentUserId: { type: Number, required: true },
  post: { type: Object, required: true },
});
const page = usePage();
const route = inject('route');
const owned = computed(() => props.currentUserId === props.post.user?.id);
const locked = computed(() => props.post.status?.alias === 'hidden-no-publishing');
const editUrl = computed(() => route('user.post.edit', {
  id: props.post.id,
  page: page.props.query?.page,
  status: page.props.query?.status,
  tags: page.props.query?.tags,
}));
const titleUrl = computed(() => {
  if (['published', 'draft'].includes(props.post.status?.alias)) return route('post.show', props.post.id);
  return owned.value ? editUrl.value : null;
});
</script>

<template>
  <article class="entry">
    <header class="entry-header">
      <div class="entry-meta">
        <span class="status" :data-status="post.status?.alias">{{ post.status?.title || 'Без статуса' }}</span>
        <span v-if="post.updated_at || post.created_at" class="entry-date"
          :title="post.updated_at ? 'Обновлён ' + post.updated_at : 'Создан ' + post.created_at">
          {{ post.updated_at || post.created_at }}
        </span>
      </div>
      <p v-if="post.scheduled_at" class="schedule">
        <DailyPracticeIcon name="clock" />
        {{ post.status?.alias === 'under-moderation' ? 'Желаемое время' : 'Публикация' }} {{ post.scheduled_at }}
      </p>
      <h2>
        <Link v-if="titleUrl" :href="titleUrl">{{ post.title }}</Link>
        <template v-else>{{ post.title }}</template>
      </h2>
      <PostTags :tags="post.tags" route-name="user.posts" :status="page.props.query?.status" class="mt-2.5" />
    </header>

    <post-content v-if="post.preview" class="entry-preview" :html="post.preview" :image-count="post.images_count"
      :images-url="post.images_count > 1 ? route('post.images', post.id, false) : null" />

    <footer>
      <div class="entry-stats">
        <AfrPostInfoItem title="Просмотры">
          <DailyPracticeIcon name="eye" /><span class="sr-only">Просмотры</span>{{ post.views_count }}
        </AfrPostInfoItem>
        <AfrPostInfoItem title="Комментарии">
          <DailyPracticeIcon name="message" /><span class="sr-only">Комментарии</span>{{ post.comments_count }}
        </AfrPostInfoItem>
      </div>
      <Link v-if="owned" :href="editUrl" class="entry-action">
        <DailyPracticeIcon :name="locked ? 'lock' : 'pencil'" />
        {{ locked ? 'Посмотреть' : 'Редактировать' }}
      </Link>
    </footer>
  </article>
</template>

<style scoped>
.entry { @apply flex min-w-0 flex-col rounded-xl border border-slate-200 bg-white px-4 shadow-sm sm:px-5; }
.entry-header { @apply py-4; }
.entry-meta { @apply mb-3 flex flex-wrap items-center justify-between gap-2; }
.status { @apply inline-flex max-w-full items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700; overflow-wrap: anywhere; }
.status::before { content: ''; @apply size-1.5 shrink-0 rounded-full bg-current; }
.status[data-status="published"] { @apply bg-emerald-50 text-emerald-800; }
.status[data-status="draft"] { @apply bg-amber-50 text-amber-900; }
.status[data-status="under-moderation"] { @apply bg-blue-50 text-blue-800; }
.status[data-status="scheduled"] { @apply bg-violet-50 text-violet-800; }
.schedule { @apply mb-2 flex items-center gap-1.5 text-sm font-medium tabular-nums text-slate-700; }
.schedule svg { @apply size-4 shrink-0; }
.entry-date { @apply text-xs tabular-nums text-slate-500; }
h2 { @apply text-xl font-bold leading-snug tracking-tight text-sky-950; overflow-wrap: anywhere; }
h2 a:hover { @apply text-sky-800 underline underline-offset-4; }
.entry-preview { @apply min-w-0 border-t border-slate-200 py-4 text-sm leading-relaxed text-slate-700; }
.entry-preview :deep(p) { @apply py-0.5; }
.entry-preview :deep(img) { @apply my-1 max-h-48 rounded object-contain object-left; }
footer { @apply mt-auto flex flex-wrap items-center justify-between gap-x-3 py-1.5; }
.entry-preview + footer { @apply border-t border-slate-100; }
.entry-stats { @apply flex items-center gap-4 text-xs tabular-nums text-slate-600; }
.entry-stats svg, .entry-action svg { @apply size-4; }
.entry-action { @apply inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-semibold text-sky-800 hover:bg-sky-50; }
.entry a:focus-visible { @apply outline outline-2 outline-offset-2 outline-sky-700; }
</style>

