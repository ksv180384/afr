<script setup>
import axios from 'axios';
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import PostTags from '@/App/Components/Post/PostTags.vue';
import PostContent from '@/App/Components/Post/PostContent.vue';
import { Link } from '@inertiajs/vue3';
import AfrAvatar from '@/App/Components/AfrAvatar.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import AfrPostInfoItem from '@/App/Components/Post/AfrPostInfoItem.vue';

const props = defineProps({
  currentUserId: { type: Number, default: null },
  post: { type: Object, required: true },
});

const article = ref(null);
const expanded = ref(false);
const loading = ref(false);
const resizing = ref(false);
const viewsCount = ref(null);
const error = ref('');
const fullContent = ref(null);
const postHeaders = computed(() => fullContent.value === null ? {} : { 'X-Post-Continuation': '1' });
let request;
let previewHeight;
let previewContentHeight;
let previewScroll;

onBeforeUnmount(() => request?.abort());

async function loadContent() {
  loading.value = true;
  request = new AbortController();
  try {
    const { data } = await axios.get(route('post.content', props.post.id, false), { signal: request.signal });
    if (request.signal.aborted) return;
    if (typeof data?.content !== 'string') throw new Error('Invalid post content');
    fullContent.value = data.content;
    viewsCount.value = data.views_count;
    error.value = '';
  } catch (failure) {
    if (!request.signal.aborted) {
      error.value = failure.response?.status === 404
        ? 'Публикация больше недоступна.'
        : 'Не удалось загрузить пост. Нажмите «Читать» ещё раз.';
    }
  } finally {
    request = null;
    loading.value = false;
  }
}

function resizeCard(node, from, to, returnY) {
  const startY = window.scrollY;
  const scrollDistance = (returnY ?? startY) - startY;
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || (from === to && !scrollDistance)) return;

  // Use one timeline so the footer and the viewport move together on collapse.
  node.style.height = from + 'px';
  return new Promise(resolve => {
    let start;
    function frame(time) {
      if (!node.isConnected) return resolve();
      start ??= time;
      const t = Math.min(1, (time - start) / 200);
      const progress = t * t * (3 - 2 * t);
      node.style.height = from + (to - from) * progress + 'px';
      if (scrollDistance) window.scrollTo({ top: startY + scrollDistance * progress, behavior: 'instant' });
      if (t < 1) window.requestAnimationFrame(frame);
      else resolve();
    }
    window.requestAnimationFrame(frame);
  });
}

async function toggleContent() {
  if (loading.value || resizing.value) return;
  const opening = !expanded.value;
  if (opening) previewScroll = window.scrollY;
  if (fullContent.value === null) await loadContent();
  const node = article.value;
  if (fullContent.value === null || !node) return;

  resizing.value = true;
  const height = node.getBoundingClientRect().height;
  if (opening) {
    previewHeight = height;
    // On small screens the second action can add another row to the footer.
    previewContentHeight = node.querySelector('.post-content')?.getBoundingClientRect().height ?? 0;
    expanded.value = true;
    await nextTick();
    // Reveal the visible part at the same pace even for very long articles.
    const target = Math.min(node.getBoundingClientRect().height, height + window.innerHeight);
    await resizeCard(node, height, target);
  } else {
    // Keep the complete article visible until the last frame.
    await resizeCard(node, height, previewHeight, previewScroll);
    expanded.value = false;
  }
  node.style.height = '';
  resizing.value = false;
  await nextTick();
  if (!opening && node.isConnected && window.scrollY !== previewScroll) {
    window.scrollTo({ top: previewScroll, behavior: 'instant' });
  }
}
</script>

<template>
<article ref="article" class="post-item" :class="{ 'is-resizing': resizing }"
  :style="resizing && { '--preview-height': previewContentHeight + 'px' }">
  <header class="post-header">
    <h2><Link :href="route('post.show', post.id)" :headers="postHeaders">{{ post.title }}</Link></h2>
    <post-tags :tags="post.tags" inline route-name="index" />
  </header>

  <post-content v-if="expanded || post.preview" :id="'post-content-' + post.id"
    :html="expanded ? fullContent : post.preview" :image-count="expanded ? 0 : post.images_count"
    :images-url="!expanded && post.images_count > 1 ? route('post.images', post.id, false) : null" />

  <footer class="post-footer" :class="{ 'is-expanded': expanded }">
    <div class="post-byline">
      <afr-avatar :src="post.user?.avatar ? post.user.avatar_link : null" :name="post.user?.name"
        :color-key="post.user?.id" aria-hidden="true" class="size-6 text-xs" />
      <span class="author-name">{{ post.user?.name || 'Автор не указан' }}</span>
      <span v-if="post.created" class="post-date" :title="post.created_at">{{ post.created }}</span>
    </div>
    <div class="post-actions">
      <div class="post-stats">
        <afr-post-info-item title="Просмотры">
          <daily-practice-icon name="eye" /><span class="sr-only">Просмотры</span>{{ viewsCount ?? post.views_count }}
        </afr-post-info-item>
        <afr-post-info-item title="Комментарии">
          <daily-practice-icon name="message" /><span class="sr-only">Комментарии</span>{{ post.comments_count }}
        </afr-post-info-item>
      </div>
      <Link v-if="currentUserId && currentUserId === post.user?.id" :href="route('post.edit', post.id)" class="post-action">
        <daily-practice-icon name="pencil" /> Редактировать
      </Link>
      <div class="post-reading">
        <Link v-if="expanded" :href="route('post.show', post.id)" :headers="postHeaders" class="post-action font-semibold"
          :aria-label="'Перейти к публикации «' + post.title + '»'">
          Перейти <daily-practice-icon name="chevron" />
        </Link>
        <afr-button text class="post-action post-toggle" :class="{ 'font-semibold': !expanded }"
          :aria-label="(expanded ? 'Свернуть' : 'Читать') + ' публикацию «' + post.title + '»'"
          :aria-expanded="expanded" :aria-controls="'post-content-' + post.id"
          :aria-busy="loading" :aria-disabled="loading || resizing" @click="toggleContent">
          {{ expanded ? 'Свернуть' : 'Читать' }}
          <daily-practice-icon v-if="loading" name="reset" class="motion-safe:animate-spin" />
          <daily-practice-icon v-else name="chevron" :class="expanded ? '-rotate-90' : 'rotate-90'" />
        </afr-button>
      </div>
    </div>
    <p v-if="error" class="w-full pb-2 text-right text-sm text-red-700" role="alert">{{ error }}</p>
  </footer>
</article>
</template>

<style scoped>
.post-item { @apply grid min-w-0 overflow-hidden rounded-sm border border-sky-100 bg-blue-50; }
.post-item.is-resizing { grid-template-rows: auto minmax(var(--preview-height), 1fr) auto; }
.is-resizing .post-content { overflow: clip; }
.post-header {
  @apply flex flex-wrap items-baseline gap-x-4 gap-y-0.5 border-b border-blue-100 bg-gradient-to-r from-blue-100/60 to-blue-50 px-3 py-2 sm:px-5;
}
.post-content, .post-footer { @apply mx-3 sm:mx-5; }
h2 { @apply min-w-0 text-lg font-semibold leading-snug text-sky-950 sm:text-xl; overflow-wrap: anywhere; }
h2 a:hover, .post-action:hover { @apply text-sky-800 underline underline-offset-4; }
.post-content { @apply min-w-0 py-2 leading-relaxed text-slate-800; }
.post-content :deep(p) { @apply max-w-[80ch] py-1; }
.post-content :deep(img) { max-height: 40rem; object-fit: contain; object-position: left; }
.post-footer { @apply flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-blue-100 text-sm; overflow-anchor: none; }
.post-byline { @apply flex min-w-0 max-w-full flex-wrap items-center gap-x-1.5 gap-y-1 py-1 text-xs text-slate-600; }
.author-name { @apply min-w-0 font-semibold text-slate-700; overflow-wrap: anywhere; }
.post-date::before { content: '·'; @apply mr-1.5; }
.post-actions { @apply ml-auto flex max-w-full flex-wrap items-center justify-end gap-x-3; }
.post-stats { @apply flex gap-2.5 text-xs tabular-nums text-slate-600; }
.post-action { @apply inline-flex min-h-11 items-center gap-1 text-sky-800; }
.post-reading { @apply flex items-center gap-3; }
.post-actions .post-reading .post-toggle { @apply border-0 p-0 text-sm text-sky-800; }
.post-toggle[aria-busy="true"] { @apply cursor-wait; }
.post-toggle :deep(svg) { @apply m-0; }
.post-action:focus-visible { @apply rounded-sm outline outline-2 outline-sky-700; }
.post-footer :deep(svg) { @apply size-4; }
@media (max-width: 480px) {
  .is-expanded .post-actions { display: contents; }
  .is-expanded .post-stats, .is-expanded .post-reading { margin-left: auto; }
  .post-byline { @apply grid grid-cols-[auto_minmax(0,1fr)] gap-y-0; }
  .post-byline .afr-avatar { @apply row-span-2; }
  .post-date::before { content: none; }
}
</style>
