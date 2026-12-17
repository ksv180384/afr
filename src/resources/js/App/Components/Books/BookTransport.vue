<script setup>
import { ref } from 'vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import AfrVolume from '@/App/Components/Player/AfrVolume.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import PlaybackSpeedOptions from '@/App/Components/Learning/PlaybackSpeedOptions.vue';
import { bookCovers } from './covers.js';
import { clock } from './reading.js';

defineProps({
  book: Object, chapter: String, current: Number, count: Number, playing: Boolean, single: Boolean,
  speed: Number, speeds: Array, time: Number, duration: Number, failed: Boolean,
});
const emit = defineEmits(['toggle', 'previous', 'next', 'repeat', 'jump', 'speed']);
const speedOpen = ref(false);
const speedLabel = rate => rate.toLocaleString('ru-RU') + '×';
function selectSpeed(rate) {
  emit('speed', rate);
  speedOpen.value = false;
}
</script>

<template>
  <div class="player">
    <div class="heading">
      <img v-if="bookCovers.has(book.slug)" :src="bookCovers.get(book.slug)" alt="" />
      <daily-practice-icon v-else name="headphones" />
      <div class="min-w-0">
        <h2>{{ book.title }}</h2>
        <p>{{ chapter }} · Фраза {{ current + 1 }} из {{ count }}</p>
      </div>
      <span class="meter" :class="{active:playing}" aria-hidden="true">
        <i v-for="i in 5" :key="i"></i>
      </span>
    </div>
    <div class="timeline">
      <span>{{ clock(time) }}</span>
      <input type="range" min="0" :max="duration" step="1" :value="time" aria-label="Положение в главе"
        :style="{ '--progress': (time / duration * 100) + '%' }" :aria-valuetext="clock(time)"
        @input="$emit('jump',Number($event.target.value))" />
      <span>{{ clock(duration) }}</span>
    </div>
    <div class="transport">
      <div class="transport-start">
        <label class="speed">
          <select aria-label="Скорость воспроизведения" :value="speed" @change="$emit('speed',Number($event.target.value))">
            <option v-for="rate in speeds" :key="rate" :value="rate">{{ speedLabel(rate) }}</option>
          </select>
          <daily-practice-icon name="chevron" />
        </label>
        <afr-button text class="speed speed-trigger" aria-haspopup="dialog" :aria-expanded="speedOpen"
          :aria-label="'Скорость воспроизведения, ' + speedLabel(speed)" @click="speedOpen = true">
          {{ speedLabel(speed) }}<daily-practice-icon name="chevron" />
        </afr-button>
        <afr-volume class="book-volume" inline-on-desktop />
      </div>
      <div class="main-buttons">
        <afr-button text class="skip" :disabled="!current" aria-label="Предыдущая фраза" @click="$emit('previous')">
          <daily-practice-icon name="skip" class="rotate-180" />
        </afr-button>
        <afr-button class="play" :aria-label="playing ? 'Пауза' : 'Слушать главу'" @click="$emit('toggle')">
          <daily-practice-icon :name="playing ? 'pause' : 'play'" :class="{paused:playing}" />
        </afr-button>
        <afr-button text class="skip" :disabled="current===count-1" aria-label="Следующая фраза" @click="$emit('next')">
          <daily-practice-icon name="skip" />
        </afr-button>
      </div>
      <afr-button text class="once" :aria-pressed="single && playing" aria-label="Прослушать только эту фразу" @click="$emit('repeat')">
        <daily-practice-icon name="repeat-one" /> <span>Фраза</span>
      </afr-button>
    </div>
    <p v-if="failed" role="alert" class="mt-2 text-sm text-red-700">Не удалось загрузить аудио. Проверьте подключение и повторите попытку.</p>
    <afr-dialog v-model="speedOpen" width="24rem">
      <template #header>Скорость воспроизведения</template>
      <playback-speed-options class="sky" :speeds="speeds" :speed="speed" @select="selectSpeed" />
    </afr-dialog>
  </div>
</template>
<style scoped>
.player {
  --blue: #0369a1;
  background: linear-gradient(145deg, #f3faff, #e6f3ff 85%);
  color: #0c4a6e;
  padding: 18px 18px 20px;
}
.heading { display:flex; align-items:center; gap:13px; margin-bottom:9px; }
.heading img { width:58px; height:58px; border-radius:12px; object-fit:cover; object-position:48% 50%; box-shadow:0 2px 6px #164c801f; }
.heading h2 { font-size:1.04rem; font-weight:700; color:#0c385d; overflow-wrap:anywhere; }
.heading p { font-size:.8rem; color:#446682; margin-top:.12rem; }
.meter { display:flex; gap:3px; align-items:center; margin-left:auto; }
.meter i { width:3px; height:9px; background:#3595cf; border-radius:4px; }
.meter i:nth-child(2) { height:19px; animation-delay:-.4s; }
.meter i:nth-child(3) { height:26px; animation-delay:-.6s; }
.meter i:nth-child(4) { height:15px; animation-delay:-.2s; }
.meter i:nth-child(5) { animation-delay:-.55s; }
@media(prefers-reduced-motion:no-preference) {
  .active i { animation:pulse .72s ease-in-out infinite alternate; }
  @keyframes pulse { from {transform:scaleY(.38)} to {transform:scaleY(1.13)} }
}
.timeline { display:flex; align-items:center; gap:12px; font-size:.76rem; font-weight:600; font-variant-numeric:tabular-nums; }
.timeline input {
  min-width:0; flex:1; height:32px; border:none; cursor:pointer; padding:0; appearance:none;
  background:linear-gradient(to right,#0879bf var(--progress),#c0ddef var(--progress)) center / 100% 5px no-repeat;
}
.timeline input::-webkit-slider-thumb {
  appearance:none; width:15px; height:15px; border:3px solid white; border-radius:100%;
  background:var(--blue); box-shadow:0 1px 5px #003d7066;
}
.timeline input::-moz-range-thumb {
  width:10px; height:10px; border:3px solid white; border-radius:100%;
  background:var(--blue); box-shadow:0 1px 5px #003d7066;
}
.transport { display:grid; grid-template-columns:1fr auto 1fr; align-items:center; margin-top:6px; }
.transport-start { display:contents; }
.book-volume { grid-column:1 / -1; grid-row:2; margin-top:8px; }
.main-buttons { display:flex; gap:5px; align-items:center; }
.transport .main-buttons button,.transport .once { min-width:44px; min-height:44px; padding:0; border:0; border-radius:50%; color:#075985; }
.transport .main-buttons button:disabled { opacity:.28; }
.transport .main-buttons button :deep(svg),.transport .once :deep(svg) { margin:0; }
.transport .skip :deep(svg) { width:21px; height:21px; fill:currentColor; stroke-width:2.2; }
.transport .main-buttons .play {
  width:58px; height:58px; color:white; background:linear-gradient(145deg,#168ee0,#035c9c);
  box-shadow:0 4px 12px #0768aa40,0 0 0 5px #ffffff90;
}
.transport .main-buttons .play:hover { filter:brightness(1.08); }
.play:active { transform:scale(.96); }
.transport .play :deep(svg) { width:26px; height:26px; fill:currentColor; stroke-width:2.4; }
.transport .play :deep(svg.paused) { stroke-width:4; }
.transport .once,.speed { position:relative; border-radius:14px; font-weight:600; font-size:.8rem; color:#075985; }
.transport .once { justify-self:end; gap:4px; padding:0 6px; }
.transport .once :deep(svg) { width:18px; height:18px; }
.transport .once[aria-pressed=true] { background:#c7e4ff; color:#0c4a6e; }
.speed { justify-self:start; }
.speed :deep(svg) { position:absolute; margin:0; width:13px; height:13px; right:6px; top:calc(50% - 6px); transform:rotate(90deg); pointer-events:none; }
.transport .speed-trigger { display:none; }
.speed select {
  appearance:none; display:block; font:inherit; font-variant-numeric:tabular-nums; padding:0 20px 0 8px; height:44px;
  min-width:54px; cursor:pointer; border:0; border-radius:14px; background:#ffffffaf; color:inherit;
}
.speed select:focus-visible,.timeline input:focus-visible { outline:2px solid #0284c7; outline-offset:2px; }
@media(max-width:1023px) {
  .player { padding:0 15px 4px; }
  .heading, label.speed { display:none; }
  .timeline input { height:24px; background-size:100% 4px; }
  .transport { margin-top:0; }
  .transport-start { display:flex; align-items:center; min-width:max-content; }
  .book-volume { margin:0; }
  .transport .main-buttons .play { width:44px; height:44px; box-shadow:0 2px 6px #0768aa40,0 0 0 3px #ffffff90; }
  .transport .play :deep(svg) { width:22px; height:22px; }
  .transport .speed-trigger {
    display:inline-flex; min-width:56px; height:44px; padding:0 22px 0 8px; border:0;
    color:#075985; background:#ffffffaf; font-variant-numeric:tabular-nums;
  }
  .speed-trigger :deep(svg) { transform:rotate(-90deg); }
}
@media(max-width:385px) {
  .player { padding-inline:10px; }
  .main-buttons { gap:1px; }
  .transport .once { flex-direction:column; gap:0; font-size:.7rem; }
  .transport .speed-trigger { padding-left:5px; min-width:52px; }
}
</style>
