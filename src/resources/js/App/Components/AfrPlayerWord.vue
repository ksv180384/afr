<script>
import { createAudioPlayer } from '@/App/Learning/audioPlayer.js';

const player = createAudioPlayer();
</script>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';

const props = defineProps({
  word: { type: String, default: '' },
  lang: { type: String, default: 'fr-FR' },
  recordings: [Object, Array],
});
const state = ref('idle');
const error = ref('');
const active = computed(() => ['loading', 'playing'].includes(state.value));
const label = computed(() => active.value ? 'Остановить звук' : 'Прослушать «' + props.word + '»');

function stop() {
  if (active.value) player.stop();
}
function toggle() {
  if (active.value) return stop();
  player.play({ text: props.word, lang: props.lang, recordings: props.recordings }, {
    onState(next) { state.value = next.state; error.value = next.message; },
  });
}
watch(() => [props.word, props.lang], () => { stop(); error.value = ''; });
onBeforeUnmount(stop);
</script>

<template>
  <span class="afr-player-word">
    <button type="button" :aria-label="label" :title="label" @click="toggle">
      <DailyPracticeIcon :name="active ? 'pause' : 'play'" />
    </button>
    <span v-if="error" class="player-error" role="status">{{ error }}</span>
  </span>
</template>

<style scoped>
.afr-player-word { @apply inline-flex flex-col items-start; }
button { @apply flex justify-center items-center w-6 h-6 text-2xl cursor-pointer; }
.player-error { @apply text-xs text-amber-800; }
</style>
