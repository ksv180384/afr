<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Download, Microphone } from '@element-plus/icons-vue';
import api from '@/Admin/Services/Api';
import LessonDialoguePlayer from '@/App/Components/Learning/LessonDialoguePlayer.vue';
import { dialogueTokens, spokenStarts } from '@/App/Learning/dialogueTiming.js';
import Issues from './Issues.vue';
import DialogueFileField from './DialogueFileField.vue';
import { useOperation } from './useOperation';
import { dialogueAudioFile } from './dialogueAudioFile.js';

const props = defineProps({lessonId:{type:Number, required:true}, lessonCode:String, localGeneration:Boolean, initial:Object});
const saved = ref(props.initial);
const text = ref(saved.value?.text ?? '');
const starts = ref(spokenStarts(dialogueTokens(text.value), saved.value?.word_starts_ms ?? []));
const file = ref(null);
const uploadedId = ref(null);
const preview = ref('');
const preparing = ref(false);
const notice = ref('');
const player = ref(null);
const audioName = ref('');
const textName = ref('');
const job = ref(null);
const queueMessage = ref('');
const submitting = ref(false);
const pending = computed(() => Boolean(job.value && !job.value.error));
const {busy, failure, run} = useOperation();
const locked = computed(() => busy.value || preparing.value || submitting.value || pending.value);
const words = computed(() => dialogueTokens(text.value).filter(token => token.index >= 0));
const src = computed(() => preview.value || saved.value?.audio_url);
const partial = computed(() => starts.value.length > 0 && starts.value.length !== words.value.length);
let disposed = false;
let timer;
let sequence = 0;
const endpoint = 'sessions/' + props.lessonId + '/dialogue';
function clearFile() {
  if (preview.value) URL.revokeObjectURL(preview.value);
  preview.value = '';
  file.value = null;
  uploadedId.value = null;
  audioName.value = '';
}
onBeforeUnmount(() => { disposed = true; sequence++; clearTimeout(timer); clearFile(); });
function applySaved(dialogue) {
  saved.value = dialogue;
  text.value = dialogue?.text ?? '';
  starts.value = spokenStarts(dialogueTokens(text.value), dialogue?.word_starts_ms ?? []);
  clearFile();
}
async function checkJob() {
  clearTimeout(timer);
  const request = ++sequence;
  const previousRevision = saved.value?.revision;
  try {
    const result = await api.dailyPractice.action(endpoint + '/status');
    if (request !== sequence) return;
    const wasPending = pending.value;
    job.value = result.job;
    queueMessage.value = result.message;
    if (result.job && (!result.job.error || !saved.value) && text.value === (saved.value?.text ?? '') && !file.value) text.value = result.job.text;
    const pristine = !file.value && text.value === (saved.value?.text ?? '')
      && (starts.value === saved.value?.word_starts_ms || !saved.value && !starts.value.length)
      && saved.value?.revision === previousRevision;
    if (!result.job && (wasPending || (pristine && previousRevision !== result.dialogue?.revision))) {
      applySaved(result.dialogue);
      if (wasPending) notice.value = 'Запись сохранена в занятии.';
    }
  } catch {
    if (request === sequence && pending.value) queueMessage.value = 'Ожидаем подключения к генератору…';
  } finally {
    if (request === sequence && pending.value) timer = setTimeout(checkJob, 3000);
  }
}
onMounted(() => { if (props.localGeneration) checkJob(); });
async function generate() {
  if (locked.value) return;
  submitting.value = true;
  sequence++;
  notice.value = '';
  try {
    await api.dailyPractice.action(endpoint + '/generate', {text:text.value, expected_revision:saved.value?.revision ?? null});
    if (disposed) return;
    job.value = {text:text.value};
    queueMessage.value = '';
    await checkJob();
  } catch (error) {
    notice.value = error.response?.data?.message ?? 'Не удалось отправить диалог на озвучку.';
  } finally { submitting.value = false; }
}
function editText(value) {
  text.value = value;
  textName.value = '';
  starts.value = [];
  notice.value = '';
}
async function selectText(selected) {
  preparing.value = true;
  try {
    if (selected.size > 64000) throw new Error();
    const value = new TextDecoder('utf-8', {fatal:true}).decode(await selected.arrayBuffer()).replace(/\r\n?/g, '\n');
    if (!value.trim() || value.includes('\0') || value.length > 16000) throw new Error();
    editText(value);
    textName.value = selected.name;
  } catch { notice.value = 'Нужен непустой текстовый файл UTF-8 длиной до 16 000 символов.'; }
  finally { preparing.value = false; }
}
async function selectAudio(selected) {
  preparing.value = true;
  notice.value = '';
  try {
    const wav = await dialogueAudioFile(selected);
    if (disposed) return;
    if (preview.value) URL.revokeObjectURL(preview.value);
    file.value = wav;
    audioName.value = selected.name;
    uploadedId.value = null;
    preview.value = URL.createObjectURL(wav);
    starts.value = [];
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
  run(async () => {
    if (!remove && file.value && !uploadedId.value) uploadedId.value = (await api.dailyPractice.upload(endpoint + '/media', file.value)).id;
    const fields = remove ? {remove:true} : {text:text.value, media_id:uploadedId.value ?? saved.value?.media_id, word_starts_ms:starts.value};
    const result = await api.dailyPractice.action(endpoint, {...fields, expected_revision:saved.value?.revision ?? null});
    applySaved(result.dialogue);
    if (remove) textName.value = '';
    notice.value = '';
    return result;
  });
}
</script>
<template>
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
        <div><strong>Озвучка диалога</strong>
          <p>Одна реплика на строку. Léa и Paul говорят по очереди. Для своего порядка укажите имя перед репликой.</p>
          <small v-if="lessonCode">Готовая запись сохранится как {{ lessonCode }}.wav</small>
        </div>
        <el-button type="primary" plain :icon="Microphone" :loading="submitting || pending" :disabled="locked || !words.length || words.length > 1000" @click="generate">Озвучить в ComfyUI</el-button>
      </div>
      <p v-if="pending" role="status">{{ queueMessage || (job.running ? 'ComfyUI озвучивает диалог…' : 'Диалог в очереди на озвучку…') }}</p>
      <p v-else-if="job?.error && text === job.text" role="alert">{{ job.error }}</p>
      <template v-if="src">
        <div class="recording-header">
          <strong class="preview-title">Прослушать запись</strong>
          <el-link v-if="!file && saved?.audio_url" :href="saved.audio_url" :download="saved.filename" :icon="Download">Скачать WAV</el-link>
        </div>
        <lesson-dialogue-player :key="src" ref="player" :src="src" :text="pending && !preview && saved ? saved.text : text"
          :starts="pending && !preview && saved ? saved.word_starts_ms : starts" />
        <details v-if="words.length"><summary>Подсветка слов · {{ starts.length }} из {{ words.length }}</summary>
          <p>Включите запись и нажимайте кнопку в начале каждого слова. Можно поставить запись на паузу и уточнить момент. Замена текста или записи сбрасывает метки.</p>
          <div class="actions">
            <el-button v-if="words[starts.length]" @click="mark">Отметить «{{ words[starts.length].text }}»</el-button>
            <el-button :disabled="!starts.length" @click="starts = starts.slice(0, -1)">Отменить метку</el-button>
            <el-button :disabled="!starts.length" @click="starts = []">Очистить метки</el-button>
          </div>
        </details>
      </template>
      <p v-if="partial">Чтобы сохранить подсветку, отметьте оставшиеся слова. Можно очистить метки и сохранить только запись с текстом.</p>
      <p v-if="words.length > 1000" role="alert">Сократите диалог до 1000 слов.</p>
      <p v-if="preparing" role="status">Подготавливаем файл…</p>
      <p v-if="notice" role="alert">{{ notice }}</p>
      <issues :report="failure" />
      <p>В опубликованном занятии сохранённый диалог сразу доступен ученикам.</p>
      <div class="actions">
        <el-button type="primary" :loading="busy" :disabled="preparing || !src || !words.length || words.length > 1000 || partial" @click="save()">Сохранить диалог</el-button>
        <el-popconfirm v-if="saved" title="Убрать диалог из занятия и с пути?" confirm-button-text="Убрать" cancel-button-text="Отмена" @confirm="save(true)">
          <template #reference><el-button :disabled="busy || preparing">Убрать диалог</el-button></template>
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
.generation strong, .preview-title { font-size: .9rem; font-weight: 600; }
.recording-header { display: flex; justify-content: space-between; align-items: center; gap: .75rem; }
.generation p { margin: .25rem 0; }
label { display: grid; gap: .3rem; }
textarea { width: 100%; resize: vertical; padding: .7rem .85rem; line-height: 1.55; border: 1px solid var(--el-border-color); border-radius: .55rem; }
textarea:focus { outline: 2px solid var(--el-color-primary); outline-offset: 1px; }
summary { cursor: pointer; font-weight: 600; }
details p { margin: .5rem 0; }
.actions { display: flex; flex-wrap: wrap; gap: .5rem; }
</style>
