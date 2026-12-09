<script>
import { createAudioPlayer } from '@/App/Learning/audioPlayer.js';

const player = createAudioPlayer();
</script>

<script setup>
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { lookupRecording } from '@/App/Learning/recordingLookup.js';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';

const props = defineProps({
  word: { type: String, default: '' },
  lang: { type: String, default: 'fr-FR' },
  recordings: [Object, Array],
  prepare: Boolean,
});
const found = shallowRef(null);
const media = ref(null);
const recordings = computed(() => props.recordings ?? found.value);
const preloadUrl = computed(() => props.prepare && player.recordingUrl(recordings.value));
watch(() => [props.prepare, props.word, props.lang, props.recordings], async ([prepare, word, lang, files], previous, onCleanup) => {
  found.value = null;
  if (!prepare || !word || files || !/^fr(?:[-_]|$)/i.test(lang)) return;
  let current = true;
  onCleanup(() => { current = false; });
  const result = await lookupRecording(word);
  if (current) found.value = result;
}, { immediate: true });
const state = ref('idle');
const error = ref('');
const active = computed(() => ['loading', 'playing'].includes(state.value));
const label = computed(() => active.value ? 'Остановить звук' : 'Прослушать «' + props.word + '»');

function stop() {
  if (active.value) player.stop();
}
function toggle() {
  if (active.value) return stop();
  player.play({ text: props.word, lang: props.lang, recordings: recordings.value }, {
    preparedMedia: media.value,
    onState(next) { state.value = next.state; error.value = next.message; },
  });
}
watch(() => [props.word, props.lang], () => { stop(); error.value = ''; });
onBeforeUnmount(stop);
</script>

<template>
  <span class="afr-player-word">
    <audio v-if="preloadUrl" ref="media" :src="preloadUrl" preload="auto" hidden></audio>
    <button type="button" :aria-label="label" :title="label" @click="toggle">
      <span v-if="state === 'loading'" class="audio-loading" aria-hidden="true"></span>
      <DailyPracticeIcon v-else :name="active ? 'pause' : 'play'" />
    </button>
    <span v-if="error" class="player-error" role="status">{{ error }}</span>
  </span>
</template>

<style scoped>
.afr-player-word { @apply inline-flex flex-col items-start; }
button { @apply flex justify-center items-center w-6 h-6 text-2xl cursor-pointer; }
.player-error { @apply text-xs text-amber-800; }
.audio-loading { @apply size-4 rounded-full border-2 border-sky-200 border-t-sky-700 motion-safe:animate-spin; }
</style>
