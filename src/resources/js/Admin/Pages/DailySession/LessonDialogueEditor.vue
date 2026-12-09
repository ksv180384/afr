<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Download, Microphone } from '@element-plus/icons-vue';
import api from '@/Admin/Services/Api';
import { getFirstErrorMessage } from '@/Helpers/helper';
import LessonDialoguePlayer from '@/App/Components/Learning/LessonDialoguePlayer.vue';
import PracticeToasts from '@/App/Components/Learning/PracticeToasts.vue';
import { createPracticeNotifications } from '@/App/Learning/practiceNotifications.js';
import { dialogueTokens, spokenStarts } from '@/App/Learning/dialogueTiming.js';
import Issues from './Issues.vue';
import DialogueFileField from './DialogueFileField.vue';
import DialogueModelSelect from './DialogueModelSelect.vue';
import { useOperation } from './useOperation';
import { dialogueAudioFile, readDialogueText, readDialogueTiming } from './dialogueAudioFile.js';

const props = defineProps({lessonId:{type:Number, required:true}, lessonCode:String, localGeneration:Boolean, initial:Object, draftText:String, active:Boolean});
const saved = ref(props.initial);
const storedDraft = ref(props.draftText);
const text = ref(storedDraft.value ?? saved.value?.text ?? '');
const starts = ref(spokenStarts(dialogueTokens(text.value), text.value === saved.value?.text ? saved.value.word_starts_ms : []));
const file = ref(null);
const fileTiming = ref(null);
const uploadedId = ref(null);
const preview = ref('');
const preparing = ref(false);
const notice = ref('');
const player = ref(null);
const audioName = ref('');
const textName = ref('');
const job = ref(null);
const model = ref('qwen3-tts');
const queueMessage = ref('');
const startError = ref('');
const statusError = ref('');
const recordingError = computed(() => startError.value || (job.value?.text?.trim() === text.value.trim() ? job.value?.error : ''));
const notifications = createPracticeNotifications();
watch(recordingError, message => {
  if (message) notifications.notify('dialogue', { type: 'error', title: 'Не удалось озвучить диалог', message });
});
watch(statusError, message => {
  if (message) notifications.notify('dialogue', { type: 'error', title: 'Статус озвучки недоступен', message });
});
const submitting = ref(false);
const pending = computed(() => Boolean(job.value && !job.value.error));
const {busy, failure, run} = useOperation();
const locked = computed(() => busy.value || preparing.value || submitting.value || pending.value);
const words = computed(() => dialogueTokens(text.value).filter(token => token.index >= 0));
const src = computed(() => preview.value || saved.value?.audio_url);
const partial = computed(() => starts.value.length > 0 && starts.value.length !== words.value.length);
const changed = computed(() => {
  if (file.value || text.value !== (saved.value?.text ?? '')) return true;
  const marks = spokenStarts(dialogueTokens(text.value), saved.value?.word_starts_ms ?? []);
  return starts.value.length !== marks.length || starts.value.some((ms, index) => ms !== marks[index]);
});
let disposed = false;
let timer;
let sequence = 0;
const endpoint = 'sessions/' + props.lessonId + '/dialogue';
function clearFile() {
  if (preview.value) URL.revokeObjectURL(preview.value);
  preview.value = '';
  file.value = null;
  fileTiming.value = null;
  uploadedId.value = null;
  audioName.value = '';
}
onBeforeUnmount(() => { disposed = true; sequence++; clearTimeout(timer); clearFile(); });
function applySaved(dialogue) {
  saved.value = dialogue;
  storedDraft.value = null;
  text.value = dialogue?.text ?? '';
  starts.value = spokenStarts(dialogueTokens(text.value), dialogue?.word_starts_ms ?? []);
  clearFile();
}
async function checkJob() {
  clearTimeout(timer);
  const request = ++sequence;
  const previousRevision = saved.value?.revision;
  try {
    const result = await api.dailyPractice.dialogueAudioAction(endpoint + '/status');
    if (request !== sequence) return;
    if (!result || typeof result !== 'object' || !('job' in result) || !('dialogue' in result)) throw new Error();
    statusError.value = '';
    const wasPending = pending.value;
    const previousDraft = storedDraft.value;
    storedDraft.value = result.draft_text;
    job.value = result.job;
    if (pending.value && job.value.model) model.value = job.value.model;
    queueMessage.value = result.message;
    const serverText = storedDraft.value ?? job.value?.text;
    if (serverText && !file.value && (text.value === previousDraft || text.value === (saved.value?.text ?? ''))) {
      if (text.value !== serverText) starts.value = [];
      text.value = serverText;
    }
    if (!result.job && saved.value?.revision === previousRevision && (wasPending || !changed.value || text.value === result.dialogue?.text)) {
      if (previousRevision !== result.dialogue?.revision) {
        applySaved(result.dialogue);
        if (result.draft_text) {
          storedDraft.value = text.value = result.draft_text;
          starts.value = [];
        }
        if (wasPending && result.dialogue) {
          notice.value = result.dialogue.word_starts_ms?.length
            ? 'Запись и подсветка слов сохранены в занятии.'
            : 'Запись сохранена. Автоматическая разметка не удалась. Начало слов можно отметить в разделе «Подсветка слов».';
        }
      } else if (wasPending) {
        startError.value = 'Озвучка завершилась без новой записи. Попробуйте ещё раз.';
      }
    }
  } catch (error) {
    if (request === sequence) statusError.value = getFirstErrorMessage(error, 'Не удалось проверить состояние озвучки. Проверьте подключение к генератору.');
  } finally {
    if (request === sequence && pending.value) timer = setTimeout(checkJob, 3000);
  }
}
watch(() => props.active, active => {
  if (active && props.localGeneration && !submitting.value && !busy.value) checkJob();
}, {immediate:true});
async function generate() {
  if (locked.value) return;
  submitting.value = true;
  sequence++;
  notice.value = '';
  startError.value = '';
  statusError.value = '';
  job.value = null;
  try {
    const result = await api.dailyPractice.dialogueAudioAction(endpoint + '/generate', {text:text.value, model:model.value, expected_revision:saved.value?.revision ?? null});
    if (result?.queued !== true) throw new Error();
    if (disposed) return;
    job.value = {text:text.value, model:model.value};
    storedDraft.value = text.value;
    queueMessage.value = '';
    await checkJob();
  } catch (error) {
    startError.value = getFirstErrorMessage(error, 'Не удалось отправить диалог на озвучку. Проверьте подключение и повторите попытку.');
    if (error?.response?.data?.text_saved) storedDraft.value = text.value.trim();
  } finally { submitting.value = false; }
}
function editText(value) {
  const sameText = value.trim() === text.value.trim();
  text.value = value;
  textName.value = '';
  if (!sameText) starts.value = value.trim() === fileTiming.value?.text.trim() ? fileTiming.value.word_starts_ms : [];
  notice.value = '';
}
async function selectText(selected) {
  preparing.value = true;
  try {
    editText(await readDialogueText(selected));
    textName.value = selected.name;
  } catch (error) { notice.value = error.message; }
  finally { preparing.value = false; }
}
async function selectAudio(selected) {
  preparing.value = true;
  notice.value = '';
  try {
    const wav = await dialogueAudioFile(selected);
    const timing = await readDialogueTiming(selected);
    if (timing) timing.word_starts_ms = spokenStarts(dialogueTokens(timing.text), timing.word_starts_ms);
    if (disposed) return;
    if (preview.value) URL.revokeObjectURL(preview.value);
    file.value = wav;
    fileTiming.value = timing;
    audioName.value = selected.name;
    uploadedId.value = null;
    preview.value = URL.createObjectURL(wav);
    if (timing && (!text.value.trim() || text.value.trim() === timing.text.trim())) {
      text.value = timing.text;
      starts.value = timing.word_starts_ms;
    } else {
      starts.value = [];
    }
  } catch (error) { notice.value = error instanceof Error && error.name === 'Error' ? error.message : 'Не удалось прочитать аудиофайл.'; }
  finally { preparing.value = false; }
}
function mark() {
  const ms = player.value.timeMs();
  if (ms <= (starts.value.at(-1) ?? -1)) { notice.value = 'Переместите запись к началу следующего слова.'; return; }
  starts.value = [...starts.value, ms];
  notice.value = '';
}
function save(remove = false) {
  if (locked.value) return;
  sequence++;
  run(async () => {
    if (!remove && !src.value) {
      const result = await api.dailyPractice.action(endpoint + '/text', {text:text.value, expected_revision:null});
      storedDraft.value = text.value = result.draft_text;
      return result;
    }
    if (!remove && file.value && !uploadedId.value) uploadedId.value = (await api.dailyPractice.upload(endpoint + '/media', file.value)).id;
    const fields = remove ? {remove:true} : {text:text.value, media_id:uploadedId.value ?? saved.value?.media_id, word_starts_ms:starts.value};
    const result = await api.dailyPractice.action(endpoint, {...fields, expected_revision:saved.value?.revision ?? null});
    applySaved(result.dialogue);
    if (remove) textName.value = '';
    notice.value = '';
    return result;
  });
}
function removeAudio() {
  if (busy.value || !saved.value) return;
  sequence++;
  run(async () => {
    const result = await api.dailyPractice.action(endpoint + '/remove-audio', {expected_revision:saved.value.revision});
    const edited = text.value;
    const wasEdited = edited !== (storedDraft.value ?? saved.value.text);
    applySaved(null);
    storedDraft.value = result.draft_text;
    text.value = wasEdited ? edited : result.draft_text;
    job.value = null;
    notice.value = 'Аудиозапись удалена. Текст сохранён в занятии.';
    return result;
  });
}
</script>
<template>
  <Teleport to="body"><practice-toasts :notifications="notifications" /></Teleport>
  <el-card v-if="src" class="panel recording" shadow="never">
    <template #header>
      <div class="recording-header">
        <div><h3>{{ file ? 'Предпрослушивание файла' : 'Запись диалога' }}</h3>
          <small>{{ file ? audioName : saved.filename }}</small></div>
        <div v-if="saved" class="actions">
          <el-link v-if="!file && saved.audio_url" :href="saved.audio_url + '?download=1'" :download="saved.filename" :icon="Download">Скачать {{ saved.filename.split('.').pop().toUpperCase() }}</el-link>
          <el-popconfirm title="Удалить аудиозапись? Текст останется в занятии." width="260" confirm-button-text="Удалить" cancel-button-text="Отмена" @confirm="removeAudio">
            <template #reference><el-button type="danger" plain size="small" :disabled="busy || submitting || preparing">Удалить аудиозапись</el-button></template>
          </el-popconfirm>
        </div>
      </div>
    </template>
    <lesson-dialogue-player v-if="active" :key="src" ref="player" :src="src" :text="pending && !preview && saved ? saved.text : text"
      :starts="pending && !preview && saved ? saved.word_starts_ms : starts" />
    <details v-if="words.length && !locked"><summary>Подсветка слов · {{ starts.length }} из {{ words.length }}</summary>
      <p>Включите запись и отмечайте начало каждого слова. Для точной разметки можно поставить запись на паузу.</p>
      <div class="actions">
        <el-button v-if="words[starts.length]" @click="mark">Отметить «{{ words[starts.length].text }}»</el-button>
        <el-button :disabled="!starts.length" @click="starts = starts.slice(0, -1)">Отменить метку</el-button>
        <el-button :disabled="!starts.length" @click="starts = []">Очистить метки</el-button>
      </div>
    </details>
  </el-card>
  <el-card class="panel" shadow="never">
    <template #header>Диалог после занятия</template>
    <fieldset :disabled="locked" class="dialogue-fields">
      <label>Текст на французском
        <textarea :value="text" rows="5" maxlength="16000" placeholder="— Bonjour !&#10;— Salut, comment vas-tu ?" @input="editText($event.target.value)" />
      </label>
      <div class="file-fields">
        <dialogue-file-field accept=".txt,text/plain" :filename="textName" :disabled="locked" @select="selectText" />
        <dialogue-file-field audio accept="audio/*,.wav,.mp3,.m4a,.ogg" :filename="audioName || saved?.filename" :disabled="locked" @select="selectAudio" />
      </div>
      <div v-if="localGeneration" class="generation">
        <div><strong>Голоса Léa и Paul</strong>
          <p>Одна реплика на строку. Léa и Paul говорят по очереди. Для своего порядка укажите имя перед репликой.</p>
          <small v-if="lessonCode">Запись {{ lessonCode }}.mp3 и метки для подсветки слов сохранятся в занятии.</small>
        </div>
        <dialogue-model-select v-model="model" :disabled="locked" />
        <el-button type="primary" plain :icon="Microphone" :loading="submitting || pending" :disabled="locked || !words.length || words.length > 1000" @click="generate">Озвучить в ComfyUI</el-button>
      </div>
      <p v-if="pending && !statusError" role="status">{{ queueMessage || (job.running ? 'ComfyUI озвучивает диалог…' : 'Диалог в очереди на озвучку…') }}</p>
      <p v-if="storedDraft && storedDraft === text && !recordingError">Текст сохранён в занятии. Новая запись появится после озвучки.</p>
      <p v-if="partial">Чтобы сохранить подсветку, отметьте оставшиеся слова. Можно очистить метки и сохранить только запись с текстом.</p>
      <p v-if="words.length > 1000" role="alert">Сократите диалог до 1000 слов.</p>
      <p v-if="preparing" role="status">Подготавливаем файл…</p>
      <p v-if="notice" role="alert">{{ notice }}</p>
      <issues :report="failure" />
      <p>В опубликованном занятии сохранённый диалог сразу доступен ученикам.</p>
      <el-link href="/admin/daily-practice/imports#dialogues">Загрузить диалоги для нескольких занятий</el-link>
      <div class="actions">
        <el-button type="primary" :loading="busy" :disabled="locked || !changed || (!src && text === storedDraft) || !words.length || words.length > 1000 || partial" @click="save()">{{ src ? 'Сохранить диалог' : 'Сохранить текст' }}</el-button>
        <el-popconfirm v-if="saved" title="Убрать диалог из занятия и с пути?" confirm-button-text="Убрать" cancel-button-text="Отмена" @confirm="save(true)">
          <template #reference><el-button :disabled="locked">Убрать диалог</el-button></template>
        </el-popconfirm>
      </div>
    </fieldset>
  </el-card>
</template>
<style scoped>
.dialogue-fields { display: grid; gap: .85rem; border: 0; padding: 0; min-width: 0; }
.file-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .65rem; }
.generation { display: flex; gap: .75rem 1rem; align-items: center; justify-content: space-between; flex-wrap: wrap; padding: .85rem 1rem; background: var(--el-fill-color-extra-light); border: 1px solid var(--el-border-color-lighter); border-radius: .65rem; }
.generation p, .generation small { color: var(--el-text-color-regular); font-size: .8rem; }
.generation strong { font-size: .9rem; font-weight: 600; }
.recording-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: .75rem; }
.recording-header small { font-weight: 400; color: var(--el-text-color-regular); }
.recording :deep(.el-card__header) { background: #f0f7f5; }
.recording details { border-top: 1px solid var(--el-border-color-lighter); margin-top: 1rem; padding-top: 1rem; }
.generation p { margin: .25rem 0; }
label { display: grid; gap: .3rem; }
textarea { width: 100%; resize: vertical; padding: .7rem .85rem; line-height: 1.55; border: 1px solid var(--el-border-color); border-radius: .55rem; }
textarea:focus { outline: 2px solid var(--el-color-primary); outline-offset: 1px; }
summary { cursor: pointer; font-weight: 600; }
details p { margin: .5rem 0; }
.actions { display: flex; flex-wrap: wrap; gap: .5rem; }
</style>
