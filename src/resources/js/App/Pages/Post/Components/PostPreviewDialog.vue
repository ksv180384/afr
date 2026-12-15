<script setup>
import axios from 'axios';
import { ref, watch } from 'vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import PostArticle from '@/App/Components/Post/PostArticle.vue';

const open = defineModel({ type: Boolean, required: true });
const props = defineProps({
  title: { type: String, required: true },
  content: { type: String, required: true },
  tags: { type: Array, required: true },
  user: { type: Object, default: null },
});
const html = ref(null);
const error = ref('');

watch(open, async (visible, _, onCleanup) => {
  if (!visible) return;
  error.value = '';
  html.value = null;
  if (!props.content || props.content === '<p></p>') {
    html.value = '';
    return;
  }

  const controller = new AbortController();
  onCleanup(() => controller.abort());
  try {
    const { data } = await axios.post(route('post.preview', {}, false), { content: props.content }, {
      signal: controller.signal, timeout: 15000,
    });
    if (typeof data?.content !== 'string') throw new Error();
    html.value = data.content;
  } catch (e) {
    if (controller.signal.aborted) return;
    error.value = e.response?.data?.errors?.content?.[0]
      ?? (e.response?.status === 429
        ? 'Слишком много запросов. Повторите предпросмотр через минуту.'
        : 'Не удалось загрузить предпросмотр. Попробуйте ещё раз.');
  }
});
</script>

<template>
  <afr-dialog v-model="open" scroll-body width="72.5rem" class-style="post-preview">
    <template #header>Предпросмотр поста</template>
    <p v-if="error" role="alert" class="p-4 text-rose-800">{{ error }}</p>
    <p v-else-if="html === null" role="status" class="p-4">Загружаем предпросмотр…</p>
    <p v-else-if="!html && !title.trim() && !tags.length" class="p-4">Добавьте заголовок или текст поста.</p>
    <post-article v-else preview :title="title.trim() || 'Без заголовка'" :post="{ user, tags, content: html }" />
  </afr-dialog>
</template>

<style>
.post-preview .dialog-scroll {
  @apply bg-sky-50;
  padding: 0 env(safe-area-inset-right, 0px) env(safe-area-inset-bottom, 0px) env(safe-area-inset-left, 0px);
}
</style>
