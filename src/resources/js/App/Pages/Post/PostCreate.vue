<script setup>
import { Head } from '@inertiajs/vue3';

import MyPostsLayout from '@/App/Layouts/MyPostsLayout.vue';
import PostForm from '@/App/Pages/Post/Components/PostForm.vue';

const props = defineProps({
  authUser: { type: Object, default: null },
  availableTags: { type: Array, required: true },
  statuses: { type: Array, default: () => [] },
  errors: { type: Object, default: () => ({}) },
});


const submit = (form) => {
  form.post(route('post.store'), { preserveScroll: 'errors' });
};
</script>

<template>
  <my-posts-layout
    :auth-user="authUser"
  >
    <Head>
      <title>Добавить пост</title>
      <meta name="description" content="Добавить пост" />
      <meta property="og:title" content="Добавить пост" />
      <meta property="og:description" content="Добавить пост" />
    </Head>

    <post-form
      :statuses="statuses"
      :available-tags="availableTags"
      :errors="errors"
      @submit="submit"
    />

  </my-posts-layout>
</template>

<style scoped>

</style>
