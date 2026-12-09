<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import PostTagOptions from './PostTagOptions.vue';

const props = defineProps({
  tags: { type: Array, required: true },
  selected: { type: Array, required: true },
  routeName: { type: String, required: true },
  heading: { type: String, default: 'Публикации' },
  feed: { type: Boolean, default: false },
});
const page = usePage();
const open = ref(false);
const draft = ref({ tags: [] });
const pending = ref(false);
const firstSelected = computed(() => props.tags.find(tag => props.selected.includes(tag.id)));

function show() {
  draft.value = { tags: props.tags.filter(tag => props.selected.includes(tag.id)).map(tag => tag.id) };
  open.value = true;
}
function reset() {
  draft.value = { tags: [] };
}
function apply() {
  const query = { ...page.props.query };
  delete query.page;
  if (draft.value.tags.length) query.tags = draft.value.tags;
  else delete query.tags;
  open.value = false;
  pending.value = true;
  router.get(route(props.routeName), query, {
    preserveScroll: true,
    preserveState: true,
    onFinish: () => { pending.value = false; },
  });
}
</script>

<template>
  <section v-if="feed || tags.length || selected.length" aria-label="Фильтрация постов" class="post-filters" :class="{ 'post-filters--feed': feed }">
    <h1 v-if="feed" class="feed-heading">{{ heading }}</h1>
    <div v-if="tags.length || selected.length" class="filter-controls">
      <p v-if="selected.length" class="filter-summary" aria-live="polite">
        <span v-if="firstSelected" class="truncate" :title="firstSelected.title">{{ firstSelected.title }}</span>
        <span v-else>Выбрано тегов: {{ selected.length }}</span>
        <span v-if="firstSelected && selected.length > 1" class="shrink-0">+{{ selected.length - 1 }}</span>
      </p>
      <afr-button class="filter-trigger" :class="{ active: selected.length }" aria-haspopup="dialog"
        :aria-label="selected.length ? 'Фильтры, выбрано тегов: ' + selected.length : 'Фильтры'"
        :aria-expanded="open" :disabled="pending" @click="show">
        <span class="filter-icon"><DailyPracticeIcon name="settings" /></span>
        <span class="filter-label">Фильтры</span>
        <span v-if="selected.length" class="filter-count" aria-hidden="true">{{ selected.length }}</span>
      </afr-button>
    </div>
    <afr-dialog v-model="open" scroll-body width="32rem">
      <template #header>Фильтры</template>
      <div class="grid gap-5">
        <post-tag-options v-model="draft.tags" :tags="tags" filter />
      </div>
      <template #footer>
        <div class="filter-actions">
          <afr-button text :disabled="!draft.tags.length" @click="reset">Сбросить</afr-button>
          <afr-button class="apply-filters" @click="apply">Показать посты</afr-button>
        </div>
      </template>
    </afr-dialog>
  </section>
</template>

<style scoped>
.post-filters { @apply flex min-w-0 items-center gap-3 rounded border-b border-sky-200 bg-sky-50 px-3 py-1.5 sm:px-4; }
.post-filters--feed { @apply flex-wrap gap-y-1 rounded-sm border border-sky-100 bg-blue-100 px-3 sm:px-5; }
.feed-heading { @apply text-xl font-bold leading-tight text-sky-950 sm:text-2xl; }
.filter-controls { @apply ml-auto flex min-w-0 items-center justify-end gap-2 sm:gap-3; }
.filter-summary { @apply flex min-w-0 max-w-[22rem] items-center gap-1 text-xs font-medium text-slate-600; }
.filter-controls .filter-trigger {
  @apply min-h-9 shrink-0 gap-1.5 rounded-lg border-sky-200 bg-white px-3 text-sm font-semibold text-sky-800 hover:border-sky-400 hover:bg-sky-50;
}
.filter-controls .filter-trigger.active { @apply border-sky-600 bg-sky-100 text-sky-950; }
.post-filters--feed .filter-trigger { @apply rounded; }
.post-filters--feed .filter-trigger:not(.active) { @apply border-blue-200 bg-blue-50 hover:border-sky-400 hover:bg-white; }
.filter-trigger :deep(svg) { @apply m-0 h-4 w-4; }
.filter-icon { @apply inline-flex items-center justify-center; }
.filter-count { @apply hidden; }
.filter-actions { @apply flex items-center justify-between gap-3; }
.filter-actions .apply-filters { @apply min-h-11 rounded-lg border-sky-800 bg-sky-800 px-4 font-semibold text-white hover:bg-sky-900; }
@media (max-width: 639px) {
  .post-filters--feed { @apply flex-nowrap; }
  .post-filters--feed .feed-heading { @apply min-w-0; }
  .filter-label, .filter-summary { @apply sr-only; }
  .filter-controls .filter-trigger,
  .filter-controls .filter-trigger:not(.active) { @apply relative size-11 rounded-full border-0 bg-transparent p-0 text-sky-900; }
  .filter-icon { @apply size-8 rounded-full bg-white/80 ring-1 ring-inset ring-sky-900/10; }
  .active .filter-icon { @apply bg-sky-800 text-white; }
  .filter-count { @apply absolute right-0 top-0 grid min-w-4 place-items-center rounded-full bg-sky-950 px-1 text-[10px] font-bold leading-4 text-white; }
}
</style>
