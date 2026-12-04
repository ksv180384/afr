<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { dialogueTokens, dialogueWordAt, spokenStarts } from '@/App/Learning/dialogueTiming.js';

const props = defineProps({src: {type:String, required:true}, text: {type:String, required:true}, starts: {type:Array, default:()=>[]}});
const emit = defineEmits(['unavailable']);
const audio = ref(null);
const transcript = ref(null);
const tokens = computed(() => dialogueTokens(props.text));
const timings = computed(() => spokenStarts(tokens.value, props.starts));
const current = ref(-1);
const failed = ref(false);
let frame;
const timeMs = () => Math.round((audio.value?.currentTime ?? 0) * 1000);
const update = () => { current.value = audio.value?.ended ? -1 : dialogueWordAt(timings.value, timeMs()); };
const stopFrame = () => cancelAnimationFrame(frame);
const follow = () => {
  stopFrame();
  update();
  if (!audio.value?.paused && props.starts.length) frame = requestAnimationFrame(follow);
};
watch(current, () => {
  const pane = transcript.value;
  const word = pane?.querySelector('.spoken');
  if (!word) return;
  if (word.offsetTop < pane.scrollTop || word.offsetTop + word.offsetHeight > pane.scrollTop + pane.clientHeight) {
    pane.scrollTop = word.offsetTop - pane.clientHeight / 3;
  }
}, {flush:'post'});
watch(() => props.src, () => { failed.value = false; current.value = -1; });
watch(() => props.starts, update);
onBeforeUnmount(() => { stopFrame(); audio.value?.pause(); });
defineExpose({timeMs, play:() => audio.value?.play()});
</script>
<template>
  <div class="dialogue-player">
    <audio ref="audio" :src="src" controls preload="metadata" aria-label="Аудиозапись диалога"
      @playing="follow" @pause="stopFrame" @ended="update" @timeupdate="update" @seeking="update" @seeked="update" @error="failed = true; emit('unavailable')" />
    <p v-if="failed" role="alert">Не удалось воспроизвести запись. Проверьте подключение и откройте диалог ещё раз.</p>
    <div ref="transcript" class="transcript" lang="fr" aria-label="Текст диалога"><span v-for="(token, i) in tokens" :key="i" :class="{spoken: token.index >= 0 && token.index === current}">{{ token.text }}</span></div>
  </div>
</template>
<style scoped>
.dialogue-player { display: grid; gap: .85rem; min-width: 0; }
audio { width: 100%; }
.transcript { position: relative; max-height: min(45vh, 23rem); overflow: auto; overscroll-behavior: contain; white-space: pre-wrap; overflow-wrap: anywhere; padding: .8rem 1rem; border-radius: .8rem; background: #f5f8fb; color: #233d54; font-size: 1.1rem; line-height: 1.85; }
.spoken { background: #ffdc9c; color: #542700; border-radius: .22em; box-shadow: 0 0 0 .1em #ffdc9c; }
</style>
