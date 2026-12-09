<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Delete, Download, Microphone, VideoPause } from '@element-plus/icons-vue';
import api from '@/Admin/Services/Api';
import { getFirstErrorMessage } from '@/Helpers/helper';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import PracticeToasts from '@/App/Components/Learning/PracticeToasts.vue';
import { createPracticeNotifications } from '@/App/Learning/practiceNotifications.js';
import DialogueModelSelect from './DialogueModelSelect.vue';

const props = defineProps({ lessons: Array, localGeneration: Boolean, visible: Boolean, disabled: Boolean });
const emit = defineEmits(['refresh', 'busy']);
const choosing = ref(false);
const mode = ref('missing');
const model = ref('qwen3-tts');
const working = ref(false);
const queue = ref(null);
const notice = ref('');
const notifications = createPracticeNotifications();
const connection = ref('');
const rejected = ref({});
const failedLessons = computed(() => {
  const codes = new Map(props.lessons.map(lesson => [lesson.id, lesson.external_id]));
  return Object.entries({ ...queue.value?.errors, ...rejected.value }).map(([id, message]) => ({
    id, code: codes.get(Number(id)) ?? id, message,
  }));
});
watch(connection, message => {
  if (message) notifications.notify('dialogues', { type: 'error', title: 'Статус озвучки недоступен', message });
});
// Polls return fresh objects even when the same failures have already been dismissed.
watch(() => JSON.stringify(failedLessons.value), () => {
  const lessons = failedLessons.value;
  if (lessons.length) notifications.notify('dialogues', {
    type: 'error', title: 'Не удалось озвучить диалоги (' + lessons.length + ')', message: lessons[0].message, lessons,
  });
});
const textCount = computed(() => props.lessons.filter(item => item.has_dialogue_draft || item.has_recorded_text).length);
const audioCount = computed(() => props.lessons.filter(item => item.dialogue_ready).length);
const endpoint = 'imports/dialogues/';
let timer;
let sequence = 0;
async function status() {
  clearTimeout(timer);
  const seq = ++sequence;
  if (!props.localGeneration || !props.visible) return;
  try {
    const result = await api.dailyPractice.dialogueAudioAction(endpoint + 'status');
    if (seq !== sequence) return;
    if (!Number.isInteger(result?.pending)) throw new Error('Не удалось проверить очередь.');
    if (queue.value && queue.value.pending !== result.pending) emit('refresh');
    if (queue.value?.pending && !result.pending) notice.value = result.failed ? '' : 'Массовая озвучка завершена.';
    queue.value = result;
    connection.value = result.message;
  } catch (error) {
    if (seq === sequence) connection.value = getFirstErrorMessage(error, 'Не удалось проверить очередь. Проверьте подключение к генератору.');
  } finally {
    if (seq === sequence && (queue.value?.pending || connection.value)) timer = setTimeout(status, 8000);
  }
}
watch(() => props.visible, status, { immediate: true });
watch(() => props.visible && !queue.value?.pending, available => {
  if (!available) choosing.value = false;
});
onMounted(() => window.addEventListener('focus', status));
onBeforeUnmount(() => { sequence++; clearTimeout(timer); window.removeEventListener('focus', status); });
async function act(action) {
  if (working.value || props.disabled) return;
  if (action === 'generate') {
    if (!choosing.value || queue.value?.pending || !props.localGeneration) return;
    choosing.value = false;
  }
  working.value = true;
  emit('busy', true);
  sequence++;
  clearTimeout(timer);
  rejected.value = {};
  notice.value = '';
  try {
    const data = action === 'generate' ? { mode: mode.value, model: model.value } : action === 'remove-audio' ? { confirmed: true } : {};
    const result = await api.dailyPractice.dialogueAudioAction(endpoint + action, data);
    if (action === 'generate') {
      if (!Number.isInteger(result?.queued)) throw new Error('Сайт не подтвердил запуск озвучки.');
      queue.value = { ...queue.value, pending: result.queued };
      rejected.value = result.errors ?? {};
      if (result.queued) notice.value = 'Добавлено в очередь: ' + result.queued;
      else if (!Object.keys(rejected.value).length) notice.value = 'Подходящих диалогов для озвучки нет.';
    } else if (action === 'stop') {
      queue.value = { pending: 0, failed: 0 };
      notice.value = 'Массовая озвучка остановлена. Готовые записи сохранены.';
    } else {
      queue.value = null;
      notice.value = 'Удалено записей: ' + result.removed + '. Тексты сохранены.';
    }
    emit('refresh');
  } catch (error) {
    notifications.notify('dialogues', {
      type: 'error', message: getFirstErrorMessage(error, 'Не удалось выполнить запрос. Проверьте подключение и повторите попытку.'),
    });
  }
  finally {
    working.value = false;
    emit('busy', false);
    await status();
  }
}
</script>
<template>
  <Teleport to="body">
    <practice-toasts :notifications="notifications">
      <template #details="{ item }">
        <div v-if="item.lessons" class="failed-lessons">
          <el-link :href="'/admin/daily-practice/sessions/' + item.lessons[0].id + '#dialogue'">{{ item.lessons[0].code }}</el-link>
          <details v-if="item.lessons.length > 1"><summary>Другие занятия с ошибками ({{ item.lessons.length - 1 }})</summary>
            <p v-for="row in item.lessons.slice(1)" :key="row.id"><el-link :href="'/admin/daily-practice/sessions/' + row.id + '#dialogue'">{{ row.code }}</el-link> · {{ row.message }}</p>
          </details>
        </div>
      </template>
    </practice-toasts>
  </Teleport>
  <el-card class="panel recordings" shadow="never">
    <template #header><strong>Аудиозаписи всех диалогов</strong></template>
    <div class="summary">
      <span>С текстом <b>{{ textCount }}</b> из {{ lessons.length }}</span>
      <span>С аудио <b>{{ audioCount }}</b></span>
      <span v-if="queue?.pending" role="status">В очереди <b>{{ queue.pending }}</b></span>
      <span v-if="queue?.failed" role="status">Ошибок озвучки <b>{{ queue.failed }}</b></span>
    </div>
    <div class="controls">
      <el-button v-if="localGeneration && !queue?.pending" type="primary" :icon="Microphone" :disabled="disabled || working || !textCount"
        aria-haspopup="dialog" @click="choosing = true">Озвучить диалоги</el-button>
      <el-button v-if="localGeneration && queue?.pending" type="warning" :icon="VideoPause" :disabled="disabled || working" @click="act('stop')">Остановить озвучку</el-button>
      <el-link v-if="localGeneration" href="/admin/daily-practice/imports/dialogues/archive" download :icon="Download" type="primary" :disabled="!audioCount">Скачать готовые диалоги (ZIP)</el-link>
      <el-popconfirm title="Удалить аудиозаписи всех диалогов? Тексты останутся в занятиях." width="300" confirm-button-text="Удалить записи" cancel-button-text="Отмена" @confirm="act('remove-audio')">
        <template #reference><el-button type="danger" plain :icon="Delete" :disabled="!audioCount || disabled || working">Удалить все аудиозаписи</el-button></template>
      </el-popconfirm>
    </div>
    <p v-if="notice" role="status">{{ notice }}</p>
  </el-card>
  <afr-dialog v-if="localGeneration" v-model="choosing" width="32rem" scroll-body>
    <template #header>Какие диалоги озвучить?</template>
    <div class="generation-options">
      <dialogue-model-select v-model="model" segmented :disabled="working || disabled" />
      <el-radio-group v-model="mode" class="scope-options" :disabled="working || disabled" aria-label="Какие диалоги озвучить">
        <el-radio value="missing">Только диалоги без аудио</el-radio>
        <el-radio value="all">Все диалоги с текстом, включая уже озвученные</el-radio>
      </el-radio-group>
    </div>
    <template #footer>
      <div class="controls dialog-buttons">
        <el-button @click="choosing = false">Отмена</el-button>
        <el-button type="primary" :disabled="working || disabled || !textCount" @click="act('generate')">Начать озвучку</el-button>
      </div>
    </template>
  </afr-dialog>
</template>
<style scoped>
.summary, .controls { display: flex; flex-wrap: wrap; align-items: center; gap: .65rem 1rem; }
.summary { margin-bottom: 1rem; color: var(--el-text-color-regular); }
.summary > span { display: inline-flex; gap: .35rem; align-items: baseline; padding: .3rem .6rem; border-radius: .5rem; background: var(--practice-bg); }
.summary b { color: var(--el-text-color-primary); }
.failed-lessons { margin-top: .4rem; overflow-wrap: anywhere; font-size: .85rem; }
summary { cursor: pointer; }
.controls :deep(.el-button) { margin: 0; }
.generation-options { display: grid; gap: 1rem; }
.scope-options { display: grid; gap: .4rem; }
.scope-options :deep(.el-radio) { height: auto; min-height: 44px; margin: 0; padding: .5rem .7rem; border: 1px solid var(--practice-border); border-radius: .55rem; white-space: normal; }
.scope-options :deep(.el-radio.is-checked) { border-color: var(--practice-blue); background: var(--practice-accent); }
.dialog-buttons { justify-content: flex-end; }
</style>
