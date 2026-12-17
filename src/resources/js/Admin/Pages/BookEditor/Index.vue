<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, toRaw, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import Shell from '@/Admin/Pages/DailySession/Shell.vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import LessonDialoguePlayer from '@/App/Components/Learning/LessonDialoguePlayer.vue';
import { dialogueTokens } from '@/App/Learning/dialogueTiming.js';
import BookShelf from './BookShelf.vue';
import PhraseList from './PhraseList.vue';
import { ArrowLeft, ArrowRight, Back, Delete, Download, EditPen, Headset, Plus, Upload } from '@element-plus/icons-vue';
import { clock } from '@/App/Components/Books/reading.js';
import { bookCovers } from '@/App/Components/Books/covers.js';
import { audioSummary, invalidateTake, missingFields, sentence, splitBook } from './chapters.js';

const props = defineProps({catalog:Array});
const actors = {
  lea:'Léa', paul:'Paul', wolf:'Волк',
  fairy:'Фея', elder:'Старшая сестра', younger:'Младшая сестра',
  cat:'Кот', marquis:'Маркиз', king:'Король', ogre:'Людоед', villager:'Крестьянин',
  loisel:'Господин Луазель', forestier:'Жанна Форестье', jeweller:'Ювелир',
};
const roles = {
  paul:'Рассказчик · Paul', lea:'Пышка · Léa', cat:'Луазо', king:'Граф де Бревиль', marquis:'Корнюде',
  jeweller:'Карре-Ламадон', ogre:'Офицер', villager:'Кучер / причетник', loisel:'Фоланви',
  forestier:'Графиня', elder:'Госпожа Луазо / хозяйка', younger:'Госпожа Карре-Ламадон', fairy:'Монахиня',
};
const voices = computed(() => data.value?.slug === 'boule-de-suif' ? {...actors,...roles} : actors);
const catalog = ref(props.catalog);
const showMeta = ref(false);
const pane = ref('text');
const phraseList = ref();
const editor = ref();

const local = usePage().props.local_pronunciation;
const api = axios.create({baseURL:'/admin/books/', headers:{Accept:'application/json'}});
const data = ref(null);
const index = ref(0);
const selected = computed(() => data.value?.sentences[index.value]);
const words = computed(() => dialogueTokens(selected.value?.fr || '').filter(t => t.index >= 0));
const generated = computed(() => data.value?.sentences.filter(s => s.take).length || 0);
const busy = ref(false);
const recording = ref(false);
const dirty = ref(false);
const error = ref('');
const message = ref('');
const confirm = ref('');
const chapters = ref([]);
const raw = ref('');
const part = ref(0);
const dialog = ref(false);
const importKind = ref('text');
const key = computed(() => ({slug:data.value?.slug,number:data.value?.number}));
const book = computed(() => catalog.value.find(b => b.slug === key.value.slug));
const matches = computed(() => book.value?.chapters.find(c => c.number === key.value.number));
const duration = computed(() => data.value?.sentences.reduce((t,s)=>t+(s.ms||0),0) || 0);
const bookTime = computed(() => audioSummary(book.value?.chapters || []).ms - (matches.value?.ms || 0) + duration.value);
const pending = computed(() => data.value?.sentences.filter(row => missingFields(row).length).length || 0);
function selectPhrase(i) {
  index.value = i;
  nextTick(() => {
    const rect = editor.value?.getBoundingClientRect();
    if (rect && (rect.top < 60 || rect.top > window.innerHeight * .65)) editor.value.scrollIntoView({block:'start'});
  });
}
function home() {
  replace(() => reset(null));
}
function addChapter() {
  const number = Math.max(0, ...book.value.chapters.map(c => c.number)) + 1;
  reset({...data.value, number, chapter:'Глава '+number, sentences:[sentence()]}, true);
  showMeta.value = true;
}
function checkChapter() {
  const i = data.value.sentences.findIndex(row => missingFields(row).length);
  if (i < 0) return;
  selectPhrase(i);
  phraseList.value?.showCurrent();
  const row = data.value.sentences[i];
  pane.value = !row.fr || !row.translation || !row.transcription ? 'text' : !row.take ? 'audio' : 'notes';
  error.value = 'Фраза '+(i+1)+'. Проверьте поля «'+missingFields(row).join('», «')+'».';
}
const exportUrl = computed(() => '/admin/books/export?' + new URLSearchParams(key.value));
let confirmed, disposed = false;
const cancelling = ref(false);

watch(data, () => { dirty.value = true; message.value = ''; }, {deep:true,flush:'sync'});
function ask(text, action) {
  confirm.value = text;
  confirmed = action;
}
function replace(action) {
  if (dirty.value) ask('Выйти без сохранения? Изменения в этой главе пропадут.', action);
  else action();
}
function reset(content, edited = false) {
  data.value = content;
  showMeta.value = Boolean(content && !content.title);
  pane.value = 'text';
  dirty.value = edited;
  index.value = 0;
  nextTick(() => window.scrollTo(0,0));
  error.value = message.value = '';
}
function startImport() {
  error.value = '';
  importKind.value = data.value ? 'text' : 'package';
  dialog.value = true;
}
function create() {
  reset({title:'',fr:'',author:'',source:'',slug:'',number:1,chapter:'Глава 1',sentences:[sentence()]});
}
async function run(action) {
  if (busy.value) return;
  busy.value = true;
  error.value = message.value = '';
  try { await action(); }
  catch (e) {
    const response = e.response?.data;
    if (data.value && Object.keys(response?.errors || {}).some(k => /^(?:title|fr|slug|source|author|chapter|number)$/.test(k))) showMeta.value = true;
    error.value = Object.values(response?.errors || {}).flat()[0] || response?.message || e.message;
  } finally { busy.value = false; }
}
function load(slug,number) {
  run(async () => {
    const result = await api.get('chapter',{params:{slug,number}});
    if (!result.data?.sentences) throw Error('Проверьте вход в админку.');
    reset(result.data);
  });
}
async function save(publish = false) {
  const result = await api.post('save', {publish,data:data.value});
  if (!result.data?.catalog) throw Error('Не удалось подтвердить сохранение. Проверьте вход в админку.');
  catalog.value = result.data.catalog;
  result.data.transcriptions.forEach((value,i) => { data.value.sentences[i].transcription = value; });
  dirty.value = false;
  message.value = publish ? 'Глава опубликована.' : 'Черновик сохранён.';
}
async function readFile(event) {
  const upload = event.target.files[0];
  event.target.value = '';
  if (!upload) return;
  if (importKind.value === 'package') {
    replace(() => run(async () => {
      const body = new FormData();
      body.append('file',upload);
      const response = await api.post('import',body);
      if (!response.data?.sentences) throw Error('Проверьте файл главы и вход в админку.');
      reset(response.data,true);
      dialog.value = false;
      message.value = 'Записи загружены. Проверьте главу перед сохранением.';
    }));
  } else {
    raw.value = await upload.text();
    split();
  }
}
function split() {
  chapters.value = splitBook(raw.value);
  part.value = 0;
}
function importText() {
  const chapter = chapters.value[part.value];
  if (!chapter) return;
  const apply = () => {
    if (!data.value) create();
    const next = structuredClone(toRaw(chapter));
    const single = chapters.value.length === 1;
    const number = single ? data.value.number : part.value + 1;
    if (single && next.chapter === 'Глава 1') next.chapter = data.value.chapter || 'Глава '+number;
    reset({...data.value, ...next, number},true);
    dialog.value = false;
    message.value = 'Проверьте границы фраз и номер главы.';
  };
  if (data.value?.sentences.some(s=>s.fr) || dirty.value) ask('Заменить текст в редакторе выбранной главой? Изменения попадут на сайт только после публикации.', apply);
  else apply();
}
function editVoice(row) {
  if (row.voice === 'paul') delete row.narration;
  invalidateTake(row);
}
function insert() {
  data.value.sentences.splice(index.value+1,0,sentence());
  pane.value='text';
  selectPhrase(index.value+1);
}
function remove() {
  data.value.sentences.splice(index.value,1);
  selectPhrase(Math.min(index.value,data.value.sentences.length-1));
  phraseList.value?.showCurrent();
}
async function render(only) {
  recording.value = true;
  cancelling.value = false;
  try {
    await save();
    const rows = data.value.sentences;
    for (const [i,row] of rows.entries()) {
      if (disposed || cancelling.value) break;
      if (only ? i!==index.value : row.take) continue;
      message.value = 'Drama 3 · Фраза ' + (i+1) + ' из ' + rows.length + '. Не закрывайте страницу.';
      const input = {fr:row.fr,voice:row.voice,narration:row.narration};
      const {data:job} = await api.post('generate',input);
      if (!job.prompt) throw Error('Нет номера задания Drama 3.');
      const deadline = Date.now()+15*60*1000;
      while (!disposed) {
        await new Promise(resolve => setTimeout(resolve,2000));
        if (disposed) return;
        if (Date.now()>deadline) throw Error('Нет ответа от ComfyUI. Повторите озвучку недостающих фраз.');
        const {data:take} = await api.post('generate',{...input,prompt:job.prompt});
        if (take.pending) continue;
        if (!take.take) throw Error('Генератор не вернул запись.');
        Object.assign(row,take);
        await save();
        break;
      }
    }
    message.value = cancelling.value ? 'Остановлено. Готовые записи сохранены.' : 'Озвучка готова и сохранена в черновике.';
  } finally { recording.value = false; }
}
function preventLoss(e) {
  if (dirty.value || recording.value) { e.preventDefault(); e.returnValue = ''; }
}
let removeGuard;
onMounted(() => {
  window.addEventListener('beforeunload', preventLoss);
  removeGuard = router.on('before', event => {
    if (!dirty.value && !recording.value) return;
    event.preventDefault();
    if (recording.value) error.value = 'Дождитесь окончания озвучки или остановите её после текущей фразы.';
    else ask('Покинуть редактор без сохранения изменений?', () => {
      dirty.value = false;
      const {url,method,data:payload} = event.detail.visit;
      router.visit(url, {method,data:payload});
    });
  });
});
onBeforeUnmount(() => {
  removeGuard?.();
  disposed = true;
  window.removeEventListener('beforeunload',preventLoss);
});
</script>

<template>
  <shell title="Книги" compact-heading :show-practice-nav="false">
    <div class="book-editor">
      <el-alert v-if="error && !data" type="error" :closable="false" :title="error" role="alert" />
      <book-shelf v-show="!data" :catalog="catalog" :busy="busy" @open="load" @create="create" @import="startImport" />
      <template v-if="data">
        <div class="toolbar">
          <el-button :icon="Back" :disabled="busy" text @click="home">Все книги</el-button>
          <div class="group">
            <el-button :icon="Upload" :disabled="busy" @click="startImport">Импорт</el-button>
            <a v-if="matches && !dirty && !busy" :href="exportUrl" class="download"><el-icon><Download /></el-icon>Скачать с аудио</a>
          </div>
        </div>
        <section class="summary">
          <div class="heading">
            <img v-if="bookCovers.has(data.slug)" :src="bookCovers.get(data.slug)" alt="" />
            <div class="identity">
              <small>{{ data.author || 'Автор не указан' }}</small>
              <h2>{{ data.title || 'Новая книга' }}</h2>
              <span>Вся книга · {{ clock(bookTime) }} <i v-if="book">· Главы · {{ book.chapters.length + (matches ? 0 : 1) }}</i></span>
            </div>
            <el-button :icon="EditPen" :aria-expanded="showMeta" :disabled="busy" @click="showMeta=!showMeta">
              {{ showMeta ? 'Свернуть' : 'Данные книги' }}
            </el-button>
          </div>
          <el-form v-if="showMeta" class="fields" :disabled="busy" @submit.prevent>
            <label>Название по-русски<el-input v-model="data.title" /></label>
            <label>Название по-французски<el-input v-model="data.fr" /></label>
            <label>Автор<el-input v-model="data.author" /></label>
            <label>Адрес книги (латиницей)<el-input v-model="data.slug" placeholder="boule-de-suif" /></label>
            <label>Номер главы<el-input-number v-model="data.number" :min="1" :max="9999" :precision="0" /></label>
            <label>Название главы<el-input v-model="data.chapter" /></label>
            <label>Ссылка на оригинал<el-input v-model="data.source" /></label>

          </el-form>
          <div class="chapter">
            <el-select v-if="book" :model-value="matches?.number" :placeholder="data.chapter || 'Открыть главу'" aria-label="Глава" :disabled="busy"
              @change="n => replace(() => load(data.slug,n))">
              <el-option v-for="c in book.chapters" :key="c.number" :value="c.number"
                :label="c.number+'. '+(c===matches ? data.chapter : c.chapter)+(c.draft?' · черновик':'')" />
            </el-select>
            <b v-else>{{ data.chapter }}</b>
            <el-button v-if="book" :icon="Plus" text type="primary" :disabled="busy" @click="replace(addChapter)">Новая глава</el-button>
            <span class="meter"><el-icon><Headset /></el-icon>Глава · {{ clock(duration) }}</span>
            <span>Озвучено {{ generated }} из {{ data.sentences.length }}</span>
          </div>
          <div class="save-bar">
            <b class="state" :class="{changed:dirty, published:matches && !matches.draft && !dirty}">
              {{ dirty ? 'Есть изменения' : !matches ? 'Новая глава' : matches.draft ? 'Черновик' : 'Опубликовано' }}
            </b>
            <button v-if="pending" class="pending" :disabled="busy" @click="checkChapter">Доработать · {{ pending }} <el-icon><ArrowRight /></el-icon></button>
            <el-button v-if="local && generated<data.sentences.length && !recording" :disabled="busy" @click="run(() => render(false))">Озвучить недостающие</el-button>
            <el-button v-if="recording" :disabled="cancelling" @click="cancelling=true">{{ cancelling ? 'Завершаем фразу…' : 'Остановить после фразы' }}</el-button>
            <el-button :disabled="busy" @click="run(() => save())">Сохранить черновик</el-button>
            <el-button type="primary" :disabled="busy" @click="pending ? checkChapter() : ask('Опубликовать главу «'+data.chapter+'»? Она станет доступна всем читателям.',() => run(() => save(true)))">Опубликовать главу</el-button>
          </div>
          <el-alert v-if="error" type="error" :closable="false" :title="error" role="alert" />
          <el-alert v-else-if="message" :type="recording?'info':'success'" :closable="false" :title="message" role="status" />
        </section>
        <div class="columns">
          <phrase-list :key="data.slug+'/'+data.number" ref="phraseList" :rows="data.sentences" :active="index" :busy="busy" :voices="voices" @select="selectPhrase" />
          <section v-if="selected" ref="editor" class="edit">
            <div class="phrase-heading">
              <h3>Фраза {{ index+1 }} <small>из {{ data.sentences.length }}</small></h3>
              <div class="group">
                <el-button :icon="ArrowLeft" aria-label="Предыдущая фраза" :disabled="busy || index===0" @click="selectPhrase(index-1)" />
                <el-button :icon="ArrowRight" aria-label="Следующая фраза" :disabled="busy || index===data.sentences.length-1" @click="selectPhrase(index+1)" />
                <el-button :icon="Plus" :disabled="busy" @click="insert">Добавить фразу</el-button>
                <el-button :icon="Delete" aria-label="Удалить фразу" type="danger" plain :disabled="busy || data.sentences.length===1" @click="ask('Удалить фразу '+(index+1)+' и её сноски?',remove)" />
              </div>
            </div>
            <el-form :key="index" :disabled="busy" label-position="top" @submit.prevent>
              <label>Французский оригинал
                <el-input v-model="selected.fr" lang="fr" class="original" type="textarea" :autosize="{minRows:2}" placeholder="Введите фразу на французском" @input="invalidateTake(selected)" />
              </label>
              <div class="row-info">
                <el-checkbox v-model="selected.paragraph">Новый абзац</el-checkbox>
                <span :class="{missing:!selected.take}"><el-icon><Headset /></el-icon>{{ voices[selected.voice] }} · {{ selected.take ? clock(selected.ms) : 'Без аудио' }}</span>
              </div>
              <div class="tabs">
                <button v-for="[id,title] in [['text','Перевод и произношение'],['audio','Озвучка'],['notes','Сноски · '+selected.notes.length]]" :key="id"
                  type="button" :aria-pressed="pane===id" @click="pane=id">{{ title }}</button>
              </div>
              <template v-if="pane==='text'">
                <label>Перевод<el-input v-model="selected.translation" type="textarea" :autosize="{minRows:2}" placeholder="Перевод на русский" /></label>
                <label>Произношение русскими буквами<el-input v-model="selected.transcription" placeholder="Иль фэ эн: фруа дё кана́р !" type="textarea" :autosize="{minRows:2}" /></label>
                <small>При совпадении числа слов регистр и пунктуация берутся из оригинала. Сохраните ударения и «н:» для носовых звуков.</small>
              </template>
              <template v-else-if="pane==='audio'">
                <div class="voice-controls">
                  <label>Голос
                    <el-select v-model="selected.voice" aria-label="Голос" @change="editVoice(selected)">
                      <el-option v-for="(label,id) in voices" :key="id" :label="label" :value="id"/>
                    </el-select>
                  </label>
                  <el-button v-if="local" :disabled="busy || !selected.fr?.trim()" @click="run(() => render(true))">{{ selected.take?'Переозвучить':'Озвучить' }} · Drama 3</el-button>
                </div>
                <label v-if="selected.voice!=='paul'">Слова автора внутри реплики · Paul
                  <el-input v-model="selected.narration" lang="fr" placeholder="Точный фрагмент оригинала, если есть" @input="invalidateTake(selected)" />
                </label>
                <small>После изменения оригинала, голоса или слов автора потребуется новая запись.</small>
                <template v-if="selected.take">
                  <lesson-dialogue-player :key="selected.take" :src="'/admin/books/audio/'+selected.take" :text="selected.fr" :starts="selected.starts" />
                  <details>
                    <summary>Подсветка слов · начало в миллисекундах</summary>
                    <div class="marks">
                      <label v-for="(token,i) in words" :key="i">{{ token.text }}
                        <el-input-number v-model="selected.starts[i]" :controls="false" :min="0" :max="selected.ms-1" :precision="0" />
                      </label>
                    </div>
                  </details>
                </template>
                <small v-else-if="!local">Озвучка доступна локально. На хостинг можно импортировать главу с аудио.</small>
              </template>
              <template v-else>
                <small>Скопируйте выражение из оригинала. Читатель увидит пояснение при нажатии на него.</small>
                <div v-for="(note,i) in selected.notes" :key="i" class="note">
                  <label>Выражение {{ i+1 }}<el-input v-model="note.phrase" lang="fr" /></label>
                  <el-button plain type="danger" :icon="Delete" :aria-label="'Убрать сноску '+(i+1)" @click="selected.notes.splice(i,1)" />
                  <small v-if="note.phrase && !selected.fr.includes(note.phrase)" class="missing">Проверьте написание. Такого выражения нет в оригинале.</small>
                  <label>Пояснение<el-input v-model="note.body" type="textarea" :autosize="{minRows:2}" /></label>
                </div>
                <el-button :icon="Plus" @click="selected.notes.push({phrase:'',body:''})">Добавить сноску</el-button>
              </template>
            </el-form>
          </section>
        </div>
      </template>
    </div>
    <afr-dialog v-model="dialog" scroll-body width="40rem" :close-on-click-modal="!busy">
      <template #header>Импорт главы</template>
      <div class="grid gap-3">
        <el-radio-group v-model="importKind" :disabled="busy">
          <el-radio-button value="text">Французский текст</el-radio-button>
          <el-radio-button value="package">Глава с аудио</el-radio-button>
        </el-radio-group>
        <input class="max-w-full" :disabled="busy" type="file" :accept="importKind==='text'?'.txt':'.json'" @change="readFile" />
        <template v-if="importKind==='text'">
          <p>Вставьте текст или откройте TXT. Каждая строка начинает абзац. Заголовки «Chapitre I» или «# Название» отделяют главы.</p>
          <el-input v-model="raw" type="textarea" :rows="7" @input="split" />
          <el-select v-if="chapters.length" v-model="part" :teleported="false" aria-label="Глава для импорта">
            <el-option v-for="(c,i) in chapters" :key="i" :value="i" :label="c.chapter+' · фраз '+c.sentences.length" />
          </el-select>
          <el-button type="primary" :disabled="busy || !chapters.length" @click="importText">Открыть главу в редакторе</el-button>
        </template>
        <p v-else>Загрузите JSON, скачанный из редактора. После проверки сохраните или опубликуйте главу.</p>
        <p v-if="error" role="alert">{{ error }}</p>
      </div>
    </afr-dialog>
    <afr-dialog :model-value="Boolean(confirm)" width="28rem" @update:model-value="confirm=''">
      <template #header>Книги</template>
      <p>{{ confirm }}</p>
      <div class="mt-4 flex justify-end">
        <el-button @click="confirm=''">Отмена</el-button>
        <el-button type="primary" @click="confirm=''; confirmed()">Подтвердить</el-button>
      </div>
    </afr-dialog>
  </shell>
</template>

<style scoped>
.book-editor {
  --el-color-primary:#096da7; --el-color-primary-light-3:#2387bd; --el-color-primary-light-9:#e9f5ff;
  --el-border-radius-base:9px; color:#183554; display:grid; gap:14px; min-width:0;
}
.book-editor :deep(.el-button) { margin:0; font-weight:550; min-height:36px; }
.book-editor :deep(.el-button.is-disabled) { font-weight:500; }
.toolbar,.group,.heading,.chapter,.save-bar,.phrase-heading,.row-info,.voice-controls,.row-info span,.meter,.download,.pending {
  display:flex; flex-wrap:wrap; align-items:center; gap:8px;
}
.toolbar,.phrase-heading,.row-info { justify-content:space-between; }
.toolbar { padding-top:5px; }
.toolbar > .el-button { padding-left:3px; color:#075985; }
.download,.pending { font-size:13px; font-weight:600; color:#08689c; gap:5px; min-height:34px; }
.download:hover,.pending:hover { text-decoration:underline; }
.summary,.edit { background:white; border:1px solid #dce5ef; border-radius:15px; padding:18px; min-width:0; box-shadow:0 3px 8px #34577706; }
.summary { display:grid; gap:15px; }
.heading { gap:16px; }
.heading img { width:118px; border-radius:10px; }
.identity { min-width:0; flex:1; }
h2,h3 { font-weight:700; color:#102f50; letter-spacing:-.02em; margin:0; }
h2 { font-size:22px; line-height:1.35; }
h3 { font-size:18px; }
small,.identity span,.chapter,.row-info span { font-size:13px; color:#526b87; line-height:1.55; }
.identity i { font-style:normal; }
.chapter { gap:10px; padding-top:13px; border-top:1px solid #e8eef5; }
.chapter .el-select { width:min(100%,295px); }
.meter { margin-left:auto; color:#1e587c; font-weight:600; }
.save-bar { background:#f5f8fc; border-radius:11px; padding:9px; }
.state { padding:5px 9px; color:#935612; font-size:12px; font-weight:650; background:#fff3dc; border-radius:7px; margin-right:auto; }
.published { color:#146754; background:#dff5eb; }
.changed { color:#804309; background:#ffedd2; }
.book-editor label { display:grid; min-width:0; font-size:14px; font-weight:600; gap:6px; }
.book-editor label.el-checkbox { display:inline-flex; gap:0; }
.fields,.marks { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr)); gap:14px; }
.fields label:last-child { grid-column:1/-1; }
.fields .el-input-number,.marks .el-input-number { width:100%; }
.columns { display:grid; grid-template-columns:clamp(270px,30%,335px) minmax(0,1fr); gap:14px; align-items:start; }
.edit { scroll-margin-top:78px; }
.phrase-heading { margin-bottom:16px; }
.phrase-heading .group { gap:6px; }
.phrase-heading .el-button { padding:0 10px; }
.edit .el-form { display:grid; min-width:0; gap:14px; }
.edit :deep(.el-textarea__inner) { padding:10px 12px; font-size:15px; font-weight:400; line-height:1.6; color:#213c5c; }
.edit :deep(.original textarea) { font:18px/1.5 Georgia,serif; color:#122f50; }
.row-info { margin-top:-10px; }
.row-info span { color:#166e5d; gap:6px; }
.tabs { display:flex; gap:4px; background:#eef4fb; padding:4px; border-radius:11px; }
.tabs button { flex:auto; line-height:1.25; padding:10px 6px; border-radius:8px; color:#355673; font-weight:600; font-size:14px; }
.tabs [aria-pressed=true] { background:#096da7; color:white; box-shadow:0 2px 6px #0f467321; }
.voice-controls { align-items:end; }
.voice-controls label { flex:1 1 190px; }
.note { display:grid; grid-template-columns:minmax(0,1fr) auto; align-items:end; gap:10px; padding:12px; background:#f3f7fc; border-radius:10px; }
.note label:last-child,.note small { grid-column:1/-1; }
.row-info .missing,.missing { color:#975710; }
summary { color:#126392; font-size:14px; font-weight:600; cursor:pointer; }
.marks { grid-template-columns:repeat(auto-fill,minmax(95px,1fr)); gap:8px; margin-top:12px; }
.edit :deep(.speed-options) { background:#eff6ff; border-color:#bfdbfe; }
.edit :deep(.speed-label),.edit :deep(.speed-option) { color:#075985; }
.edit :deep(.speed-option[aria-pressed=true]) { background:#0369a1; color:#fff; box-shadow:none; }
.edit :deep(.speed-option[aria-pressed=false]:hover) { background:#dbeafe; }
@media(max-width:1050px) {
  .meter { margin-left:0; }
  .chapter .el-select { flex:1 1 240px; }
}
@media(max-width:850px) {
  .columns { grid-template-columns:minmax(0,1fr); }
  .edit,.summary { padding:13px; }
}
@media(max-width:600px) {
  .book-editor { gap:10px; }
  .toolbar,.toolbar .group { gap:5px; }
  .toolbar .el-button,.download { font-size:12px; padding-inline:5px; }
  .heading img { width:77px; }
  .heading { gap:10px; }
  h2 { font-size:19px; }
  .heading .el-button,.chapter .el-select { flex-basis:100%; }
  .chapter,.save-bar { gap:7px; }
  .chapter .el-button { padding:0; margin-right:auto; }
  .save-bar .el-button { flex:1 1 140px; min-height:40px; }
  .tabs button { font-size:12px; padding:7px 4px; min-height:44px; }
  .tabs button:first-child { flex-basis:42%; }
  .tabs button:last-child { flex-basis:28%; }
  .edit :deep(.el-textarea__inner) { font-size:16px; }
}
</style>
