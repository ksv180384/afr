<script setup>
import PostArticle from '@/App/Components/Post/PostArticle.vue';
import { useForm } from '@inertiajs/vue3';

import DefaultLayout from '@/App/Layouts/DefaultLayout.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import AfrAddComment from '@/App/Components/Comment/AfrAddComment.vue';
import AfrCommentItem from '@/App/Components/Comment/AfrCommentItem.vue';
import AfrInputErrorMessage from '@/App/Components/Form/AfrInputErrorMessage.vue';

const props = defineProps({
  pageSeo: { type: Object, required: true },
  authUser: { type: Object, default: null },
  wordTraining: { type: Object, required: true },
  proverb: { type: Object, default: null },
  post: { type: Object, required: true },
  comments: { type: Array, default: [] },
  errors: { type: Object, required: true },
});

const form = useForm({
  comment: '',
  post_id: props.post.id,
});

const submitComment = () => {
  form.post(route('post-comment.store'), {
    headers: { 'X-Post-Continuation': '1' },
    preserveScroll: true,
    onSuccess: () => form.reset('comment'),
  });
}
</script>

<template>
  <default-layout
    :auth-user="authUser"
    :word-training="wordTraining"
    :proverb="proverb"
  >
    <SeoHead v-bind="pageSeo.head" />

    <div class="flex grow flex-col gap-0.5 bg-sky-50">
      <post-article :post="post" :title="pageSeo.h1" class="border-b border-sky-800 !rounded-b-none" />

      <div v-if="authUser" class="p-2 bg-sky-50 rounded">
        <afr-add-comment
          v-model="form.comment"
          placeholder="Введите текст комментария"
          @submit="submitComment"
        />

        <div v-if="errors" class="mt-2">
          <afr-input-error-message v-for="error in errors">
            {{ error }}
          </afr-input-error-message>
        </div>
      </div>

      <div class="p-2 bg-sky-50 rounded">
        <template v-if="comments.length">
          <afr-comment-item
            v-for="comment in comments"
            :key="comments.id"
            :user="comment.user"
            :comment="comment"
          />
        </template>
      </div>
    </div>
  </default-layout>
</template>
