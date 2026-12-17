<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import { bookProgress, clock } from './reading.js';
import { useBookmark } from './useBookmark.js';

const props = defineProps({ userId: Number, book: { type: Object, required: true } });
const { mark, error } = useBookmark(props.userId, props.book);
const progress = computed(() => bookProgress(props.book, mark.value));
const start = computed(() => route('books.read', [props.book.slug, props.book.chapters[0].number]));
const resume = computed(() => route('books.read', { slug: props.book.slug, number: mark.value.number, resume: 1 }));
</script>

<template>
  <div v-if="mark" class="progress">
    <div class="position">
      <daily-practice-icon name="bookmark" />
      <span class="min-w-0 break-words">Глава «{{ progress.chapter.chapter }}»</span>
      <span class="shrink-0 tabular-nums">· {{ clock(mark.ms) }}</span>
    </div>
    <progress :value="progress.elapsed" :max="progress.duration" :aria-label="'Прогресс чтения книги «' + book.title + '»'" />
    <p>Прослушано {{ clock(progress.elapsed) }} из {{ clock(progress.duration) }}</p>
  </div>
  <p v-else class="my-2 flex items-center gap-2 text-sm text-slate-600">
    <daily-practice-icon name="headphones" class="h-5 w-5" />
    {{ clock(progress.duration) }} · Перевод и произношение
  </p>
  <p v-if="error" role="status" class="my-1 text-sm text-amber-800">{{ error }}</p>
  <div class="actions">
    <Link v-if="mark" class="open resume" :href="resume" :aria-label="'Продолжить «' + book.title + '»'">
      <daily-practice-icon name="play" /> Продолжить
    </Link>
    <Link :href="start" :class="mark ? 'restart' : 'open'">{{ mark ? 'С начала' : 'Читать и слушать' }}</Link>
  </div>
</template>

<style scoped>
.progress { @apply my-2 grid gap-2 text-sm text-sky-800; }
.position { @apply flex items-center gap-2 font-semibold; }
.position svg { width:17px; height:17px; fill:currentColor; }
.progress progress { @apply h-1.5 w-full appearance-none overflow-hidden rounded-full border-0 bg-sky-100; }
.progress progress::-webkit-progress-bar { @apply bg-sky-100; }
.progress progress::-webkit-progress-value { @apply rounded-full bg-sky-600; }
.progress progress::-moz-progress-bar { @apply rounded-full bg-sky-600; }
.progress p { @apply text-xs tabular-nums text-slate-600; }
.actions { @apply flex flex-wrap items-center gap-2 text-sm font-semibold; }
.actions a { @apply inline-flex min-h-11 items-center gap-2 rounded-lg; }
.open { @apply bg-sky-700 px-4 text-white hover:bg-sky-800; }
.open svg { width:16px; height:16px; fill:currentColor; }
.restart { @apply px-2 text-sky-800 hover:bg-sky-50 hover:underline; }
</style>
