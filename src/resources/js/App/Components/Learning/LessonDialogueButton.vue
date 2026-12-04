<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import { guestContentTransport } from '@/App/Services/Api/daily_practice.js';
import DailyPracticeIcon from './DailyPracticeIcon.vue';
import LessonDialoguePlayer from './LessonDialoguePlayer.vue';

const props = defineProps({lessonId:{type:String, required:true}, title:String, discover:Boolean});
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
  <afr-button v-if="!discover || data" class="listen-dialogue" size="small" round
    aria-haspopup="dialog" :aria-label="'Послушать диалог · ' + title" @click="visited = true; opened = true">
    <daily-practice-icon name="play" /> Послушать диалог<span v-if="discover && data?.duration_ms"> · {{ Math.ceil(data.duration_ms / 1000) }} сек</span>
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
.listen-dialogue { max-width: 100%; color: #165c92; background: #f0f7fd; border-color: #bed6e9; white-space: normal; }
.listen-dialogue .daily-practice-icon { width: 1rem; height: 1rem; }
</style>
