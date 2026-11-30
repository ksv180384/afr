<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrInput from '@/App/Components/Form/AfrInput.vue';
import AfrInputErrorMessage from '@/App/Components/Form/AfrInputErrorMessage.vue';
import AfrSelect from '@/App/Components/Form/Select/AfrSelect.vue';
import AfrOption from '@/App/Components/Form/Select/AfrOption.vue';
import AfrEditor from '@/App/Components/Editor/AfrEditor.vue';
import PostTagPicker from '@/App/Components/Post/PostTagPicker.vue';

const props = defineProps({
  availableTags: { type: Array, required: true },
  listQuery: { type: Object, default: () => ({}) },
  post: { type: Object, default: null },
  statuses: { type: Array, default: () => [] },
  errors: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['submit']);
const titleInput = ref(null);
const bodyEditor = ref(null);
const statusField = ref(null);
const defaultStatus = props.statuses.find(status => status.alias === 'draft');
const initialStatus = props.statuses.find(status => status.id === props.post?.status?.id);
const form = useForm({
  tag_ids: props.post?.tags.map(tag => tag.id) ?? [],
  title: props.post?.title ?? '',
  content: props.post?.content ?? '',
  status_id: initialStatus?.id ?? (props.post ? '' : defaultStatus?.id ?? ''),
});
const tagError = computed(() => Object.entries(props.errors).find(([key]) => key === 'tag_ids' || key.startsWith('tag_ids.'))?.[1]);
const locked = computed(() => props.post?.status?.alias === 'hidden-no-publishing');
const status = computed(() => props.statuses.find(item => String(item.id) === String(form.status_id)));
const postFieldsUnchanged = computed(() => props.post && form.title === props.post.title
  && form.content === props.post.content && String(form.status_id) === String(initialStatus?.id ?? ''));
const tagsChanged = computed(() => props.post && (form.tag_ids.length !== props.post.tags.length
  || props.post.tags.some(tag => !form.tag_ids.includes(tag.id))));
const canSave = computed(() => postFieldsUnchanged.value ? tagsChanged.value : !!status.value);
const submitText = computed(() => {
  if (status.value?.alias === 'draft') return 'Сохранить черновик';
  if (status.value?.alias === 'published' && props.post?.status?.alias !== 'published') return 'Опубликовать';
  return props.post ? 'Сохранить изменения' : 'Сохранить пост';
});

watch(() => props.errors, async errors => {
  await nextTick();
  if (errors.title) titleInput.value?.focus();
  else if (errors.content) bodyEditor.value?.focus();
  else if (errors.status_id) statusField.value?.querySelector('select')?.focus();
});

function submit() {
  if (locked.value || form.processing || !canSave.value) return;
  form.transform(data => {
    if (!props.post) return data;
    const { tag_ids, ...fields } = data;
    if (postFieldsUnchanged.value) return { tag_ids };
    return tagsChanged.value ? data : fields;
  });
  emit('submit', form);
}
</script>

<template>
  <main class="post-compose">
    <header class="mb-5">
      <Link :href="route('user.posts', listQuery)" class="back-link"><span aria-hidden="true">←</span> Мои посты</Link>
      <h1 class="mt-3 text-2xl font-bold tracking-tight text-sky-950 sm:text-3xl">
        {{ post ? 'Редактирование поста' : 'Новый пост' }}
      </h1>
    </header>

    <form class="compose-card" @submit.prevent="submit">
      <div class="space-y-5 p-4 sm:space-y-6 sm:p-6">
        <div>
          <div class="field-heading">
            <label for="post-title">Заголовок</label>
            <span class="text-xs font-normal tabular-nums text-slate-500">{{ form.title.length }} / 255</span>
          </div>
          <afr-input id="post-title" ref="titleInput" v-model="form.title" class="title-field"
            name="title" placeholder="Название поста" required minlength="2" maxlength="255" :readonly="locked"
            :aria-invalid="!!errors.title" :aria-describedby="errors.title ? 'post-title-error' : undefined" />
          <afr-input-error-message v-if="errors.title" id="post-title-error" role="alert">{{ errors.title }}</afr-input-error-message>
        </div>
        <div>
          <div id="post-body-label" class="field-heading">Текст поста</div>
          <afr-editor ref="bodyEditor" v-model="form.content" labelled-by="post-body-label"
            :read-only="locked" :error-id="errors.content ? 'post-body-error' : undefined" />
          <afr-input-error-message v-if="errors.content" id="post-body-error" role="alert">{{ errors.content }}</afr-input-error-message>
        </div>
        <div>
          <div class="field-heading">Теги поста</div>
          <post-tag-picker v-model="form.tag_ids" :tags="availableTags" :disabled="locked" />
          <afr-input-error-message v-if="tagError" role="alert">{{ tagError }}</afr-input-error-message>
        </div>
      </div>

      <footer class="compose-footer">
        <p v-if="locked" class="text-sm text-slate-700">Редактирование закрыто. Статус поста — {{ post.status.title }}.</p>
        <template v-else>
          <div ref="statusField" class="min-w-0">
            <label for="post-status" class="field-heading">Статус публикации</label>
            <afr-select id="post-status" v-model="form.status_id" native class="status-select" name="status_id">
              <afr-option v-if="!form.status_id" label="Выберите статус" value="" disabled />
              <afr-option v-for="item in statuses" :key="item.id" :label="item.title" :value="item.id" />
            </afr-select>
            <p v-if="post?.status && !initialStatus" class="field-note">Сейчас у поста статус «{{ post.status.title }}».</p>
            <p v-if="status?.alias === 'draft'" class="field-note">Черновик виден только вам.</p>
            <p v-else-if="status?.alias === 'published'" class="field-note">Пост будет виден всем читателям.</p>
            <p v-else-if="!statuses.length" class="field-note">Сейчас нет доступных статусов для сохранения.</p>
            <afr-input-error-message v-if="errors.status_id" role="alert">{{ errors.status_id }}</afr-input-error-message>
          </div>
          <afr-button type="success" native-type="submit" class="submit-post" :loading="form.processing" :disabled="!canSave">
            {{ submitText }}
          </afr-button>
        </template>
        <afr-input-error-message v-if="errors.ban || errors.rate" class="sm:col-span-2" role="alert">{{ errors.ban || errors.rate }}</afr-input-error-message>
      </footer>
    </form>
  </main>
</template>

<style scoped>
.post-compose { @apply mx-auto w-full min-w-0 max-w-4xl px-3 py-5 sm:px-6 sm:py-8; }
.back-link { @apply inline-flex items-center gap-2 rounded text-sm font-semibold text-sky-700 hover:underline; }
.compose-card { @apply rounded-xl border border-sky-200 bg-white shadow-sm; }
.field-heading { @apply mb-2 flex items-center justify-between gap-3 text-sm font-bold text-sky-950; }
.title-field :deep(.afr-input) { @apply rounded-lg border-slate-300 focus-within:border-sky-600 focus-within:ring-2 focus-within:ring-sky-100; }
.title-field :deep(input) { @apply min-h-11 border-0 bg-transparent text-lg font-medium focus:ring-0; }
.compose-footer { @apply grid items-center gap-4 rounded-b-xl border-t border-sky-100 bg-sky-50/60 p-4 sm:grid-cols-[1fr_auto] sm:px-6 sm:py-5; }
.status-select { @apply w-full rounded-lg sm:max-w-64; }
.status-select :deep(select) { @apply min-h-10 px-3; }
.field-note { @apply mt-2 text-xs leading-relaxed text-slate-600; }
.submit-post { @apply min-h-11 rounded-lg px-5 font-semibold; }
.submit-post:not(:disabled) { @apply bg-lime-700 text-white hover:bg-lime-800; }
</style>
