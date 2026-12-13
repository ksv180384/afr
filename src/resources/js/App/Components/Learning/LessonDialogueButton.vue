<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import { guestContentTransport } from '@/App/Services/Api/daily_practice.js';
import PracticePathIcon from './PracticePathIcon.vue';
import listeningIllustration from '@/App/Components/Header/Sidebar/assets/listening.svg';
import LessonDialoguePlayer from './LessonDialoguePlayer.vue';

const props = defineProps({lessonId:{type:String, required:true}, title:String, discover:Boolean, disabled:Boolean});
const opened = ref(false);
const visited = ref(false);
const data = ref(null);
const failed = ref(false);
const loading = ref(false);
const player = ref(null);
const controller = new AbortController();
let request;
let refreshOnOpen = false;
function load() {
  if (request) return request;
  loading.value = true;
  failed.value = false;
  request = guestContentTransport.dialogue(props.lessonId, controller.signal)
    .then(result => { data.value = result.dialogue; })
    .catch(error => {
      data.value = null;
      failed.value = !controller.signal.aborted && error.response?.status !== 404;
    })
    .finally(() => { loading.value = false; request = null; });
  return request;
}
async function listen() {
  if (!data.value || refreshOnOpen) {
    refreshOnOpen = false;
    await load();
  }
  await nextTick();
  if (opened.value && player.value) {
    // The native play control remains available if a browser requires a second tap.
    await player.value.play()?.catch(() => {});
  }
}
onMounted(() => { if (props.discover) load(); });
onBeforeUnmount(() => controller.abort());
</script>
<template>
  <afr-button v-if="!discover || data" class="listen-dialogue" size="small" :disabled="disabled"
    :title="disabled ? 'Диалог откроется, когда вы дойдёте до этого занятия' : undefined"
    aria-haspopup="dialog" :aria-label="'Послушать диалог · ' + title" @click="visited = true; opened = true">
    <practice-path-icon :illustration="listeningIllustration" :badge="disabled ? 'lock' : undefined" />
    <span>Послушать диалог<span v-if="discover && data?.duration_ms"> · {{ Math.ceil(data.duration_ms / 1000) }} сек</span></span>
  </afr-button>
  <afr-dialog v-if="visited" v-model="opened" width="32rem" @opened="listen">
    <template #header>Диалог · {{ title }}</template>
    <lesson-dialogue-player v-if="data" ref="player" :src="data.audio_url" :text="data.text" :starts="data.word_starts_ms" @unavailable="refreshOnOpen = true" />
    <p v-else-if="loading" role="status">Загружаем диалог…</p>
    <div v-else-if="failed"><p role="alert">Не удалось загрузить диалог.</p><afr-button @click="listen">Попробовать ещё раз</afr-button></div>
    <p v-else role="status">Диалог пока недоступен.</p>
  </afr-dialog>
</template>
<style scoped>
button.listen-dialogue {
  --node-size: 40px;
  --node-radius: 13px;
  --node-top: #fff9eb;
  --node-bottom: #f5dfb8;
  --node-border: #efdbb8;
  --node-edge: #c1a477;
  display: inline-flex;
  align-items: center;
  gap: .55rem;
  max-width: 100%;
  min-height: 48px;
  padding: 2px .8rem 4px 3px;
  border: 1px solid #b9d8d0;
  border-radius: 16px;
  color: #24574e;
  background: #f6fcf9;
  box-shadow: 0 2px 0 #afcdc3;
  font-size: .8125rem;
  font-weight: 700;
  line-height: 1.2;
  text-align: start;
  text-decoration: none;
  white-space: normal;
  transition: background-color .15s, transform .15s;
}
.listen-dialogue .path-icon { flex: none; }
button.listen-dialogue:disabled {
  color: #586e79;
  background: #f0f4f4;
  border-color: #dce5e7;
  box-shadow: none;
}
button.listen-dialogue:enabled:hover { background: #e8f6ef; transform: translateY(-1px); }
button.listen-dialogue:enabled:active { transform: translateY(1px); }
button.listen-dialogue:focus-visible { outline: 3px solid #165ca7; outline-offset: 3px; }
@media (prefers-reduced-motion: reduce) {
  button.listen-dialogue { transition: none; }
}
</style>
