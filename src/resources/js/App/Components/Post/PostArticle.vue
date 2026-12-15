<script setup>
import PostContent from './PostContent.vue';
import PostTags from './PostTags.vue';

defineProps({
  post: { type: Object, required: true },
  title: { type: String, required: true },
  preview: Boolean,
});
</script>

<template>
  <article class="post-item">
    <header v-if="post.user" class="header-info">
      <div class="header-info-user">
        <img :src="post.user.avatar_link" :alt="post.user.name" loading="lazy" />
        <span class="font-semibold">{{ post.user.name }}</span>
      </div>
      <div v-if="post.created" class="header-info-date" :title="post.created_at">
        {{ post.created }}
      </div>
    </header>

    <component :is="preview ? 'h2' : 'h1'" class="post-title">{{ title }}</component>
    <post-tags :tags="post.tags" :route-name="preview ? null : 'index'" class="mb-3" />
    <post-content :html="post.content" :open-links-in-new-tab="preview" />
  </article>
</template>

<style scoped>
.post-item { @apply rounded bg-sky-50 p-2 text-gray-800; overflow-wrap: anywhere; }
.post-title { @apply mb-2 text-2xl font-medium lg:mb-6 lg:text-3xl; }
.header-info { @apply flex items-center gap-5 text-sm; }
.header-info-user { @apply flex items-center gap-3; }
.header-info-user img { @apply size-9 shrink-0 rounded-full object-cover object-center; }
</style>
