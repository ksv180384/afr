<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import AdminLayout from '@/Admin/Layouts/AdminLayout.vue';
import { dayKey, dayLabel, readPostcard } from '@/Helpers/dailyPostcards.js';
import ImportPanel from './ImportPanel.vue';
import { savePostcards } from './savePostcards.js';

const props = defineProps({ days: { type: Array, required: true } });
const filled = ref(new Set(props.days));
const today = ref('');
const month = ref(1);
const months = ['Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь'];
const keys = computed(() => Array.from({ length: new Date(2000, month.value, 0).getDate() },
  (_, index) => dayKey(new Date(2000, month.value - 1, index + 1))));
const monthCount = computed(() => keys.value.filter(key => filled.value.has(key)).length);
const importing = ref(false);
const saving = ref(false);
const loading = ref(false);
const open = ref(false);
const selected = ref('');
const draft = ref(null);
const error = ref('');
const notice = ref('');
const fields = [
  { key: 'french', label: 'Французский текст', lang: 'fr', max: 8000, rows: 3 },
  { key: 'transcription', label: 'Транскрипция', max: 8000, rows: 2 },
  { key: 'translation', label: 'Перевод', max: 8000, rows: 3 },
  { key: 'category', label: 'Рубрика', optional: true, max: 80 },
  { key: 'answer', label: 'Ответ на загадку', optional: true, max: 2000, rows: 2 },
];

onMounted(() => {
  const date = new Date();
  today.value = dayKey(date);
  month.value = date.getMonth() + 1;
});

async function edit(key) {
  selected.value = key;
  open.value = true;
  loading.value = true;
  error.value = '';
  notice.value = '';
  draft.value = null;
  try {
    const card = await readPostcard(key);
    if (selected.value !== key) return;
    draft.value = card ?? { day_key: key, french: '', transcription: '', translation: '', category: '', answer: '' };
  } catch {
    if (selected.value === key) error.value = 'Не удалось открыть карточку. Попробуйте ещё раз.';
  } finally {
    if (selected.value === key) loading.value = false;
  }
}

async function save() {
  if (!draft.value || saving.value) return;
  const key = selected.value;
  error.value = '';
  saving.value = true;
  try {
    const results = await savePostcards([draft.value]);
    if (results[key].error) {
      error.value = results[key].error;
      return;
    }
    filled.value.add(key);
    notice.value = 'Открытка на ' + dayLabel(key) + ' сохранена.';
    open.value = false;
  } catch {
    error.value = 'Не удалось сохранить открытку. Проверьте соединение и вход в админку.';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <admin-layout title="Открытки дня">
    <Head title="Открытки дня — Панель администратора" />
    <main class="mx-auto grid w-full max-w-3xl gap-4 p-3 sm:p-5">
      <section class="rounded-xl border border-sky-100 bg-white p-4 sm:p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h1 class="text-xl font-semibold text-sky-950">Календарь открыток</h1>
          <span class="text-sm text-slate-500">Заполнено {{ filled.size }} из 366</span>
        </div>
        <p class="mt-1 text-sm text-slate-600">Выберите день, чтобы добавить или отредактировать открытку. Даты повторяются каждый год.</p>
        <div class="my-4 flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-1">
            <button type="button" class="month-step" aria-label="Предыдущий месяц" @click="month = (month + 10) % 12 + 1">‹</button>
            <select v-model.number="month" aria-label="Месяц" class="rounded-md border-sky-200 py-1.5 pl-3 pr-8 text-sm font-semibold text-sky-950">
              <option v-for="(label, i) in months" :key="label" :value="i + 1">{{ label }}</option>
            </select>
            <button type="button" class="month-step" aria-label="Следующий месяц" @click="month = month % 12 + 1">›</button>
          </div>
          <span class="text-sm text-slate-600">С открыткой {{ monthCount }} из {{ keys.length }}</span>
        </div>
        <div class="calendar-grid">
          <button v-for="(key, index) in keys" :key="key" type="button" class="calendar-day"
            :class="{ filled: filled.has(key) }" :disabled="importing || saving"
            :aria-current="key === today ? 'date' : undefined"
            :aria-label="dayLabel(key) + (filled.has(key) ? ', редактировать открытку' : ', добавить открытку')"
            @click="edit(key)">
            {{ index + 1 }}
            <span v-if="filled.has(key)" aria-hidden="true" class="day-mark"></span>
          </button>
        </div>
        <p v-if="notice" role="status" class="mt-3 text-sm text-emerald-800">{{ notice }}</p>
      </section>
      <import-panel @saved="filled.add($event)" @busy="importing = $event" />
    </main>
    <afr-dialog v-model="open" width="36rem" scroll-body>
      <template #header>Открытка на {{ selected ? dayLabel(selected) : '' }}</template>
      <p v-if="loading" role="status">Загружаем открытку…</p>
      <form v-if="draft" id="postcard-editor" class="grid gap-3" @submit.prevent="save">
        <div v-for="field in fields" :key="field.key">
          <label :for="'card-' + field.key" class="mb-1 block text-sm font-semibold text-slate-700">
            {{ field.label }} <span v-if="field.optional" class="font-normal text-slate-500">(необязательно)</span>
          </label>
          <el-input v-model="draft[field.key]" :id="'card-' + field.key" :type="field.rows ? 'textarea' : 'text'"
            :rows="field.rows" :lang="field.lang" :required="!field.optional" :maxlength="field.max" :disabled="saving" />
        </div>
      </form>
      <p v-if="error" role="alert" class="mt-2 text-sm text-red-700">{{ error }}</p>
      <template #footer>
        <div class="flex justify-end gap-2">
          <el-button @click="open = false">Закрыть</el-button>
          <el-button v-if="!draft && error" type="primary" @click="edit(selected)">Повторить</el-button>
          <el-button v-else type="primary" form="postcard-editor" native-type="submit" :disabled="!draft" :loading="saving">Сохранить</el-button>
        </div>
      </template>
    </afr-dialog>
  </admin-layout>
</template>

<style scoped>
.calendar-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: clamp(.25rem, 1vw, .5rem); }
.month-step { @apply size-9 rounded-md text-xl text-sky-800 hover:bg-sky-50; }
.calendar-day { @apply relative min-h-11 rounded-md border border-dashed border-slate-300 text-sm text-slate-600; }
.calendar-day.filled { @apply border-solid border-sky-100 bg-sky-50 text-sky-950; }
.calendar-day:hover { @apply border-sky-400 bg-sky-100; }
.calendar-day[aria-current="date"] { @apply border-sky-600 font-bold; }
.calendar-day:focus-visible, .month-step:focus-visible { @apply outline outline-2 outline-offset-1 outline-sky-600; }
.day-mark { @apply absolute bottom-1 left-1/2 size-1 -translate-x-1/2 rounded-full bg-sky-600; }
</style>
