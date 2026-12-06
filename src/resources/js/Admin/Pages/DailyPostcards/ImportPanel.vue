<script setup>
import { computed, ref } from 'vue';
import { Download } from '@element-plus/icons-vue';
import axios from 'axios';
import { preparePostcards } from './postcardFiles.js';
import { savePostcards } from './savePostcards.js';

const emit = defineEmits(['saved', 'busy']);
const folder = ref(null);
const files = ref(null);
const calendar = ref(null);
const rows = ref([]);
const busy = ref(false);
const message = ref('');
const pending = computed(() => rows.value.filter(row => !row.error && !row.saved));
const errors = computed(() => rows.value.filter(row => row.error));
const added = computed(() => rows.value.filter(row => row.saved === 'created').length);
const updated = computed(() => rows.value.filter(row => row.saved === 'updated').length);

function setBusy(value) {
  busy.value = value;
  emit('busy', value);
}

async function select(event) {
  const selection = Array.from(event.target.files);
  event.target.value = '';
  if (!selection.length) return;
  setBusy(true);
  message.value = 'Читаем файлы…';
  rows.value = [];
  try {
    rows.value = await preparePostcards(selection);
    message.value = rows.value.length ? '' : 'В выбранной папке нет файлов .txt.';
  } finally {
    setBusy(false);
  }
}

async function upload() {
  if (busy.value || !pending.value.length) return;
  const queue = [...pending.value];
  setBusy(true);
  message.value = '';
  try {
    for (let offset = 0; offset < queue.length; offset += 20) {
      const batch = queue.slice(offset, offset + 20);
      const results = await savePostcards(batch.map(row => row.card));
      for (const row of batch) {
        const result = results[row.card.day_key];
        if (result.error) row.error = result.error;
        else {
          row.saved = result.created ? 'created' : 'updated';
          emit('saved', row.card.day_key);
        }
      }
    }
    message.value = 'Загрузка завершена.';
  } catch {
    message.value = 'Загрузка прервалась. Проверьте соединение и вход в админку, затем продолжите.';
  } finally {
    setBusy(false);
  }
}

async function importCalendar(event) {
  const [file] = event.target.files;
  event.target.value = '';
  if (!file || busy.value) return;
  setBusy(true);
  rows.value = [];
  message.value = 'Загружаем календарь…';
  try {
    const form = new FormData();
    form.append('calendar', file);
    const { data } = await axios.post(route('admin.daily-postcards.import'), form, {
      headers: { Accept: 'application/json' },
    });
    if (!Array.isArray(data?.days)) throw new Error();
    for (const day of data.days) emit('saved', day);
    message.value = `Календарь загружен. Добавлено: ${data.created}. Обновлено: ${data.updated}.`;
  } catch (error) {
    if (error.response?.status === 413) {
      message.value = 'Файл превышает допустимый размер загрузки на сервере.';
    } else {
      message.value = error.response?.data?.errors?.calendar?.[0]
        ?? 'Не удалось загрузить календарь. Проверьте соединение и вход в админку.';
    }
  } finally {
    setBusy(false);
  }
}
</script>

<template>
  <section class="rounded-xl border border-sky-100 bg-white p-4 sm:p-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h2 class="font-semibold text-slate-800">Импорт и экспорт открыток</h2>
      <el-link type="primary" :icon="Download" :disabled="busy" :href="route('admin.daily-postcards.export')"
        download="daily_postcards.json">Скачать календарь (JSON)</el-link>
    </div>
    <p class="mt-1 text-sm leading-relaxed text-slate-600">Загрузите весь календарь одним файлом <code>daily_postcards.json</code> или выберите TXT-файлы для отдельных дней. Открытки с совпадающими датами будут перезаписаны.</p>
    <details class="my-3 text-sm text-slate-600">
      <summary class="w-fit cursor-pointer font-medium text-sky-800">Формат TXT и пример</summary>
      <p class="mt-2">Сохраните файл в UTF-8. Назовите его <code>12-02.txt</code> или <code>2026-12-02.txt</code>. Для другого имени укажите дату первой строкой, как в примере.</p>
      <pre class="my-2 whitespace-pre-wrap rounded-lg bg-slate-50 p-3 text-xs leading-relaxed">12-02
Рубрика: На каждый день
FR: Ça marche !
Транскрипция: Са марш!
Перевод: Договорились!</pre>
      <p>Текст каждого поля может занимать несколько строк. Рубрика необязательна. Для загадки добавьте поле «Ответ:».</p>
    </details>
    <input ref="folder" type="file" webkitdirectory multiple hidden @change="select">
    <input ref="files" type="file" accept=".txt,text/plain" multiple hidden @change="select">
    <input ref="calendar" type="file" accept=".json,application/json" hidden @change="importCalendar">
    <div class="flex flex-wrap gap-2">
      <el-button type="primary" :disabled="busy" @click="calendar.click()">Импортировать JSON</el-button>
      <el-button class="!ml-0" :disabled="busy" @click="folder.click()">Выбрать папку TXT</el-button>
      <el-button class="!ml-0" :disabled="busy" @click="files.click()">Выбрать TXT-файлы</el-button>
      <el-button v-if="pending.length" type="primary" class="!ml-0" :loading="busy" @click="upload">
        {{ added + updated ? 'Продолжить' : 'Загрузить' }} ({{ pending.length }})
      </el-button>
    </div>
    <div aria-live="polite" class="mt-2 text-sm text-slate-700">
      <p v-if="message">{{ message }}</p>
      <p v-if="rows.length">Файлов {{ rows.length }} · Добавлено {{ added }} · Обновлено {{ updated }} · Ошибок {{ errors.length }}</p>
    </div>
    <ul v-if="errors.length" class="mt-2 max-h-48 space-y-1 overflow-y-auto rounded-lg bg-red-50 p-3 text-sm text-red-800">
      <li v-for="row in errors" :key="row.name" class="break-words"><strong>{{ row.name }}</strong> — {{ row.error }}</li>
    </ul>
  </section>
</template>
