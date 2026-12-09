<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import api from '@/Admin/Services/Api';
import { dialogueAudioFile } from './dialogueAudioFile.js';
import { planDialogueImport } from './dialogueImport.js';
import DialogueAudioManagement from './DialogueAudioManagement.vue';

const props = defineProps({ lessons: { type: Array, required: true }, localGeneration: Boolean, visible: Boolean });
const emit = defineEmits(['busy']);
const input = ref(null);
const folderInput = ref(null);
const archiveInput = ref(null);
const rows = ref([]);
const busy = ref(false);
const replace = ref(false);
const notice = ref('');
const refreshing = ref(false);
const managing = ref(false);
const revisions = new Map();
let active = true;
let archive;
onBeforeUnmount(() => { active = false; archive?.close(); });
const existing = row => row.expectedRevision || (!row.audio && row.lesson?.has_dialogue_draft);
const eligible = row => !row.problem && (!existing(row) || replace.value);
const pending = computed(() => rows.value.filter(row => eligible(row) && ['ready', 'error'].includes(row.state)));
function setBusy(value) { busy.value = value; emit('busy', value); }
function refreshReady() {
  if (refreshing.value || !active) return;
  refreshing.value = true;
  router.reload({ only: ['dialogueLessons'], onSuccess: () => revisions.clear(), onFinish: () => { refreshing.value = false; } });
}

async function select(event, kind = 'files') {
  let files = Array.from(event.target.files);
  event.target.value = '';
  if (!files.length || busy.value) return;
  setBusy(true);
  replace.value = false;
  notice.value = '';
  rows.value = [];
  try {
    await archive?.close();
    archive = null;
    if (kind === 'archive') {
      const { openDialogueArchive } = await import('./dialogueArchive.js');
      archive = await openDialogueArchive(files[0]);
      if (!active) { await archive.close(); return; }
      files = archive.files;
    } else if (kind === 'folder') {
      files = files.filter(file => /\.(wav|mp3|m4a|ogg|txt)$/i.test(file.name));
      if (!files.length) throw new Error('В папке и её подпапках не найдены файлы диалогов.');
    }
    const lessons = props.lessons.map(lesson => ({ ...lesson, dialogue_revision: revisions.get(lesson.id) ?? lesson.dialogue_revision }));
    rows.value = await planDialogueImport(files, lessons);
  } catch (error) {
    notice.value = (kind === 'archive' ? 'Не удалось прочитать ZIP. ' : '') + error.message;
  } finally { setBusy(false); }
}

function status(row) {
  if (row.problem || row.error) return row.problem || row.error;
  if (row.state === 'done') return 'Сохранён';
  if (row.state === 'sending') return 'Загружается…';
  if (!eligible(row)) return 'Пропуск · уже есть диалог';
  if (!row.audio) return 'Сохранить текст';
  return row.expectedRevision ? 'Заменить запись' : 'Добавить запись';
}

async function start() {
  if (busy.value) return;
  const batch = pending.value;
  setBusy(true);
  notice.value = '';
  try {
    for (const row of batch) {
      if (!active) break;
      row.state = 'sending';
      row.error = '';
      try {
        const fields = { expected_revision: row.expectedRevision, text: row.text };
        if (row.audio) {
          const file = row.audio.loadAudio ? await row.audio.loadAudio() : await dialogueAudioFile(row.audio);
          const result = await api.dailyPractice.upload('imports/dialogues/' + row.lesson.id, file, {
            ...fields, code: row.lesson.external_id, word_starts_ms: JSON.stringify(row.starts),
          });
          if (!result?.revision) throw new Error('Сайт не подтвердил сохранение записи.');
          revisions.set(row.lesson.id, result.revision);
          row.state = 'done';
        } else {
          const result = await api.dailyPractice.action('sessions/' + row.lesson.id + '/dialogue/text', fields);
          if (!result?.draft_text) throw new Error('Сайт не подтвердил сохранение текста.');
          row.state = 'done';
        }
      } catch (error) {
        const response = error.response;
        if (response?.status === 429) {
          row.state = 'ready';
          const seconds = Number(response.headers?.['retry-after']) || 60;
          notice.value = 'Хостинг ограничил частоту загрузки. Продолжение через ' + seconds + ' с.';
          await new Promise(resolve => setTimeout(resolve, seconds * 1000 + 500));
          notice.value = '';
          if (active) batch.push(row);
          continue;
        }
        row.state = 'error';
        row.error = response?.status === 409 ? 'Диалог уже изменился. Обновите страницу для повторной проверки.'
          : Object.values(response?.data?.errors ?? {}).flat()[0] || response?.data?.message || error.message;
        if ([401, 403, 419].includes(response?.status) || error.isAxiosError && !response) {
          notice.value = [401, 419].includes(response?.status)
            ? 'Импорт остановлен. Войдите в админку в соседней вкладке и повторите импорт оставшихся файлов.'
            : 'Импорт остановлен на занятии ' + row.code + '. ' + row.error;
          break;
        }
      }
    }
    if (active) refreshReady();
  } finally { setBusy(false); }
}
</script>
<template>
  <el-card class="panel" shadow="never">
    <h2 class="import-heading">Импорт файлов диалогов</h2>
    <p class="muted">Файлы сопоставляются с занятиями по коду в имени. Тексты можно импортировать отдельно от аудио.</p>
    <input ref="input" type="file" multiple hidden accept=".wav,.mp3,.ogg,.m4a,.txt" @change="select" />
    <input ref="folderInput" type="file" webkitdirectory multiple hidden @change="select($event, 'folder')" />
    <input ref="archiveInput" type="file" accept=".zip,application/zip" hidden @change="select($event, 'archive')" />
    <div class="import-source"><div class="actions">
      <el-button type="primary" :disabled="busy" @click="input.click()">Выбрать файлы диалогов</el-button>
      <el-button :disabled="busy" @click="folderInput.click()">Выбрать папку</el-button>
      <el-button :disabled="busy" @click="archiveInput.click()">Загрузить ZIP</el-button>
      <el-checkbox v-if="rows.some(existing)" v-model="replace" :disabled="busy">Заменить существующие диалоги</el-checkbox>
    </div></div>
    <details class="import-help"><summary>Имена файлов и перенос записей с другого сайта</summary>
      <p>Например, для записи <strong>PRE_A1-U01-L02.wav</strong> без встроенного текста выберите рядом <strong>PRE_A1-U01-L02.txt</strong>. Записи из редактора переносят текст и подсветку слов.</p>
      <p>Папка загружается вместе с подпапками. Для переноса готовых записей выберите ZIP из локальной админки.</p>
    </details>
    <p v-if="notice" role="status">{{ notice }}</p>
    <template v-if="rows.length">
      <p role="status">Сохранено: {{ rows.filter(row => row.state === 'done').length }} · Ошибок: {{ rows.filter(row => row.problem || row.error).length }}</p>
      <el-table :data="rows" row-key="code" border stripe max-height="480">
        <el-table-column label="Файлы" min-width="200"><template #default="{ row }">{{ row.names.join(', ') }}</template></el-table-column>
        <el-table-column label="Занятие" min-width="180"><template #default="{ row }">
          <el-link v-if="row.lesson" :href="'/admin/daily-practice/sessions/' + row.lesson.id + '#dialogue'" target="_blank" rel="noopener">{{ row.lesson.content_title || row.code }}</el-link>
          <span v-else>—</span>
        </template></el-table-column>
        <el-table-column label="Результат" min-width="195"><template #default="{ row }"><span :class="{ 'import-error': row.problem || row.error }">{{ status(row) }}</span></template></el-table-column>
      </el-table>
      <div class="actions">
        <el-button type="primary" :disabled="!pending.length || busy || managing" :loading="busy" @click="start">Импортировать диалоги ({{ pending.length }})</el-button>
      </div>
    </template>
  </el-card>
  <dialogue-audio-management :lessons="lessons" :visible="visible" :local-generation="localGeneration" :disabled="busy"
    @refresh="refreshReady" @busy="value => { managing = value; emit('busy', value); }" />
</template>
<style scoped>
.import-error { color: var(--el-color-danger-dark-2); }
</style>
