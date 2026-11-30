<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
  tags: { type: Array, required: true },
  inline: { type: Boolean, default: false },
  routeName: { type: String, default: null },
  status: { type: String, default: null },
});
</script>

<template>
  <ul v-if="tags.length" class="post-tags" :class="{ 'post-tags--inline': inline }" aria-label="Теги поста">
    <li v-for="tag in tags" :key="tag.id">
      <Link v-if="routeName" class="tag" :title="inline ? tag.title : undefined" :href="route(routeName, { tags: [tag.id], status: status || undefined })"
        :aria-label="'Посты с тегом «' + tag.title + '»'"><span v-if="inline" aria-hidden="true" class="tag-hash">#</span>{{ tag.title }}</Link>
      <span v-else class="tag">{{ tag.title }}</span>
    </li>
  </ul>
</template>

<style scoped>
.post-tags { @apply flex min-w-0 flex-wrap gap-1.5; }
.post-tags li { @apply min-w-0 max-w-full; }
.tag { @apply inline-block max-w-full break-words rounded-full bg-sky-100 px-2.5 py-1 text-xs font-medium leading-4 text-sky-900; }
a.tag { @apply hover:bg-sky-200 focus-visible:outline-sky-700; }
.post-tags--inline { @apply gap-x-3 gap-y-0; }
.post-tags--inline { max-width: 100%; }
.post-tags--inline .tag {
  @apply block truncate bg-transparent p-0 text-[13px] leading-6 text-sky-800 hover:text-sky-950 hover:underline;
  max-width: min(100%, 28ch);
}
.tag-hash { @apply mr-px text-sky-600; }
</style>
