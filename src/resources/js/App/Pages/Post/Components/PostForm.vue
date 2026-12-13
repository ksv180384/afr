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
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';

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
const saveNote = computed(() => {
  if (form.processing) return 'Сохраняем…';
  if (!props.post) return '';
  if (!postFieldsUnchanged.value || tagsChanged.value) return 'Есть несохранённые изменения';
  return props.post.updated_at ? 'Сохранено ' + props.post.updated_at : 'Изменений нет';
});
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
    <header class="compose-header">
      <Link :href="route('user.posts', listQuery)" class="back-link"><span aria-hidden="true">←</span> Мои посты</Link>
      <h1>
        {{ locked ? 'Просмотр поста' : post ? 'Редактирование поста' : 'Новый пост' }}
      </h1>
    </header>

    <form class="compose-form" @submit.prevent="submit">
      <div class="writing-card">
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
      </div>

      <section class="publish-card" aria-labelledby="publication-heading">
        <h2 id="publication-heading">Публикация</h2>
        <p v-if="locked" class="locked-note">
          <DailyPracticeIcon name="lock" />
          <span>Редактирование закрыто. Статус поста — «{{ post.status.title }}».</span>
        </p>
        <div v-else ref="statusField" class="min-w-0">
          <label for="post-status" class="field-heading">Статус</label>
          <afr-select id="post-status" v-model="form.status_id" native class="status-select" name="status_id" :disabled="!statuses.length">
            <afr-option v-if="!form.status_id" label="Выберите статус" value="" disabled />
            <afr-option v-for="item in statuses" :key="item.id" :label="item.title" :value="item.id" />
          </afr-select>
          <p v-if="post?.status && !initialStatus" class="field-note">Сейчас у поста статус «{{ post.status.title }}».</p>
          <p v-if="status?.alias === 'draft'" class="field-note">Черновик виден только вам.</p>
          <p v-else-if="status?.alias === 'published'" class="field-note">Пост будет виден всем читателям.</p>
          <p v-else-if="!statuses.length" class="field-note">Сейчас нет доступных статусов для сохранения.</p>
          <afr-input-error-message v-if="errors.status_id" role="alert">{{ errors.status_id }}</afr-input-error-message>
        </div>
        <div>
          <div class="field-heading">Теги поста</div>
          <post-tag-picker v-model="form.tag_ids" :tags="availableTags" :disabled="locked" />
          <afr-input-error-message v-if="tagError" role="alert">{{ tagError }}</afr-input-error-message>
        </div>
        <div v-if="!locked" class="save-actions">
          <afr-button native-type="submit" class="submit-post" :loading="form.processing" :disabled="!canSave">
            {{ submitText }}
          </afr-button>
          <p v-if="saveNote" class="save-note" role="status">{{ saveNote }}</p>
        </div>
        <afr-input-error-message v-if="errors.ban || errors.rate" role="alert">{{ errors.ban || errors.rate }}</afr-input-error-message>
      </section>
    </form>
  </main>
</template>

<style scoped>
.post-compose { @apply mx-auto w-full min-w-0 max-w-6xl px-3 pb-6 pt-3 sm:px-6 sm:pb-10 sm:pt-5 lg:px-8; }
.compose-header { @apply mb-5 sm:mb-6; }
.back-link { @apply inline-flex min-h-11 items-center gap-2 rounded text-sm font-semibold text-slate-600 hover:text-sky-900 hover:underline focus-visible:outline-sky-700; }
.compose-header h1 { @apply text-3xl font-bold leading-tight tracking-tight text-sky-950 sm:text-4xl; }
.compose-form { @apply grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_18rem] lg:gap-5; }
.writing-card, .publish-card { @apply grid min-w-0 gap-5 rounded-xl border border-slate-200 bg-white p-4 shadow-sm; }
.writing-card { @apply sm:gap-6 sm:p-6; }
.publish-card { @apply sm:p-5; }
.publish-card h2 { @apply border-b border-slate-200 pb-3 text-lg font-bold text-sky-950; }
.field-heading { @apply mb-2 flex items-baseline justify-between gap-3 text-sm font-semibold text-slate-800; }
.title-field :deep(.afr-input) { @apply rounded-lg border-slate-300 focus-within:border-sky-600 focus-within:ring-2 focus-within:ring-sky-100; }
.title-field :deep(input) { @apply min-h-11 border-0 bg-transparent text-lg font-semibold text-sky-950 focus:ring-0; }
.status-select { @apply w-full rounded-lg border-slate-300; }
.status-select :deep(select) { @apply min-h-11 pl-3; }
.field-note { @apply mt-2 text-xs leading-relaxed text-slate-600; }
.save-actions { @apply grid gap-2 border-t border-slate-200 pt-4; }
.save-actions .submit-post { @apply min-h-11 w-full rounded-lg px-3 text-sm font-bold; }
.save-actions .submit-post:not(:disabled) { @apply border-sky-900 bg-sky-900 text-white hover:border-sky-950 hover:bg-sky-950; }
.save-actions .submit-post:disabled { @apply border-slate-200 bg-slate-100 text-slate-500; }
.save-note { @apply text-center text-xs leading-relaxed text-slate-600; }
.locked-note { @apply flex items-start gap-2 rounded-lg bg-slate-50 p-3 text-sm leading-relaxed text-slate-700; }
.locked-note svg { @apply mt-0.5 size-4; }
@media (min-width: 1024px) and (min-height: 640px) {
  .publish-card { @apply sticky top-20; }
}
</style>
