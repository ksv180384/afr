<script setup>
import { computed, onMounted, ref } from 'vue';
import { ArrowLeft, ArrowRight } from '@element-plus/icons-vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import Shell from '@/Admin/Pages/DailySession/Shell.vue';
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
  <Shell title="Открытки дня" heading="Открытки дня" :show-practice-nav="false">
    <template #context><p>Календарь повторяется каждый год и включает 29 февраля.</p></template>
    <template #summary>
      <div class="section-stat"><span>Дней с открыткой</span><strong>{{ filled.size }} из 366</strong></div>
    </template>
    <main>
      <section class="section-card" aria-labelledby="postcard-calendar">
        <div class="section-toolbar">
          <h2 id="postcard-calendar">Календарь открыток</h2>
          <div class="month-picker">
            <el-button :icon="ArrowLeft" aria-label="Предыдущий месяц" @click="month = (month + 10) % 12 + 1" />
            <el-select v-model="month" aria-label="Месяц">
              <el-option v-for="(label, i) in months" :key="label" :value="i + 1" :label="label" />
            </el-select>
            <el-button :icon="ArrowRight" aria-label="Следующий месяц" @click="month = month % 12 + 1" />
          </div>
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
        <div class="calendar-footer">
          <span><i class="legend-mark" aria-hidden="true"></i> Есть открытка</span>
          <span aria-live="polite">Заполнено за месяц · {{ monthCount }} из {{ keys.length }}</span>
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
  </Shell>
</template>

<style scoped>
.month-picker { display: flex; align-items: center; gap: .35rem; }
.month-picker .el-select { width: 8.5rem; }
.calendar-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: clamp(.2rem, 1cqw, .65rem); }
.calendar-day { position: relative; min-height: clamp(44px, 7cqw, 62px); border: 1px dashed var(--practice-border); border-radius: .55rem; background: white; color: var(--practice-muted); }
.calendar-day.filled { border-style: solid; background: var(--practice-accent); color: var(--practice-ink); }
.calendar-day[aria-current="date"] { border-color: var(--practice-blue); box-shadow: inset 0 0 0 1px var(--practice-blue); font-weight: 700; }
.calendar-day:enabled:hover, .calendar-day:focus-visible { border-color: var(--practice-blue); color: var(--practice-blue-hover); }
.day-mark, .legend-mark { width: 5px; height: 5px; border-radius: 50%; background: var(--practice-blue); }
.day-mark { position: absolute; bottom: .28rem; left: calc(50% - 2.5px); }
.calendar-footer { display: flex; align-items: center; justify-content: space-between; gap: .5rem; flex-wrap: wrap; margin-top: .8rem; color: var(--practice-muted); font-size: .82rem; }
.calendar-footer > span:first-child { display: inline-flex; align-items: center; gap: .4rem; }
</style>
