<script setup>
import { useMediaVolume } from '@/App/Components/Player/useAudioVolume.js';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PlaybackSpeedOptions from './PlaybackSpeedOptions.vue';
import DailyPracticeIcon from './DailyPracticeIcon.vue';
import { dialogueTokens, dialogueWordAt, spokenStarts } from '@/App/Learning/dialogueTiming.js';

const props = defineProps({src: {type:String, required:true}, text: {type:String, required:true}, starts: {type:Array, default:()=>[]}});
const emit = defineEmits(['unavailable']);
const audio = ref(null);
useMediaVolume(audio);
const transcript = ref(null);
const speed = ref(1);
const speeds = [0.5, 0.75, 1, 1.25, 1.5];
const speedKey = 'practice-dialogue-playback-rate';
onMounted(() => {
  try {
    const saved = Number(localStorage.getItem(speedKey));
    if (Number.isFinite(saved) && saved > 0) changeSpeed(saved);
  } catch { /* Playback also works when storage is disabled. */ }
});
function changeSpeed(value) {
  const rate = speeds.reduce((nearest, option) =>
    Math.abs(option - value) < Math.abs(nearest - value) ? option : nearest);
  if (audio.value && audio.value.playbackRate !== rate) audio.value.playbackRate = rate;
  if (rate === speed.value) return;
  speed.value = rate;
  try { localStorage.setItem(speedKey, String(rate)); } catch {}
}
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
    <audio ref="audio" :src="src" :defaultPlaybackRate.prop="speed" :playbackRate.prop="speed"
      controls controlslist="noplaybackrate" preload="metadata" aria-label="Аудиозапись диалога" @ratechange="changeSpeed($event.target.playbackRate)"
      @playing="follow" @pause="stopFrame" @ended="update" @timeupdate="update" @seeking="update" @seeked="update" @error="failed = true; emit('unavailable')" />
    <fieldset class="playback-speed">
      <legend><span class="speed-label"><daily-practice-icon name="clock" />Скорость воспроизведения</span></legend>
      <playback-speed-options :speeds="speeds" :speed="speed" @select="changeSpeed" />
    </fieldset>
    <p v-if="failed" role="alert">Не удалось воспроизвести запись. Проверьте подключение и откройте диалог ещё раз.</p>
    <div ref="transcript" class="transcript" lang="fr" aria-label="Текст диалога"><span v-for="(token, i) in tokens" :key="i" :class="{spoken: token.index >= 0 && token.index === current}">{{ token.text }}</span></div>
  </div>
</template>
<style scoped>
.dialogue-player { display: grid; gap: .85rem; min-width: 0; }
audio { width: 100%; }
.playback-speed { min-width: 0; margin: 0; padding: 0; border: 0; }
.speed-label { display: inline-flex; align-items: center; gap: .4rem; color: #385e55; font-size: .8125rem; font-weight: 650; }
.speed-label svg { width: 1rem; height: 1rem; }
.speed-options { margin-top:.35rem; }
.transcript { position: relative; max-height: min(45vh, 23rem); overflow: auto; overscroll-behavior: contain; white-space: pre-wrap; overflow-wrap: anywhere; padding: .8rem 1rem; border-radius: .8rem; background: #f5f8fb; color: #233d54; font-size: 1.1rem; line-height: 1.85; }
.spoken { background: #ffdc9c; color: #542700; border-radius: .22em; box-shadow: 0 0 0 .1em #ffdc9c; }
</style>
