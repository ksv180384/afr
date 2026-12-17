<script setup>
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import { useAudioVolume } from './useAudioVolume.js';

defineProps({ compact: Boolean });
const { percent, setPercent, toggle } = useAudioVolume();
</script>

<template>
  <div class="volume-slider" :class="{ compact }">
    <afr-button text class="volume-toggle" :title="percent ? 'Выключить звук на сайте' : 'Включить звук на сайте'"
      :aria-label="percent ? 'Выключить звук на сайте' : 'Включить звук на сайте'" @click="toggle">
      <daily-practice-icon :name="percent ? 'volume' : 'muted'" />
    </afr-button>
    <input type="range" min="0" max="100" step="1" :value="percent"
      aria-label="Громкость на сайте" :title="'Громкость на сайте, ' + percent + '%'"
      :aria-valuetext="percent + '%'" :style="{ '--level': percent + '%' }"
      @input="setPercent($event.target.valueAsNumber)" />
    <span v-if="!compact" aria-hidden="true">{{ percent }}%</span>
  </div>
</template>

<style scoped>
.volume-slider {
  display:flex;
  align-items:center;
  gap:8px;
  min-width:0;
  color:var(--volume-color,#0369a1);
  font-size:.84rem;
  font-variant-numeric:tabular-nums;
  font-weight:650;
}
.volume-slider.compact { gap:3px; }
.volume-slider .volume-toggle {
  flex:none;
  width:40px;
  height:42px;
  padding:0;
  color:inherit;
  border:0;
  border-radius:12px;
}
.volume-toggle :deep(svg) { width:20px; height:20px; margin:0; }
.volume-slider span { min-width:3rem; text-align:right; }
input {
  appearance:none;
  background:linear-gradient(to right,currentColor var(--level),#c5dbea var(--level)) center / 100% 5px no-repeat;
  min-width:0;
  flex:1;
  height:40px;
  color:inherit;
  border:0;
  cursor:pointer;
  padding:0;
  touch-action:pan-y;
}
input::-webkit-slider-thumb {
  appearance:none;
  width:18px;
  height:18px;
  border:3px solid white;
  border-radius:50%;
  background:currentColor;
  box-shadow:0 1px 5px #003d7066;
}
input::-moz-range-thumb {
  width:12px;
  height:12px;
  border:3px solid white;
  border-radius:50%;
  background:currentColor;
  box-shadow:0 1px 5px #003d7066;
}
input:focus-visible, .volume-toggle:focus-visible { outline:2px solid currentColor; outline-offset:2px; }
</style>
