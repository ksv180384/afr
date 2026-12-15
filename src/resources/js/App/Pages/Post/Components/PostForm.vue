<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrInput from '@/App/Components/Form/AfrInput.vue';
import AfrDateTimePicker from '@/App/Components/Form/AfrDateTimePicker.vue';
import AfrInputErrorMessage from '@/App/Components/Form/AfrInputErrorMessage.vue';
import AfrSelect from '@/App/Components/Form/Select/AfrSelect.vue';
import AfrOption from '@/App/Components/Form/Select/AfrOption.vue';
import AfrEditor from '@/App/Components/Editor/AfrEditor.vue';
import PostTagPicker from '@/App/Components/Post/PostTagPicker.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import { DEFAULT_TIMEZONE } from '@/App/Learning/practiceTime.js';
import PostPreviewDialog from './PostPreviewDialog.vue';
import { postFormErrors, PUBLICATION_INTERVAL } from './postFormValidation.js';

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
const scheduleInput = ref(null);
const previewOpen = ref(false);
const page = usePage();
const admin = computed(() => page.props.authUser?.is_admin);
const timezone = computed(() => page.props.auth?.user?.timezone ?? DEFAULT_TIMEZONE);
const defaultStatus = props.statuses.find(status => status.alias === 'draft');
const publishStatus = props.statuses.find(status => status.alias === 'published');
const awaitingPublication = ['under-moderation', 'scheduled'].includes(props.post?.status?.alias);
const initialStatus = awaitingPublication ? publishStatus : props.statuses.find(status => status.id === props.post?.status?.id);
const initialChoice = props.post?.scheduled_at && publishStatus
  ? 'schedule'
  : initialStatus?.id ?? (props.post ? '' : defaultStatus?.id ?? '');
const form = useForm({
  tag_ids: props.post?.tags.map(tag => tag.id) ?? [],
  title: props.post?.title ?? '',
  content: props.post?.content ?? '',
  choice: initialChoice,
  scheduled_at: props.post?.scheduled_at ?? '',
});
const issues = ref({ ...props.errors });
const selectedTags = computed(() => props.availableTags.filter(tag => form.tag_ids.includes(tag.id)));
const tagError = computed(() => Object.entries(issues.value).find(([key]) => key === 'tag_ids' || key.startsWith('tag_ids.'))?.[1]);
const fields = {
  title: 'Заголовок',
  content: 'Текст поста',
  status_id: 'Когда опубликовать',
  scheduled_at: 'Дата и время',
};
const invalidFields = computed(() => Object.keys(fields).filter(key => issues.value[key]));
const locked = computed(() => props.post?.status?.alias === 'hidden-no-publishing');
const scheduling = computed(() => form.choice === 'schedule');
const status = computed(() => scheduling.value
  ? publishStatus
  : props.statuses.find(item => String(item.id) === String(form.choice)));
const needsReviewAgain = computed(() => !admin.value && status.value?.alias === 'published'
  && ['published', 'scheduled'].includes(props.post?.status?.alias));
const postFieldsUnchanged = computed(() => props.post && form.title === props.post.title
  && form.content === props.post.content && String(form.choice) === String(initialChoice)
  && (!scheduling.value || form.scheduled_at === props.post.scheduled_at));
const tagsChanged = computed(() => props.post && (form.tag_ids.length !== props.post.tags.length
  || props.post.tags.some(tag => !form.tag_ids.includes(tag.id))));
const canSave = computed(() => postFieldsUnchanged.value ? tagsChanged.value : props.statuses.length > 0);
const saveNote = computed(() => {
  if (form.processing) return 'Сохраняем…';
  if (!props.post) return '';
  if (!postFieldsUnchanged.value || tagsChanged.value) return 'Есть несохранённые изменения';
  return props.post.updated_at ? 'Сохранено ' + props.post.updated_at : 'Изменений нет';
});
const submitText = computed(() => {
  if (postFieldsUnchanged.value && tagsChanged.value) return 'Сохранить теги';
  if (status.value?.alias === 'draft') return 'Сохранить черновик';
  if (status.value?.alias === 'published' && !admin.value) return 'Отправить на модерацию';
  if (scheduling.value) return 'Запланировать';
  if (status.value?.alias === 'published' && props.post?.status?.alias !== 'published') return 'Опубликовать';
  return props.post ? 'Сохранить изменения' : 'Сохранить пост';
});

function validate() {
  if (postFieldsUnchanged.value) return {};
  return postFormErrors({
    title: form.title,
    text: bodyEditor.value?.getText() ?? '',
    status: status.value,
    scheduling: scheduling.value,
    scheduledAt: form.scheduled_at,
    previous: props.post?.scheduled_at,
    timezone: timezone.value,
  });
}

async function focusField(field) {
  await nextTick();
  if (field === 'title') titleInput.value?.focus();
  else if (field === 'content') bodyEditor.value?.focus();
  else if (field === 'status_id') statusField.value?.querySelector('select')?.focus();
  else if (field === 'scheduled_at') scheduleInput.value?.focus();
}

function recheck(...keys) {
  if (!keys.some(key => issues.value[key])) return;
  const updated = validate();
  for (const key of keys) issues.value[key] = updated[key];
}

watch(() => form.title, () => recheck('title'));
watch(() => form.content, () => recheck('content'));
watch(() => form.choice, () => recheck('status_id', 'scheduled_at'));
watch(() => form.scheduled_at, () => recheck('scheduled_at'));
watch(() => form.tag_ids, () => {
  for (const key of Object.keys(issues.value)) {
    if (key === 'tag_ids' || key.startsWith('tag_ids.')) delete issues.value[key];
  }
});
watch(() => props.errors, errors => {
  issues.value = { ...errors };
  focusField(invalidFields.value[0]);
});

function submit() {
  if (locked.value || form.processing || !canSave.value) return;
  issues.value = validate();
  if (invalidFields.value.length) {
    focusField(invalidFields.value[0]);
    return;
  }
  form.transform(({ tag_ids, title, content, scheduled_at }) => {
    if (postFieldsUnchanged.value) return { tag_ids };
    return {
      title,
      content,
      status_id: status.value.id,
      scheduled_at: scheduling.value ? scheduled_at : null,
      ...(!props.post || tagsChanged.value ? { tag_ids } : {}),
    };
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

    <form class="compose-form" novalidate @submit.prevent="submit">
      <div class="writing-card">
        <div>
          <div class="field-heading">
            <label for="post-title">Заголовок</label>
            <span class="text-xs font-normal tabular-nums text-slate-500">{{ form.title.length }} / 255</span>
          </div>
          <afr-input id="post-title" ref="titleInput" v-model="form.title" class="title-field"
            name="title" placeholder="Название поста" required minlength="2" maxlength="255" :readonly="locked"
            :aria-invalid="!!issues.title" :aria-describedby="issues.title ? 'post-title-error' : undefined" />
          <afr-input-error-message v-if="issues.title" id="post-title-error" notice role="alert">
            {{ issues.title }}
          </afr-input-error-message>
        </div>
        <div>
          <div id="post-body-label" class="field-heading">Текст поста</div>
          <afr-input-error-message v-if="issues.content" id="post-body-error" notice role="alert" class="mb-2">
            {{ issues.content }}
          </afr-input-error-message>
          <afr-editor ref="bodyEditor" v-model="form.content" labelled-by="post-body-label"
            :read-only="locked" :error-id="issues.content ? 'post-body-error' : undefined" />
        </div>
      </div>

      <section class="publish-card" aria-labelledby="publication-heading">
        <h2 id="publication-heading">Публикация</h2>
        <p v-if="locked" class="locked-note">
          <DailyPracticeIcon name="lock" />
          <span>Редактирование закрыто. Статус поста — «{{ post.status.title }}».</span>
        </p>
        <div v-else ref="statusField" class="min-w-0">
          <label for="post-status" class="field-heading">Когда опубликовать</label>
          <afr-select
            id="post-status"
            v-model="form.choice"
            native
            class="status-select"
            name="choice"
            :error-id="issues.status_id ? 'post-status-error' : null"
            :disabled="!statuses.length"
          >
            <afr-option v-if="!form.choice" label="Выберите вариант" value="" disabled />
            <afr-option
              v-for="item in statuses"
              :key="item.id"
              :label="item.alias === 'published' ? (admin ? 'Сразу' : 'После модерации') : item.title"
              :value="item.id"
            />
            <afr-option v-if="publishStatus" label="По расписанию" value="schedule" />
          </afr-select>
          <p v-if="post?.status && (awaitingPublication || !initialStatus)" class="field-note">Сейчас у поста статус «{{ post.status.title }}».</p>
          <p v-if="status?.alias === 'draft'" class="field-note">Черновик виден только вам.</p>
          <p v-else-if="needsReviewAgain" class="field-note">
            Если изменить заголовок, текст или время публикации, пост снова пройдёт модерацию. До одобрения читатели его не увидят.
          </p>
          <p v-else-if="status?.alias === 'published' && !scheduling" class="field-note">
            {{ admin ? 'Пост будет виден всем читателям.' : 'Пост появится в ленте сразу после одобрения.' }}
          </p>
          <p v-else-if="!statuses.length" class="field-note">Сейчас нет доступных статусов для сохранения.</p>
          <afr-input-error-message v-if="issues.status_id" id="post-status-error" notice role="alert">
            {{ issues.status_id }}
          </afr-input-error-message>
        </div>
        <div v-if="scheduling && !locked" class="min-w-0">
          <label for="post-schedule" class="field-heading">Дата и время публикации</label>
          <afr-date-time-picker
            id="post-schedule"
            ref="scheduleInput"
            v-model="form.scheduled_at"
            label="Дата и время публикации"
            :timezone="timezone"
            :minute-step="PUBLICATION_INTERVAL"
            :aria-invalid="!!issues.scheduled_at"
            :aria-describedby="issues.scheduled_at ? 'schedule-note schedule-error' : 'schedule-note'"
          />
          <afr-input-error-message v-if="issues.scheduled_at" id="schedule-error" notice role="alert">
            {{ issues.scheduled_at }}
          </afr-input-error-message>
          <p id="schedule-note" class="field-note">
            Публикация каждые {{ PUBLICATION_INTERVAL }} минут по времени профиля ({{ timezone }}).
            <template v-if="!admin">Если модерация закончится позже, пост выйдет сразу после одобрения.</template>
          </p>
        </div>
        <div>
          <div class="field-heading">Теги поста</div>
          <post-tag-picker v-model="form.tag_ids" :tags="availableTags" :disabled="locked" />
          <afr-input-error-message v-if="tagError" notice role="alert">{{ tagError }}</afr-input-error-message>
        </div>
        <div v-if="!locked" class="save-actions">
          <div v-if="invalidFields.length > 1" class="error-summary">
            <strong>Проверьте поля</strong>
            <div class="error-links">
              <button v-for="key in invalidFields" :key="key" type="button" @click="focusField(key)">
                {{ fields[key] }}
              </button>
            </div>
          </div>
          <afr-button class="preview-post" aria-haspopup="dialog" :aria-expanded="previewOpen"
            :disabled="form.processing" @click="previewOpen = true">
            <DailyPracticeIcon name="eye" /> Предпросмотр
          </afr-button>
          <afr-button native-type="submit" class="submit-post" :loading="form.processing" :disabled="!canSave">
            {{ submitText }}
          </afr-button>
          <p v-if="saveNote" class="save-note" role="status">{{ saveNote }}</p>
        </div>
        <afr-input-error-message v-if="issues.ban || issues.rate" notice role="alert">{{ issues.ban || issues.rate }}</afr-input-error-message>
      </section>
    </form>

    <post-preview-dialog v-model="previewOpen" :title="form.title" :content="form.content"
      :tags="selectedTags" :user="post?.user ?? page.props.authUser" />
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
.title-field :deep(.afr-input:has([aria-invalid="true"])), .status-select:has([aria-invalid="true"]), .writing-card :deep(.editor-frame.has-error) { @apply border-rose-400 ring-2 ring-rose-50; }
.compose-form :deep(input), .compose-form :deep(select), .compose-form :deep(.tiptap), #post-schedule { scroll-margin-block: 9rem; }
.title-field :deep(input) { @apply min-h-11 border-0 bg-transparent text-lg font-semibold text-sky-950 focus:outline-none focus:ring-0; }
.status-select { @apply w-full rounded-lg border-slate-300; }
.status-select :deep(select) { @apply min-h-11 pl-3; }
.field-note { @apply mt-2 text-xs leading-relaxed text-slate-600; }
.save-actions { @apply grid gap-2 border-t border-slate-200 pt-4; }
.error-summary { @apply rounded-lg border border-rose-200 bg-rose-50 px-3 py-2.5 text-[13px] text-rose-900; }
.error-links { @apply mt-1 flex flex-wrap gap-x-3; }
.error-links button { @apply min-h-7 text-rose-800 underline decoration-rose-300 underline-offset-4 hover:decoration-current focus-visible:outline-rose-700; }
.save-actions .preview-post, .save-actions .submit-post { @apply min-h-11 w-full rounded-lg px-3 text-sm font-bold; }
.save-actions .preview-post { @apply gap-2 border-slate-300 text-sky-900 hover:border-sky-700 hover:bg-sky-50 focus-visible:outline-sky-700; }
.preview-post svg { @apply size-5; }
.save-actions .submit-post:not(:disabled) { @apply border-sky-900 bg-sky-900 text-white hover:border-sky-950 hover:bg-sky-950; }
.save-actions .submit-post:disabled { @apply border-slate-200 bg-slate-100 text-slate-500; }
.save-note { @apply text-center text-xs leading-relaxed text-slate-600; }
.locked-note { @apply flex items-start gap-2 rounded-lg bg-slate-50 p-3 text-sm leading-relaxed text-slate-700; }
.locked-note svg { @apply mt-0.5 size-4; }
@media (min-width: 1024px) and (min-height: 640px) {
  .publish-card { @apply sticky top-20; }
}
</style>
