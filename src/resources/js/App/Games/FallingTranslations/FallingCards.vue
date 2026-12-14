<script setup>
import { ref } from 'vue';

defineProps({
  options: { type: Array, required: true },
  removed: { type: Array, required: true },
  wrong: { type: Array, required: true },
  revealed: Number,
  locked: Boolean,
  review: Boolean,
});
defineEmits(['choose']);
const field = ref(null);

defineExpose({
  move(progress) {
    field.value?.style.setProperty('--fall', progress);
  },
  card(index) {
    return field.value?.querySelectorAll('button')[index];
  },
});
</script>

<template>
  <div ref="field" class="field" :class="{ review }" role="group" aria-label="Варианты перевода">
    <div class="answers" :class="'count-' + options.length">
      <button
        v-for="(option, index) in options" :key="option.id"
        class="choice" type="button" :aria-keyshortcuts="String(index + 1)"
        :disabled="locked || removed.includes(option.id)"
        :class="{
          faded: removed.includes(option.id) || (revealed && revealed !== option.id),
          wrong: wrong.includes(option.id),
          correct: revealed === option.id,
          long: option.text.length > 10,
        }"
        @click="$emit('choose', index)"
      >
        <kbd aria-hidden="true">{{ index + 1 }}</kbd>
        <span>{{ option.text }}</span>
      </button>
    </div>
  </div>
</template>

<style scoped>
.field {
  position: relative; container-type: size; width: min(94%, 1100px);
  margin: 0 auto; min-height: 0; --fall: 0;
}
.answers {
  --columns: 3;
  --offset: min(6cqh, 24px);
  display: grid; grid-template-columns: repeat(var(--columns), minmax(0, 1fr));
  justify-items: center; grid-auto-rows: 1fr; gap: clamp(12px, 3cqh, 24px) min(2cqw, 20px);
  padding: 10px 0 calc(var(--offset) + 10px);
  transform: translateY(calc((100cqh - 100%) * var(--fall)));
  will-change: transform;
}
.count-4,.count-7 { --columns: 4; }
.count-5,.count-6,.count-7 { --offset: 0px; }
.count-3,.count-4 { --offset: min(13cqh, 66px); }
.choice {
  --paper: #fffaff; --wash: #e2d9ff; --edge: #aa99df; --label: #4a3889;
  width: min(100%, 238px); min-height: clamp(54px, 10cqh, 78px);
  display: flex; justify-content: center; align-items: center; gap: 8px;
  position: relative; padding: 9px 10px; border: 2px solid #fffe; border-radius: 24px;
  background: linear-gradient(var(--paper),var(--wash)); color: var(--label);
  box-shadow: inset 0 2px #ffffff9e, 0 4px var(--edge), 0 11px 20px #12445e40;
  font-size: clamp(17px, 2.45cqw, 24px); font-weight: 700; line-height: 1.15;
  transition: opacity .25s, scale .15s, filter .15s;
  touch-action: manipulation; user-select: none;
}
.choice span { min-width: 0; overflow-wrap: anywhere; hyphens: auto; }
.choice.long { font-size: clamp(15px, 2cqw, 19px); }
.choice:nth-child(3n+2) { --paper: #fffcef; --wash: #ffe8a6; --edge: #ddb15c; --label: #714908; }
.choice:nth-child(3n) { --paper: #f5fff9; --wash: #b8f3e5; --edge: #67b9ad; --label: #0e605e; }
.choice:nth-child(4),.choice:nth-child(6) { --paper: #fff9fd; --wash: #ffd5e4; --edge: #df9cba; --label: #913858; }
.choice:nth-child(2) { top: var(--offset); }
.choice:nth-child(3),.choice:nth-child(5) { top: calc(var(--offset) * .4); }
.choice:nth-child(6) { top: var(--offset); }
.choice::before,.choice::after {
  content: ''; position: absolute; bottom: calc(100% + 6px); left: 23%;
  width: 4px; height: min(4cqh, 27px); border-radius: 9px;
  background: linear-gradient(transparent,#f3ffffbb); pointer-events: none;
}
.choice::after { left: auto; right: 26%; width: 3px; height: min(3cqh, 21px); }
.choice kbd { display: grid; place-items: center; flex: none; width: 24px; height: 24px; border-radius: 8px; background: #19396912; font: 700 14px Verdana,sans-serif; }
@media (hover: hover) { .choice:enabled:hover { scale: 1.035; filter: brightness(1.06); } }
.choice:enabled:active { scale: .96; }
.choice:focus-visible { outline: 3px solid #103e5c; outline-offset: 3px; }
.choice.faded { opacity: 0; scale: .76; pointer-events: none; }
.choice.wrong { background: #ffccd7; color: #962342; --edge: #d65b77; transition-delay: .32s; }
.choice.correct { color: #10502d; background: #ceffb4; --edge: #75bf7e; scale: 1.04; }
.review .answers { --fall: .45; }
.review .choice::before,.review .choice::after { display: none; }
@container (max-width: 770px) {
  .answers { --columns: 2; --offset: 0px; }
  .count-3 { --columns: 3; --offset: min(14cqh, 64px); }
  .choice { font-size: clamp(14px, 3.6cqw, 19px); padding: 7px 5px; border-radius: 18px; }
  .choice.long { font-size: clamp(13px, 3.2cqw, 16px); }
  .choice kbd { display: none; }
  .choice:nth-child(n+3)::before,.choice:nth-child(n+3)::after { display: none; }
  .count-3:has(.long) { --columns: 2; --offset: 0px; }
}
@container (max-height: 335px) {
  .answers { --offset: 0px; row-gap: 9px; padding: 3px 0 8px; }
  .choice { min-height: 44px; padding: 4px; font-size: 15px; border-radius: 14px; }
  .choice.long { font-size: 13px; }
  .choice kbd,.choice::before,.choice::after { display: none; }
}
@container (min-width: 480px) and (max-height: 270px) {
  .answers { --columns: 3; }
  .answers.count-7,.answers.count-4 { --columns: 4; }
}
@media (prefers-reduced-motion: reduce) {
  .answers { --fall: .45; }
  .choice { transition: none; }
  .choice::before,.choice::after { display: none; }
}
</style>
