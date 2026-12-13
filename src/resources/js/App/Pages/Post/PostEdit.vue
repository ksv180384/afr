<script setup>
import { Head } from '@inertiajs/vue3';

import MyPostsLayout from '@/App/Layouts/MyPostsLayout.vue';
import PostForm from '@/App/Pages/Post/Components/PostForm.vue';

const props = defineProps({
  authUser: { type: Object, default: null },
  post: { type: Object, default: null },
  availableTags: { type: Array, required: true },
  statuses: { type: Array, default: () => [] },
  errors: { type: Object, default: () => ({}) },
});

const submit = (form) => {
  form.post(route('post.update', { id: props.post.id }), { preserveScroll: 'errors' });
};
</script>

<template>
  <my-posts-layout
    :auth-user="authUser"
  >
    <Head>
      <title>Редактировать пост</title>
      <meta name="description" content="Редактировать пост" />
      <meta property="og:title" content="Редактировать пост" />
      <meta property="og:description" content="Редактировать пост" />
    </Head>

    <post-form
      :post="post"
      :statuses="statuses"
      :available-tags="availableTags"
      :errors="errors"
      @submit="submit"
    />

  </my-posts-layout>
</template>

<style scoped>

</style>
