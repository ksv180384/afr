<script setup>
import { onMounted, ref, watch } from 'vue';
import { Clock, Document, Headset, Setting, VideoPlay } from '@element-plus/icons-vue';
import { deleteContent } from './deleteContent';
import { router, Link } from '@inertiajs/vue3';
import api from '@/Admin/Services/Api';
import Shell from './Shell.vue';
import Issues from './Issues.vue';
import TaskFields from './TaskFields.vue';
import TrainingEditor from './TrainingEditor.vue';
import LessonDialogueEditor from './LessonDialogueEditor.vue';
import { useOperation } from './useOperation';
import { sessionStatuses, statusLabel } from './editorUi';
import PublicSessionContent from '@/App/Components/Learning/PublicSessionContent.vue';

const props = defineProps({ authUser: Object, version: Object, validation: Object, publicMeta: Object, audioUrls: Object, dialogue: Object, dialogueDraftText: String });
const section = ref('content');
onMounted(() => {
  const hash = window.location.hash.slice(1);
  if (['dialogue', 'publication'].includes(hash)) section.value = hash;
});
function selectSection(name) {
  const url = new URL(window.location.href);
  url.hash = name === 'content' ? '' : name;
  window.history.replaceState(window.history.state, '', url);
}
const draft = ref(JSON.parse(JSON.stringify(props.version.payload)));
const raw = ref('');
const advanced = ref(false);
const saveContent = () => run(async () => { const content = advanced.value ? JSON.parse(raw.value) : draft.value; return api.dailyPractice.action('sessions/' + props.version.id + '/save', { content, checksum: props.version.checksum }); }, true);
const remove = () => run(async () => { const result = await deleteContent('sessions', props.version.session_id, props.version.title); if (result) router.visit('/admin/daily-practice'); return result; });
const status = ref(props.version.status);
const notes = ref(props.version.editor_notes ?? '');
watch([() => props.version.id, () => props.version.checksum], () => {
  draft.value = JSON.parse(JSON.stringify(props.version.payload));
  advanced.value = false;
});
watch([() => props.version.id, () => props.version.status, () => props.version.editor_notes], () => {
  status.value = props.version.status;
  notes.value = props.version.editor_notes ?? '';
});
const slug = ref(props.publicMeta.session_slug ?? '');
const confirmed = ref(false);
const publicWidth = ref('100%');
const { busy, failure, run } = useOperation();
const saveStatus = () => run(() => api.dailyPractice.action('sessions/status', { version_ids: [props.version.id], status: status.value, notes: notes.value }), true);
const rename = () => run(() => api.dailyPractice.action('sessions/' + props.version.session_id + '/rename', { slug: slug.value, expected_slug: props.publicMeta.session_slug, confirmed: confirmed.value }), true);
</script>
<template>
  <shell :auth-user="authUser" :title="version.title" compact-heading>
    <main class="lesson-editor">
    <header class="lesson-header">
      <div>
        <div class="lesson-id"><code>{{ version.external_id }}</code>
          <el-tag :type="sessionStatuses.find(item => item.value === version.status)?.type" size="small" round>{{ statusLabel(version.status) }}</el-tag>
        </div>
        <h2>{{ version.title }}</h2>
        <div class="lesson-meta"><span>Уровень {{ version.level === 'PRE_A1' ? 'С нуля' : version.level }}</span>
          <span><el-icon><Clock /></el-icon>{{ version.payload.duration_minutes }} мин</span><span>Вопросов · {{ version.steps }}</span>
        </div>
      </div>
      <Link :href="'/admin/daily-practice/sessions/' + version.id + '/preview'" class="el-button"><el-icon><VideoPlay /></el-icon><span>Пройти занятие</span></Link>
    </header>
    <issues :report="failure" />
    <el-tabs v-model="section" class="editor-tabs" @tab-change="selectSection">
      <el-tab-pane name="content"><template #label><span class="tab-label"><el-icon><Document /></el-icon>Содержание</span></template>
    <el-card class="panel" shadow="never"><template #header><div class="panel-heading"><h3>Карточка занятия</h3>
      <el-switch v-model="advanced" active-text="Полный JSON" @change="value => { if (value) raw = JSON.stringify(draft, null, 2); else { try { draft = JSON.parse(raw); } catch { advanced = true; } } }" /></div></template>
      <el-input v-if="advanced" v-model="raw" type="textarea" :rows="24" aria-label="Полное содержимое занятия JSON" />
      <el-form v-else label-position="top">
        <div class="title-fields"><el-form-item label="Название"><el-input v-model="draft.title" /></el-form-item>
        <el-form-item label="Длительность, мин"><el-input-number v-model="draft.duration_minutes" :min="1" /></el-form-item></div>
        <el-form-item label="Описание"><el-input v-model="draft.description" type="textarea" /></el-form-item>
        <h3 class="section-title">Вопросы занятия</h3>
        <el-collapse><el-collapse-item v-for="task in draft.tasks" :key="task.id" :name="task.id" :title="task.id + ' · ' + task.instruction">
          <task-fields :task="task" />
        </el-collapse-item></el-collapse>
        <p class="muted">Словарь, вводные блоки, карточки и остальные поля доступны в режиме «Полный JSON».</p>
        <training-editor :key="version.checksum" :session="draft" :audio-urls="audioUrls" />
      </el-form>
      <template #footer><el-button type="primary" :loading="busy" :disabled="busy" @click="saveContent">Сохранить занятие</el-button></template>
    </el-card>
    <el-collapse>
      <el-collapse-item title="Вопросы в сохранённом JSON" name="tasks">
        <el-collapse><el-collapse-item v-for="task in version.payload.tasks" :key="task.id" :name="task.id" :title="task.id + ' · ' + task.instruction"><pre>{{ JSON.stringify(task, null, 2) }}</pre></el-collapse-item></el-collapse>
      </el-collapse-item>
    </el-collapse>
      </el-tab-pane>
      <el-tab-pane name="dialogue"><template #label><span class="tab-label"><el-icon><Headset /></el-icon>Диалог и аудио</span></template>
    <lesson-dialogue-editor :key="version.id" :lesson-id="version.id" :lesson-code="version.external_id"
      :active="section === 'dialogue'" :local-generation="$page.props.local_pronunciation" :initial="dialogue" :draft-text="dialogueDraftText" />
      </el-tab-pane>
      <el-tab-pane name="publication"><template #label><span class="tab-label"><el-icon><Setting /></el-icon>Публикация</span></template>
    <el-card class="panel" shadow="never">
      <template #header>Статус занятия</template>
      <el-form label-position="top" @submit.prevent="saveStatus">
        <el-form-item label="Статус всего занятия"><el-select v-model="status" :disabled="busy" style="max-width: 300px"><el-option v-for="item in sessionStatuses" :key="item.value" :value="item.value" :label="item.label" /></el-select></el-form-item>
        <el-form-item label="Заметка редактора (необязательно)"><el-input v-model="notes" type="textarea" :rows="3" maxlength="20000" :disabled="busy" /></el-form-item>
        <el-button type="primary" native-type="submit" :loading="busy" :disabled="busy">Сохранить статус</el-button>
      </el-form>
      <p class="muted">Статус применяется ко всему занятию. Подтверждать каждый вопрос не требуется. Формат, обязательные поля и зависимости проверяются автоматически.</p>
    </el-card>
    <el-collapse>
      <el-collapse-item title="Результаты автоматической проверки" name="validation"><issues :report="validation" /></el-collapse-item>
    </el-collapse>
    <el-card class="panel" shadow="never">
      <template #header>Публичная страница</template>
      <el-descriptions :column="1" border>
        <el-descriptions-item label="Адрес">{{ publicMeta.canonical }}</el-descriptions-item>
        <el-descriptions-item label="Заголовок">{{ version.payload.public_page?.seo_title || 'Не заполнен' }}</el-descriptions-item>
        <el-descriptions-item label="Описание">{{ version.payload.public_page?.seo_description || 'Не заполнено' }}</el-descriptions-item>
      </el-descriptions>
      <el-alert v-if="publicMeta.missing.length" class="panel" type="warning" :closable="false" :title="'Не хватает: ' + publicMeta.missing.join(', ')" />
      <el-collapse>
        <el-collapse-item title="Просмотреть публичный материал" name="public">
          <div class="actions"><el-button @click="publicWidth = '100%'">Компьютер</el-button><el-button @click="publicWidth = '375px'">Телефон</el-button></div>
          <div :style="{ width: publicWidth, maxWidth: '100%' }"><public-session-content :session="version.payload" /></div>
        </el-collapse-item>
        <el-collapse-item v-if="publicMeta.session_slug" title="Изменить адрес страницы" name="rename">
          <el-form label-position="top" @submit.prevent="rename">
            <el-form-item label="Новый slug"><el-input v-model="slug" maxlength="120" /></el-form-item>
            <el-form-item><el-checkbox v-model="confirmed">Подтверждаю смену адреса и перенаправление со старого URL</el-checkbox></el-form-item>
            <el-button native-type="submit" :disabled="busy || !confirmed || slug === publicMeta.session_slug">Изменить адрес</el-button>
          </el-form>
        </el-collapse-item>
      </el-collapse>
    </el-card>
    <div class="file-actions"><el-link :href="'/admin/daily-practice/sessions/' + version.id + '/export'">Экспорт JSON</el-link>
      <el-link v-if="version.import_batch_id" :href="'/admin/daily-practice/imports/' + version.import_batch_id + '/export'">Экспорт пакета</el-link>
      <el-button type="danger" text :disabled="busy" @click="remove">Удалить занятие</el-button></div>
      </el-tab-pane>
    </el-tabs>
    </main>
  </shell>
</template>
<style scoped>
.lesson-editor { max-width: 64rem; margin: 1.25rem auto 3rem; }
.lesson-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: clamp(1rem, 3vw, 2rem); border: 1px solid #d6e5ec; border-radius: .9rem; background: linear-gradient(110deg, #eef7f7, #f8fafc 75%); color: #233d54; }
.lesson-id, .lesson-meta, .lesson-meta span, .tab-label, .file-actions, .panel-heading { display: flex; align-items: center; gap: .55rem; }
.lesson-id, .lesson-meta, .file-actions, .panel-heading { flex-wrap: wrap; }
.lesson-id code { font-size: .82rem; letter-spacing: .04em; }
.lesson-header h2 { font-size: clamp(1.45rem, 3vw, 2.1rem); font-weight: 650; line-height: 1.2; margin: .55rem 0; }
.lesson-meta { gap: .4rem 1rem; font-size: .85rem; color: #486273; }
.editor-tabs { margin-top: 1rem; }
.editor-tabs > :deep(.el-tabs__header) { margin-bottom: 0; }
.lesson-editor :deep(.el-card) { border-radius: .8rem; }
.lesson-editor :deep(.el-card__header), .section-title { font-weight: 600; }
.panel-heading { justify-content: space-between; }
.title-fields { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 1rem; }
.section-title { margin: 1.5rem 0 .65rem; }
.file-actions { gap: 1rem; }
.file-actions .el-button { margin-left: auto; }
@media (max-width: 600px) {
  .lesson-editor { margin-top: .75rem; }
  .title-fields { grid-template-columns: 1fr; gap: 0; }
  .editor-tabs > :deep(.el-tabs__header .el-tabs__item) { padding-inline: .5rem; }
  .tab-label { gap: .25rem; }
}
</style>
