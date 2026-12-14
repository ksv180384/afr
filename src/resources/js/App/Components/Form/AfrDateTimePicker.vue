<script setup>
import { computed, nextTick, ref } from 'vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import AfrButton from './AfrButton.vue';
import AfrInputErrorMessage from './AfrInputErrorMessage.vue';
import AfrSelect from './Select/AfrSelect.vue';
import AfrOption from './Select/AfrOption.vue';
import { dateLabel, monthDays, nextSlot, pad, profileMinute, roundUpToSlot, shiftDay, shiftMonth, slotMinutes } from './dateTimePicker.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({
  id: { type: String, required: true },
  timezone: { type: String, required: true },
  label: { type: String, default: 'Дата и время' },
  minuteStep: { type: Number, default: 1, validator: step => Number.isInteger(step) && step > 0 && 60 % step === 0 },
});
const model = defineModel({ type: String, default: '' });
const trigger = ref(null);
const grid = ref(null);
const open = ref(false);
const today = ref('');
const earliest = ref('');
const month = ref('');
const selected = ref('');
const hours = ref('');
const minutes = ref('');
const error = ref('');
const shortcuts = [['Сегодня', 0], ['Завтра', 1], ['Через неделю', 7]];
const weekdays = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];
const draft = computed(() => selected.value + 'T' + hours.value + ':' + minutes.value);
const firstDay = computed(() => earliest.value.slice(0, 10));
const minTime = computed(() => selected.value === firstDay.value ? earliest.value.slice(11) : '00:00');
const minuteOptions = computed(() => slotMinutes(selected.value, props.timezone, props.minuteStep));
const days = computed(() => monthDays(month.value));
const selectionVisible = computed(() => selected.value.startsWith(month.value));
const tabDay = computed(() => selectionVisible.value
  ? selected.value
  : days.value.find(item => item.day >= firstDay.value)?.day);

defineExpose({ focus: () => trigger.value?.focus() });

function show() {
  const now = new Date();
  today.value = profileMinute(props.timezone, now).slice(0, 10);
  earliest.value = nextSlot(props.timezone, props.minuteStep, now);
  const start = model.value > earliest.value
    ? roundUpToSlot(model.value, slotMinutes(model.value.slice(0, 10), props.timezone, props.minuteStep))
    : earliest.value;
  hours.value = start.slice(11, 13);
  minutes.value = start.slice(14);
  selectDay(start.slice(0, 10));
  open.value = true;
}

function selectDay(day) {
  month.value = day.slice(0, 7);
  selected.value = day;
  if (draft.value < earliest.value) {
    hours.value = minTime.value.slice(0, 2);
    minutes.value = minTime.value.slice(3);
  }
  error.value = '';
}

function setHour(hour) {
  hours.value = hour;
  if (draft.value < earliest.value) minutes.value = minTime.value.slice(3);
  error.value = '';
}

async function moveFocus(event, day) {
  const offsets = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
  if (!Object.hasOwn(offsets, event.key)) return;
  event.preventDefault();
  const target = shiftDay(day, offsets[event.key]);
  if (target < firstDay.value) return;
  month.value = target.slice(0, 7);
  await nextTick();
  grid.value?.querySelector('[data-day="' + target + '"]')?.focus();
}

function confirm() {
  if (draft.value < nextSlot(props.timezone, props.minuteStep)) {
    error.value = 'Это время уже прошло. Выберите более позднее время.';
    return;
  }
  model.value = draft.value;
  open.value = false;
}
</script>

<template>
  <button
    :id="id"
    ref="trigger"
    v-bind="$attrs"
    type="button"
    class="date-trigger"
    aria-haspopup="dialog"
    :aria-expanded="open"
    :aria-label="label + (model ? ', ' + dateLabel(model.slice(0, 10)) + ' в ' + model.slice(11) : ', выбрать')"
    @click="show"
  >
    <span class="date-icon"><DailyPracticeIcon name="calendar" /></span>
    <span v-if="model" class="date-value">
      <strong>{{ dateLabel(model.slice(0, 10)) }}</strong>
      <span><DailyPracticeIcon name="clock" />{{ model.slice(11) }}</span>
    </span>
    <span v-else>Выбрать дату и время</span>
    <DailyPracticeIcon class="arrow" name="chevron" />
  </button>

  <AfrDialog v-model="open" width="27rem" scroll-body>
    <template #header>{{ label }}</template>
    <div class="picker">
      <div class="shortcuts">
        <button
          v-for="[title, offset] in shortcuts"
          :key="offset"
          type="button"
          :disabled="shiftDay(today, offset) < firstDay"
          :aria-pressed="selected === shiftDay(today, offset)"
          @click="selectDay(shiftDay(today, offset))"
        >{{ title }}</button>
      </div>
      <div class="month-nav">
        <button
          type="button"
          aria-label="Предыдущий месяц"
          :disabled="month <= firstDay.slice(0, 7)"
          @click="month = shiftMonth(month, -1)"
        ><DailyPracticeIcon name="chevron" class="rotate-180" /></button>
        <strong aria-live="polite">{{ dateLabel(month + '-01', { month: 'long', year: 'numeric' }) }}</strong>
        <button type="button" aria-label="Следующий месяц" @click="month = shiftMonth(month, 1)">
          <DailyPracticeIcon name="chevron" />
        </button>
      </div>
      <div ref="grid" role="group" aria-label="День" class="days">
        <span v-for="name in weekdays" :key="name" aria-hidden="true">{{ name }}</span>
        <button
          v-for="{ day, number, column } in days"
          :key="day"
          :data-day="day"
          :style="{ gridColumn: column }"
          type="button"
          :tabindex="tabDay === day ? 0 : -1"
          :disabled="day < firstDay"
          :aria-label="dateLabel(day)"
          :aria-current="day === today ? 'date' : undefined"
          :aria-pressed="day === selected"
          @keydown="moveFocus($event, day)"
          @click="selectDay(day)"
        >{{ number }}</button>
      </div>
      <div class="time-row">
        <div class="min-w-0">
          <span class="time-heading"><DailyPracticeIcon name="clock" /> Время</span>
          <div class="zone">{{ timezone }}</div>
        </div>
        <div class="time-inputs">
          <AfrSelect :model-value="hours" native aria-label="Часы" @change="setHour">
            <AfrOption
              v-for="hour in 24"
              :key="hour"
              :label="pad(hour - 1)"
              :value="pad(hour - 1)"
              :disabled="pad(hour - 1) < minTime.slice(0, 2)"
            />
          </AfrSelect>
          <span aria-hidden="true">:</span>
          <AfrSelect v-model="minutes" native aria-label="Минуты" @change="error = ''">
            <AfrOption
              v-for="minute in minuteOptions"
              :key="minute"
              :label="minute"
              :value="minute"
              :disabled="hours + ':' + minute < minTime"
            />
          </AfrSelect>
        </div>
      </div>
      <AfrInputErrorMessage v-if="error" notice role="alert">{{ error }}</AfrInputErrorMessage>
    </div>
    <template #footer>
      <div class="confirm-row">
        <span aria-live="polite">
          <template v-if="selectionVisible">{{ dateLabel(selected, { day: 'numeric', month: 'long' }) }}, {{ hours }}:{{ minutes }}</template>
          <template v-else>Выберите день</template>
        </span>
        <AfrButton class="confirm" :disabled="!selectionVisible" @click="confirm">
          <DailyPracticeIcon name="check" />Готово
        </AfrButton>
      </div>
    </template>
  </AfrDialog>
</template>

<style scoped>
.date-trigger { @apply flex min-h-12 w-full items-center gap-2 rounded-lg border border-slate-300 bg-white p-2 text-left text-[13px] text-slate-700 hover:border-sky-600 hover:bg-sky-50; }
.date-trigger:focus-visible, .picker button:focus-visible, .confirm:focus-visible { @apply outline outline-2 outline-offset-2 outline-sky-700; }
.date-trigger[aria-invalid="true"] { @apply border-rose-400 ring-2 ring-rose-50; }
.date-icon { @apply grid size-8 shrink-0 place-items-center rounded-lg bg-sky-100 text-sky-800; }
.date-icon svg { @apply size-5; }
.date-trigger .arrow { @apply ml-auto size-4 text-slate-500; }
.date-value { @apply grid gap-0.5 text-sm text-sky-950; }
.date-value span { @apply flex items-center gap-1 text-xs tabular-nums text-slate-600; }
.date-value svg { @apply size-3.5; }
.picker { @apply text-sm text-slate-700; }
.picker button { @apply motion-safe:transition-colors; }
.picker button:disabled { @apply cursor-not-allowed text-slate-300; }
.shortcuts { @apply flex gap-1.5; }
.shortcuts button { @apply min-h-10 grow rounded-xl border border-slate-200 px-1 text-xs font-semibold text-sky-900 sm:text-sm; }
.shortcuts button[aria-pressed="true"] { @apply border-sky-200 bg-sky-100; }
.month-nav, .time-row, .confirm-row { @apply flex items-center justify-between gap-2; }
.month-nav { @apply mb-1 mt-3 text-base text-sky-950; }
.month-nav strong::first-letter { text-transform: uppercase; }
.month-nav button { @apply grid size-10 place-items-center rounded-lg; }
.month-nav svg { @apply size-5; }
.days { @apply grid grid-cols-7 justify-items-center gap-y-0.5 tabular-nums; }
.days > span { @apply mb-1 py-1 text-xs font-semibold text-slate-500; }
.days button { @apply relative grid h-10 w-full max-w-10 place-items-center rounded-full; }
.picker button:enabled:hover { @apply bg-sky-50 text-sky-900; }
.days button[aria-current] { @apply font-bold text-sky-800; }
.days button[aria-current]::after { content: ''; @apply absolute bottom-1 size-1 rounded-full bg-current; }
.days button[aria-pressed="true"], .days button[aria-pressed="true"]:hover { @apply bg-sky-900 font-bold text-white; }
.time-row { @apply mt-4 border-t border-slate-200 pt-4; }
.time-heading { @apply flex items-center gap-1.5 font-bold text-sky-950; }
.time-heading svg { @apply size-4 text-sky-800; }
.zone { @apply mt-1 text-xs text-slate-500; overflow-wrap: anywhere; }
.time-inputs { @apply flex shrink-0 items-center gap-1.5 text-base font-bold tabular-nums text-sky-950; }
.time-inputs :deep(.afr-select) { @apply rounded-lg border-slate-300; }
.time-inputs :deep(select) { @apply min-h-11 w-[4.25rem] pl-3; }
.confirm-row { @apply text-sm font-semibold tabular-nums text-sky-950; }
.confirm-row .confirm { @apply min-h-11 rounded-lg px-4 text-sm font-bold; }
.confirm-row .confirm:enabled { @apply border-sky-900 bg-sky-900 text-white hover:bg-sky-950; }
.confirm-row .confirm:disabled { @apply border-slate-200 bg-slate-100 text-slate-500; }
.confirm-row svg { @apply mr-1 size-5; }
</style>
