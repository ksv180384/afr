<script setup>
import { useMediaVolume } from '@/App/Components/Player/useAudioVolume.js';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Clock, Close, Delete, Headset, Microphone, Minus, Plus, Refresh, Search, VideoPause, VideoPlay, Warning } from '@element-plus/icons-vue';
import api from '@/Admin/Services/Api';
import { getFirstErrorMessage } from '@/Helpers/helper';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import PracticeToasts from '@/App/Components/Learning/PracticeToasts.vue';
import { createPracticeNotifications } from '@/App/Learning/practiceNotifications.js';
import AdminInfo from './AdminInfo.vue';
import DialogueModelSelect from './DialogueModelSelect.vue';
import RowActions from './RowActions.vue';
import Shell from './Shell.vue';

const props = defineProps({ authUser: Object, rows: Array, local_pronunciation: Boolean, dictionary: Boolean, wordId: Number });
const endpoint = action => props.dictionary ? route('admin.dictionary.pronunciation.' + action, props.wordId ? { word: props.wordId } : {}) : undefined;
const studioTitle = props.dictionary ? 'Озвучка словаря' : 'Озвучка словаря практики';
const voices = { lea: 'Léa', paul: 'Paul' };
const model = ref('drama-3');
const modelName = computed(() => model.value === 'drama-3' ? 'Drama 3' : 'Qwen3-TTS');
const confirmation = ref('');
const catalogMenu = ref(null);
const notifications = createPracticeNotifications();
const size = 30;
const page = ref(1);
const search = ref('');
const searchInput = ref(null);
const filter = ref('all');
const changes = ref({});
const status = ref({ pending: 0, failed: 0, jobs: [] });
const statusError = ref('');
const generating = ref(false);
const audio = ref(null);
useMediaVolume(audio);
const preview = ref(null);
const playing = ref(false);
const previewError = ref('');
let playAttempt = 0;
let playButton;
let timer;
let sequence = 0;
let followQueue = false;
let disposed = false;

const files = row => changes.value[row.key] ?? row.files;
const incomplete = row => !files(row).lea || !files(row).paul;
const listedReady = computed(() => props.rows.filter(row => !incomplete(row)).length);
const ready = computed(() => status.value.coverage?.ready ?? listedReady.value);
const total = computed(() => status.value.coverage?.total ?? props.rows.length);
const missing = computed(() => total.value - ready.value);
const coverage = computed(() => total.value ? 100 * ready.value / total.value : 0);
const canRemove = computed(() => status.value.pending || status.value.failed || props.rows.some(row => Object.keys(files(row)).length));
const formatCount = new Intl.NumberFormat('ru-RU').format;
const searchable = text => text.normalize('NFD').replace(/\p{M}/gu, '').replace(/’/g, "'").toLowerCase();
const filtered = computed(() => {
  const needle = searchable(search.value.trim());
  return props.rows.filter(row => {
    if (filter.value === 'missing' && !incomplete(row)) return false;
    if (filter.value === 'ready' && incomplete(row)) return false;
    return !needle || [row.text, ...row.ru].some(text => searchable(text).includes(needle));
  });
});
const visible = computed(() => filtered.value.slice((page.value - 1) * size, page.value * size));
const job = (row, voice) => status.value.jobs.find(item => item.key === row.key && item.voice === voice);
const queued = (row, voice) => status.value.jobs.some(item => item.key === row.key && (!voice || item.voice === voice) && !item.error);
const errorText = (error, fallback) => getFirstErrorMessage(error, (!error.isAxiosError && error.message) || fallback);
const notifyError = message => notifications.notify('phrase-error', { type: 'error', message });
watch(statusError, message => { if (message) notifyError(message); });

function isPlaying(row, voice) {
  return playing.value && preview.value?.key === row.key && preview.value.voice === voice;
}
function voiceAction(row, voice) {
  if (!files(row)[voice]) return job(row, voice)?.error ? 'Повторить создание' : 'Создать запись';
  return isPlaying(row, voice) ? 'Приостановить' : 'Прослушать';
}
function voiceStatus(row, voice) {
  const task = job(row, voice);
  if (task?.error) return 'Ошибка записи';
  if (task) return task.running ? 'Создаётся…' : 'В очереди';
  if (!files(row)[voice]) return 'Создать';
  return isPlaying(row, voice) ? 'Играет' : 'Слушать';
}
function closePlayer(restoreFocus = false) {
  ++playAttempt;
  preview.value = null;
  previewError.value = '';
  playing.value = false;
  audio.value.pause();
  audio.value.removeAttribute('src');
  audio.value.load();
  if (restoreFocus) (playButton?.isConnected ? playButton : searchInput.value)?.focus();
}
function listen(row, voice, button) {
  playButton = button;
  const player = audio.value;
  const url = files(row)[voice];
  const attempt = ++playAttempt;
  if (preview.value?.url !== url || player.error) {
    preview.value = { key: row.key, text: row.text, voice, url };
    player.src = url;
  } else if (!player.paused && !player.ended) {
    player.pause();
    return;
  }
  previewError.value = '';
  player.play().catch(error => {
    if (attempt === playAttempt && error.name !== 'AbortError') playbackFailed();
  });
}
function playbackFailed() {
  if (!preview.value || previewError.value) return;
  playing.value = false;
  previewError.value = 'Не удалось воспроизвести запись';
  notifyError(previewError.value);
}
function reloadFiles(onFinish) {
  const revision = sequence;
  router.reload({
    only: ['rows'],
    preserveScroll: true,
    onSuccess: () => {
      if (revision === sequence) {
        changes.value = {};
        status.value = { ...status.value, coverage: null };
      }
    },
    onFinish,
  });
}
async function refresh() {
  if (disposed) return;
  clearTimeout(timer);
  const revision = ++sequence;
  try {
    const next = await api.dailyPractice.pronunciationStatus(visible.value.map(row => row.key), endpoint('status'));
    if (revision !== sequence) return;
    const wasPending = status.value.pending;
    if (next.failed > status.value.failed) {
      const failed = next.jobs.find(item => item.error);
      notifyError(failed?.error || 'В очереди есть фразы с ошибками озвучки.');
    }
    status.value = next;
    followQueue = next.pending > 0;
    changes.value = { ...changes.value, ...next.files };
    statusError.value = '';
    if (!next.pending && (wasPending || next.coverage.ready !== listedReady.value || next.coverage.total !== props.rows.length)) {
      reloadFiles();
    }
  } catch (error) {
    if (revision === sequence) {
      statusError.value = errorText(error, 'Не удалось получить состояние очереди озвучки.');
      if ([401, 403].includes(error.response?.status)) followQueue = false;
    }
  } finally {
    if (revision === sequence && followQueue) timer = setTimeout(refresh, 4000);
  }
}
async function generate(row, mode, voice) {
  if (!props.local_pronunciation || generating.value) return;
  generating.value = true;
  try {
    const data = { mode, model: model.value };
    if (row) Object.assign(data, { key: row.key, voice });
    else if (mode === 'replace') data.confirmed = true;
    const result = await api.dailyPractice.generatePronunciation(data, endpoint('generate'));
    if (disposed) return;
    followQueue = true;
    notifications.notify('phrase-action', { type: 'success', message: result.added
      ? 'Добавлено в очередь: ' + formatCount(result.added) + '. Модель: ' + modelName.value + '.'
      : 'Новых заданий для очереди нет.' });
    await refresh();
  } catch (error) {
    notifyError(errorText(error, 'Не удалось запустить озвучку.'));
  } finally { generating.value = false; }
}

async function stopGeneration() {
  if (generating.value || !props.local_pronunciation) return;
  generating.value = true;
  ++sequence;
  clearTimeout(timer);
  try {
    const result = await api.dailyPractice.stopPronunciation();
    if (!Number.isInteger(result?.stopped)) throw new Error('Сайт не подтвердил сброс очереди озвучки.');
    if (disposed) return;
    notifications.notify('phrase-action', { type: 'success', message: result.stopped
      ? 'Отменено заданий: ' + formatCount(result.stopped) + '.' : 'Очередь уже пуста.' });
  } catch (error) {
    notifyError(errorText(error, 'Не удалось отменить озвучку.'));
  } finally {
    await refresh();
    generating.value = false;
  }
}

async function confirmAction() {
  const action = confirmation.value;
  confirmation.value = '';
  if (action === 'replace') return generate(null, 'replace');
  if (action !== 'remove' || generating.value || !props.local_pronunciation) return;
  generating.value = true;
  ++sequence;
  clearTimeout(timer);
  try {
    const result = await api.dailyPractice.removePronunciation();
    if (!Number.isInteger(result?.removed)) throw new Error('Сайт не подтвердил удаление записей.');
    if (disposed) return;
    closePlayer();
    changes.value = Object.fromEntries(props.rows.map(row => [row.key, {}]));
    status.value = { pending: 0, failed: 0, jobs: [] };
    notifications.notify('phrase-action', { type: 'success', message: 'Удалено записей: ' + formatCount(result.removed) + '.' });
  } catch (error) {
    notifyError(errorText(error, 'Не удалось удалить записи.'));
  } finally {
    generating.value = false;
    await refresh();
  }
}

function confirmRemoval() {
  catalogMenu.value?.focus();
  confirmation.value = 'remove';
}

watch([search, filter], () => { page.value = 1; });
watch(() => filtered.value.length, length => { page.value = Math.min(page.value, Math.max(1, Math.ceil(length / size))); });
if (props.local_pronunciation) {
  watch(() => visible.value.map(row => row.key).join(','), () => {
    clearTimeout(timer);
    ++sequence;
    timer = setTimeout(refresh, 200);
  });
  onMounted(refresh);
}
onBeforeUnmount(() => { disposed = true; ++sequence; ++playAttempt; clearTimeout(timer); audio.value?.pause(); });
</script>

<template>
  <Teleport to="body"><practice-toasts :notifications="notifications" /></Teleport>
  <component :is="wordId ? 'div' : Shell" v-bind="wordId ? {} : { authUser, title: studioTitle, heading: dictionary ? studioTitle : 'Озвучка слов и фраз', showPracticeNav: !dictionary }">
    <template #context>
      <div class="library-meta">
        <Link v-if="dictionary" class="banner-link" :href="route('admin.dictionary')">К списку слов</Link>
        <p v-else>Словарь практики · С нуля — B2</p>
        <div v-if="local_pronunciation" class="queue-state" role="status">
          <span class="queue-label"><i :class="{ pending: status.pending, unavailable: statusError }" />{{ statusError ? 'Статус очереди недоступен' : status.pending ? 'В очереди: ' + formatCount(status.pending) : 'Очередь пуста' }}</span>
          <span v-if="status.failed" class="queue-errors">Ошибок: {{ formatCount(status.failed) }}</span>
          <span v-if="status.pending && status.message">{{ status.message }}</span>
        </div>
      </div>
    </template>
    <template #summary>
      <section class="library-progress" aria-label="Готовность каталога">
        <div class="progress-gauge">
          <el-progress type="circle" :width="62" :stroke-width="5" :percentage="coverage" color="#addbff"
            :show-text="false" aria-label="Доля фраз с записями обоих голосов" />
          <span aria-hidden="true">{{ Math.floor(coverage) }}%</span>
        </div>
        <div class="progress-label">
          <h3>Озвучено обоими голосами</h3>
          <div class="coverage"><strong>{{ formatCount(ready) }}</strong> из {{ formatCount(total) }}</div>
        </div>
      </section>
    </template>
    <div class="recording-library">
      <section v-if="local_pronunciation && (!wordId || rows.length)" class="studio-panel" aria-label="Создание записей">
        <dialogue-model-select v-model="model" segmented :disabled="generating" />
        <div class="studio-actions">
          <div v-if="wordId" class="action-buttons">
            <el-button type="primary" :icon="Microphone" :disabled="generating || queued(rows[0])"
              @click="generate(rows[0], incomplete(rows[0]) ? 'missing' : 'replace')">
              {{ incomplete(rows[0]) ? 'Создать недостающие записи' : 'Переозвучить обоими голосами' }}
            </el-button>
          </div>
          <div v-else class="action-buttons">
            <el-button type="primary" :icon="Microphone" :disabled="generating || !missing" @click="generate(null, 'missing')">Создать недостающие</el-button>
            <el-button v-if="status.pending || status.failed" type="warning" :icon="VideoPause" :disabled="generating" @click="stopGeneration">Отменить озвучку</el-button>
            <el-button :icon="Refresh" :disabled="generating || !total" @click="confirmation = 'replace'">Переозвучить все фразы</el-button>
          </div>
          <p v-if="!wordId && (status.pending || status.failed)">Отмена очищает общую очередь озвучки слов и фраз. Готовые записи сохраняются.</p>
          <p v-else-if="!wordId">Оба действия применяются ко всему каталогу.</p>
          <p v-else-if="status.pending && status.message" role="status">{{ status.message }}</p>
        </div>
      </section>

      <el-card shadow="never" class="catalog">
        <div class="catalog-header">
          <div class="catalog-title"><h2>{{ wordId ? 'Записи слова' : dictionary ? 'Слова для озвучки' : 'Каталог фраз' }}</h2><span v-if="!wordId" class="catalog-count">{{ formatCount(filtered.length) }}</span></div>
          <div class="catalog-tools">
            <el-button circle text :icon="Refresh" aria-label="Обновить статус" title="Обновить статус" @click="reloadFiles(local_pronunciation ? refresh : undefined)" />
            <admin-info label="Как перенести записи на хостинг">
              Скопируйте папку <code>public/practice-audio</code> вместе с подпапками в публичный каталог сайта.
            </admin-info>
            <row-actions v-if="local_pronunciation && !dictionary" ref="catalogMenu" label="Другие действия с каталогом">
              <el-dropdown-item class="remove-recordings" :icon="Delete" :disabled="generating || !canRemove" @click="confirmRemoval">Удалить все озвучки</el-dropdown-item>
            </row-actions>
          </div>
        </div>
        <div v-if="!wordId" class="catalog-filters">
          <el-input ref="searchInput" v-model="search" clearable :prefix-icon="Search" aria-label="Поиск по слову, фразе или переводу" placeholder="Найти фразу или перевод" />
          <el-radio-group v-model="filter" aria-label="Наличие озвучки">
            <el-radio-button value="all">Все</el-radio-button>
            <el-radio-button value="missing">Нужна озвучка</el-radio-button>
            <el-radio-button value="ready">Готовые</el-radio-button>
          </el-radio-group>
        </div>

        <ul v-if="visible.length" class="entries" aria-label="Словарные записи">
          <li v-for="row in visible" :key="row.key" class="entry" :class="{ selected: preview?.key === row.key }">
            <div class="word">
              <strong lang="fr">{{ row.text }}</strong>
              <div>{{ row.ru.join(' · ') }}</div>
            </div>
            <div class="voices">
              <template v-for="(name, voice) in voices" :key="voice">
                <span v-if="!local_pronunciation && !files(row)[voice]" class="voice">
                  <el-icon class="voice-icon"><Minus /></el-icon>
                  <span><b>{{ name }}</b><small>Нет записи</small></span>
                </span>
                <button v-else type="button" class="voice"
                  :class="[voice, { recorded: files(row)[voice], current: isPlaying(row, voice), waiting: queued(row, voice), failed: job(row, voice)?.error }]"
                  :disabled="!files(row)[voice] && (generating || queued(row, voice))"
                  :title="voiceAction(row, voice) + ' · ' + name"
                  :aria-label="voiceAction(row, voice) + ' · ' + name + ' · ' + row.text"
                  @click="files(row)[voice] ? listen(row, voice, $event.currentTarget) : generate(row, 'missing', voice)">
                  <el-icon class="voice-icon">
                    <VideoPause v-if="isPlaying(row, voice)" /><VideoPlay v-else-if="files(row)[voice]" />
                    <Clock v-else-if="queued(row, voice)" /><Plus v-else />
                  </el-icon>
                  <span><b>{{ name }}</b><small>{{ voiceStatus(row, voice) }}</small></span>
                </button>
              </template>
            </div>
            <div v-if="local_pronunciation" class="entry-actions">
              <row-actions :label="'Действия для «' + row.text + '»'">
                <el-dropdown-item v-for="(name, voice) in voices" :key="voice"
                  :icon="files(row)[voice] ? Refresh : Plus" :disabled="generating || queued(row, voice)"
                  @click="generate(row, files(row)[voice] ? 'replace' : 'missing', voice)">
                  {{ files(row)[voice] ? 'Перезаписать' : 'Создать запись' }} · {{ name }}
                </el-dropdown-item>
                <el-dropdown-item divided :icon="Microphone" :disabled="generating || queued(row)" @click="generate(row, incomplete(row) ? 'missing' : 'replace')">
                  {{ incomplete(row) ? 'Создать недостающие' : 'Пересоздать оба голоса' }}
                </el-dropdown-item>
              </row-actions>
            </div>
            <template v-for="(name, voice) in voices" :key="voice">
              <button v-if="job(row, voice)?.error" type="button" class="job-error" @click="notifyError(job(row, voice).error)">
                <el-icon><Warning /></el-icon> Причина ошибки · {{ name }}
              </button>
            </template>
          </li>
        </ul>
        <div v-else class="empty">
          <el-icon><Search /></el-icon>
          <strong>{{ wordId ? 'Для этого слова генерация недоступна' : 'Слова и фразы не найдены' }}</strong>
          <el-button v-if="search || filter !== 'all'" link type="primary" @click="search = ''; filter = 'all'">Сбросить фильтры</el-button>
        </div>
        <div v-if="!wordId && filtered.length" class="catalog-footer">
          <span>{{ formatCount((page - 1) * size + 1) }}–{{ formatCount(Math.min(page * size, filtered.length)) }} из {{ formatCount(filtered.length) }}</span>
          <el-pagination v-if="filtered.length > size" v-model:current-page="page" :page-size="size" :total="filtered.length" :pager-count="5" layout="prev, pager, next" />
        </div>
      </el-card>
      <section v-show="preview" class="monitor" aria-label="Плеер записей">
        <div class="now-playing">
          <span class="player-icon" aria-hidden="true"><el-icon><Headset /></el-icon></span>
          <div class="track" aria-live="polite">
            <small>{{ playing ? 'Сейчас играет' : 'Прослушивание' }} · {{ voices[preview?.voice] }}</small>
            <strong lang="fr" :title="preview?.text">{{ preview?.text }}</strong>
          </div>
        </div>
        <audio ref="audio" controls preload="none" aria-label="Управление воспроизведением" @play="playing = true" @pause="playing = false" @ended="playing = false" @error="playbackFailed" />
        <el-button circle text :icon="Close" aria-label="Закрыть плеер" title="Закрыть плеер" @click="closePlayer(true)" />
      </section>
    </div>
    <afr-dialog :model-value="Boolean(confirmation)" width="29rem" @update:model-value="value => { if (!value) confirmation = '' }">
      <template #header>{{ confirmation === 'remove' ? 'Удалить все озвучки фраз?' : 'Переозвучить все фразы?' }}</template>
      <p v-if="confirmation === 'remove'">Будут удалены записи Léa и Paul для всех фраз этого каталога и их задания в очереди. Восстановить записи можно повторной озвучкой.</p>
      <p v-else>Все {{ formatCount(total) }} фраз будут озвучены голосами Léa и Paul через {{ modelName }}. Готовые записи заменятся по мере создания новых.</p>
      <template #footer><div class="action-buttons">
        <el-button @click="confirmation = ''">Отмена</el-button>
        <el-button :type="confirmation === 'remove' ? 'danger' : 'primary'" @click="confirmAction">{{ confirmation === 'remove' ? 'Удалить записи' : 'Начать переозвучку' }}</el-button>
      </div></template>
    </afr-dialog>
  </component>
</template>

<style scoped>
.recording-library {
  container-type: inline-size;
  display: grid;
  gap: .85rem;
  margin: 0 0 1.5rem;
  color: var(--practice-ink);
  font-family: system-ui, sans-serif;
  font-variant-numeric: tabular-nums;
}
.library-meta { display: flex; align-items: center; flex-wrap: wrap; gap: .4rem .8rem; margin-top: .55rem; }
.library-meta p { margin: 0; color: #e0edfc; font-size: .85rem; }
.library-progress { display: flex; align-items: center; gap: .85rem; }
.progress-gauge { display: grid; place-items: center; flex: none; }
.progress-gauge > * { grid-area: 1 / 1; }
.progress-gauge span { font-size: .79rem; font-weight: 650; }
.library-progress :deep(.el-progress-circle__track) { stroke: #537faa; }
.progress-label h3 { margin: 0 0 .22rem; color: #e0edfc; font-size: .79rem; font-weight: 500; }
.coverage { display: flex; align-items: baseline; gap: .35rem; font-size: .9rem; color: #e0edfc; }
.coverage strong { color: #fff; font-size: 1.65rem; line-height: 1; font-weight: 650; letter-spacing: -.04em; }
.studio-panel, .catalog { min-width: 0; border: 1px solid var(--practice-border); border-radius: .9rem; background: #fff; }
.studio-panel { display: flex; align-items: flex-start; gap: 1.25rem 1.5rem; flex-wrap: wrap; padding: 1rem 1.25rem; }
.studio-panel .dialogue-model { flex: 1 1 12rem; }
.studio-panel :deep(.model-choices .el-radio-group) { display: inline-flex; flex-wrap: nowrap; gap: 2px; padding: 3px; border: 1px solid var(--practice-border); background: var(--practice-bg); border-radius: .65rem; }
.studio-panel :deep(.el-radio-button__inner) { border: 0; border-radius: .4rem; box-shadow: none; padding: .48rem .75rem; background: transparent; color: var(--practice-muted); font-size: .83rem; }
.studio-panel :deep(.el-radio-button.is-active .el-radio-button__inner) { background: white; box-shadow: 0 1px 4px #123e7525; color: var(--practice-blue-hover); font-weight: 650; }
.studio-actions { align-self: center; }
.action-buttons, .catalog-header, .catalog-title, .catalog-tools, .catalog-filters, .catalog-footer, .now-playing { display: flex; align-items: center; gap: .55rem; }
.action-buttons { flex-wrap: wrap; }
.action-buttons :deep(.el-button) { margin: 0; border-radius: .55rem; }
.studio-actions :deep(.el-button) { min-height: 38px; padding-inline: .85rem; }
.studio-actions p { margin: .45rem 0 0; color: var(--practice-muted); font-size: .78rem; }
.catalog :deep(.el-card__body) { padding: 0; }
.catalog-header, .catalog-filters, .entry, .catalog-footer { padding-inline: 1.25rem; }
.catalog-header { justify-content: space-between; padding-block: .9rem .65rem; }
.catalog-header h2 { font-size: 1.2rem; font-weight: 650; color: var(--practice-ink); letter-spacing: -.025em; }
.catalog-count { padding: .1rem .5rem; border-radius: 2rem; background: var(--practice-accent); color: var(--practice-muted); font-size: .75rem; font-weight: 600; }
.catalog-tools { gap: .25rem; color: var(--practice-muted); }
.catalog-tools :deep(.el-button) { margin: 0; }
.remove-recordings { color: #a33436; }
.catalog-filters { flex-wrap: wrap; gap: .6rem 1rem; padding-bottom: .85rem; }
.catalog-filters .el-input { flex: 1 1 14rem; }
.catalog-filters :deep(.el-input__wrapper) { border-radius: .55rem; min-height: 36px; }
.catalog-filters :deep(.el-radio-group) { flex-wrap: nowrap; border-radius: .55rem; background: var(--practice-bg); padding: 3px; }
.catalog-filters :deep(.el-radio-button__inner) { border: 0; box-shadow: none; border-radius: .4rem; padding: .47rem .7rem; background: transparent; color: var(--practice-muted); }
.catalog-filters :deep(.el-radio-button.is-active .el-radio-button__inner) { background: var(--practice-blue); color: white; }
.queue-state { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem .7rem; color: #e0edfc; font-size: .74rem; }
.queue-label { display: inline-flex; align-items: center; gap: .4rem; border: 1px solid #ffffff42; border-radius: 1rem; padding: .12rem .52rem; }
.queue-label i { width: .4rem; height: .4rem; border-radius: 50%; background: #c8dcf3; }
.queue-label i.pending { background: #addbff; }
.queue-label i.unavailable { background: #ffcd8b; }
.queue-errors { color: #ffd1c9; }
.entries { margin: 0; padding: 0; list-style: none; }
.entry { display: grid; grid-template-columns: minmax(0, 1fr) 14rem; grid-auto-columns: 2rem; align-items: center; gap: .5rem .85rem; padding-block: .72rem; border-top: 1px solid #e2eaf5; color: var(--practice-ink); }
.entry-actions { grid-row: 1; grid-column: 3; }
.entry:hover, .entry:focus-within { background: var(--practice-bg); }
.entry.selected { background: var(--practice-accent); box-shadow: inset 3px 0 var(--practice-blue); }
.word { min-width: 0; overflow-wrap: anywhere; line-height: 1.4; }
.word strong { font-size: 1rem; font-weight: 620; }
.word div { margin-top: .13rem; font-size: .84rem; color: var(--practice-muted); }
.voices { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .45rem; }
.voice { display: flex; align-items: center; gap: .45rem; min-height: 44px; padding: .3rem .55rem; border: 1px dashed #b4c6dc; border-radius: .6rem; background: #fff; color: var(--practice-muted); text-align: left; }
.voice-icon { flex: none; font-size: 1.1rem; }
.voice b, .voice small { display: block; }
.voice b { font-size: .82rem; font-weight: 620; line-height: 1.15; }
.voice small { margin-top: .08rem; font-size: .71rem; line-height: 1.2; }
.voice.recorded { border: 1px solid #b6d2f0; background: var(--practice-accent); color: var(--practice-blue-hover); }
.voice.paul.recorded { border-color: #cbd4e9; background: #f0f3fb; color: #435b88; }
.voice.waiting { border-color: #d6ba89; color: #795722; }
.voice.failed { border-color: #deb5b7; color: #90363d; }
.voice:enabled:hover, .voice.current { border-color: currentColor; }
.voice.current { box-shadow: inset 0 0 0 1px currentColor; }
.voice:focus-visible, .job-error:focus-visible { outline: 2px solid var(--practice-blue); outline-offset: 2px; }
.voice:disabled { cursor: wait; }
.job-error { grid-column: 1 / -1; justify-self: start; color: #9c3842; font-size: .8rem; text-decoration: underline; }
.empty { display: grid; justify-items: center; gap: .5rem; padding: 2.5rem 1rem; border-top: 1px solid var(--practice-border); font-size: .9rem; color: var(--practice-muted); }
.empty > .el-icon { font-size: 1.5rem; }
.catalog-footer { flex-wrap: wrap; justify-content: space-between; padding-block: .65rem; border-top: 1px solid var(--practice-border); font-size: .78rem; color: var(--practice-muted); }
.catalog-footer :deep(.el-pagination) { margin: 0; }
.monitor { position: sticky; bottom: max(.6rem, env(safe-area-inset-bottom)); z-index: 4; display: grid; grid-template-columns: minmax(0, 1fr) minmax(12rem, 48%) auto; align-items: center; gap: .7rem; padding: .65rem .85rem; background: #fff; border: 1px solid var(--practice-border); border-radius: .85rem; box-shadow: 0 5px 22px #123e752b; }
.player-icon { flex: none; display: grid; place-items: center; width: 2.5rem; height: 2.5rem; border-radius: .65rem; background: var(--practice-accent); color: var(--practice-blue); font-size: 1.25rem; }
.track { min-width: 0; }
.track small, .track strong { display: block; }
.track small { color: var(--practice-muted); font-size: .76rem; }
.track strong { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; font-weight: 600; font-size: .92rem; }
.monitor audio { display: block; width: 100%; min-width: 0; height: 36px; }
@container (max-width: 650px) {
  .library-progress { gap: .55rem; }
  .library-progress :deep(.el-progress-circle) { width: 44px !important; height: 44px !important; }
  .studio-panel { gap: .6rem; padding: .85rem; }
  .studio-panel .dialogue-model { flex-basis: 100%; }
  .studio-panel :deep(.model-choices) { display: flex; align-items: center; }
  .studio-panel :deep(.model-choices legend) { float: left; margin: 0 .65rem 0 0; }
  .catalog-header, .catalog-filters, .entry, .catalog-footer { padding-inline: .85rem; }
  .voice { min-height: 44px; }
}
@container (max-width: 510px) {
  .progress-gauge span { display: none; }
  .library-progress { border-top: 1px solid #ffffff35; padding-top: .65rem; }
  .progress-label { display: flex; flex-direction: row-reverse; align-items: center; gap: .6rem; }
  .progress-label h3 { font-size: .72rem; margin: 0; }
  .coverage { white-space: nowrap; font-size: .78rem; }
  .coverage strong { font-size: 1.2rem; }
  .library-progress :deep(.el-progress-circle) { width: 32px !important; height: 32px !important; }
  .studio-actions { width: 100%; }
  .studio-actions .action-buttons { gap: .4rem; }
  .studio-actions :deep(.el-button) { flex: 1 1 9rem; min-height: 42px; white-space: normal; padding: .3rem .45rem; font-size: .8rem; line-height: 1.25; }
  .studio-actions p { margin-top: .4rem; }
  .catalog-filters .el-input { flex-basis: 100%; }
  .catalog-filters :deep(.el-radio-group) { width: 100%; }
  .catalog-filters :deep(.el-radio-button) { flex: auto; }
  .catalog-filters :deep(.el-radio-button__inner) { width: 100%; min-height: 34px; display: grid; place-items: center; }
  .entry { grid-template-columns: minmax(0, 1fr); gap: .5rem; }
  .entry:has(.entry-actions) { grid-template-columns: minmax(0, 1fr) 2rem; }
  .entry-actions { grid-column: 2; }
  .voices { grid-row: 2; grid-column: 1 / -1; }
  .monitor { grid-template-columns: minmax(0, 1fr) auto; gap: .4rem; }
  .monitor audio { grid-column: 1 / -1; grid-row: 2; }
  .monitor :deep(.el-button) { grid-column: 2; grid-row: 1; }
}
</style>
