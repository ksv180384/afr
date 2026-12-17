<script setup>
import { ref } from 'vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import VolumeSlider from './VolumeSlider.vue';
import { useAudioVolume } from './useAudioVolume.js';

defineProps({ inlineOnDesktop: Boolean, showValue: Boolean });
const { percent } = useAudioVolume();
const open = ref(false);
</script>

<template>
  <div class="site-volume" :class="{ responsive: inlineOnDesktop }">
    <volume-slider v-if="inlineOnDesktop" class="inline-slider" />
    <afr-button class="volume-trigger" text aria-haspopup="dialog" :aria-expanded="open"
      :aria-label="'Громкость на сайте, ' + percent + '%'" title="Громкость на сайте" @click="open = true">
      <daily-practice-icon :name="percent ? 'volume' : 'muted'" />
      <span v-if="showValue">{{ percent }}%</span>
    </afr-button>
    <afr-dialog v-model="open" width="23rem">
      <template #header>Громкость на сайте</template>
      <volume-slider />
      <p class="volume-hint">Общая для книг, практики, словаря и других записей в этом браузере.</p>
    </afr-dialog>
  </div>
</template>

<style scoped>
.site-volume { min-width:0; color:var(--volume-color,#075985); }
.site-volume .volume-trigger {
  height:44px;
  min-width:42px;
  padding:0 7px;
  gap:5px;
  border-radius:12px;
  border:0;
  color:inherit;
  font-size:.8rem;
  font-weight:650;
  font-variant-numeric:tabular-nums;
}
.volume-trigger :deep(svg) { margin:0; width:20px; height:20px; }
.volume-trigger:focus-visible { outline:2px solid currentColor; outline-offset:1px; }
.volume-hint { margin-top:.4rem; color:#526a80; font-size:.84rem; line-height:1.55; }
.site-volume .inline-slider { display:none; }
@media(min-width:1024px) {
  .site-volume.responsive .volume-trigger { display:none; }
  .site-volume.responsive .inline-slider { display:flex; }
}
</style>
