<script setup>
import { computed } from 'vue';

const props = defineProps({
  completed: { type: Number, required: true },
  total: { type: Number, required: true },
  stageSize: { type: Number, default: 4 },
});

const stops = computed(() => Math.ceil(props.total / props.stageSize));
const position = computed(() => {
  const stage = Math.floor(props.completed / props.stageSize);
  const size = Math.min(props.stageSize, props.total - stage * props.stageSize);
  if (!size) return 100;
  return 100 * (stage + (props.completed % props.stageSize) / size) / stops.value;
});
</script>

<template>
  <div class="rail" aria-hidden="true">
    <div class="wire">
      <div class="route">
        <span v-for="i in stops + 1" :key="i" :class="{ reached: (i - 1) * 100 <= position * stops }" />
        <div class="cabin" :style="{ left: position + '%' }">
          <div class="windows"><i /><i /><i /></div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.rail { position: relative; height: clamp(52px, 8svh, 84px); pointer-events: none; }
.wire { position: absolute; top: 19%; inset-inline: -1%; height: 2px; background: #1b536fc2; box-shadow: 0 1px #fff6; transform: rotate(-1.2deg); }
.route { position: relative; margin-inline: 8%; display: flex; justify-content: space-between; align-items: center; height: 100%; }
.route > span { width: 13px; height: 13px; border-radius: 50%; background: #256688; border: 2px solid #defaff; }
.route .reached { background: #c2fb89; border-color: #215769; }
.cabin { position: absolute; width: 20px; height: 8px; transform: translateX(-50%); background: #254d5d; border-radius: 4px; transition: left .65s ease-in-out; }
.cabin::before { content: ''; position: absolute; top: 5px; left: 4px; width: 9px; height: 12px; border: solid #2c4e60; border-width: 0 3px 3px 0; border-radius: 0 0 5px; transform: skew(-16deg); }
.windows { display: flex; gap: 2px; padding: 5px 4px 10px; position: absolute; width: 48px; height: 33px; left: -14px; top: 16px; border-radius: 12px 12px 10px 10px; background: linear-gradient(#ff9771,#e64736 22%,#fa5739 78%,#c7372b); transform: rotate(1.2deg); box-shadow: 0 4px 5px #135a7840,inset 0 2px #ffd5ac; }
.windows i { flex: 1; background: linear-gradient(135deg,#d9ffff 5%,#99e3fb 50%,#5396b6 51%); border: 2px solid #334f60; border-radius: 4px; }
.windows i:first-child { border-top-left-radius: 9px; }
.windows i:last-child { border-top-right-radius: 9px; }
@media (max-width: 640px), (max-height: 600px) {
  .wire { transform: rotate(-.9deg); }
  .cabin { transform: translateX(-50%) scale(.78); }
  .route > span { width: 10px; height: 10px; }
}
@media (max-height: 465px) { .rail { height: 12px; } .windows,.cabin::before { display: none; } .cabin { background: #ff563e; height: 14px; } }
@media (prefers-reduced-motion: reduce) { .cabin { transition: none; } }
</style>
