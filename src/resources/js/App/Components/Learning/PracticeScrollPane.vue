<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import DailyPracticeIcon from './DailyPracticeIcon.vue';

const viewport = ref(null);
const end = ref(null);
const moreBelow = ref(false);
let observer;

onMounted(() => {
  observer = new IntersectionObserver(([entry]) => {
    moreBelow.value = !entry.isIntersecting;
  }, { root: viewport.value, rootMargin: '0px 0px 1px' });
  observer.observe(end.value);
});
onBeforeUnmount(() => observer?.disconnect());

defineExpose({ scrollToTop() { viewport.value.scrollTop = 0; } });
</script>

<template>
  <div class="practice-scroll-pane">
    <div ref="viewport" class="question-pane">
      <slot />
      <span ref="end" class="pane-end" aria-hidden="true"></span>
    </div>
    <span v-if="moreBelow" class="scroll-cue" aria-hidden="true">
      <daily-practice-icon name="chevron" />
    </span>
  </div>
</template>

<style scoped>
.practice-scroll-pane {
  position: relative;
  display: grid;
  grid-template-rows: minmax(0, 1fr);
  min-height: 0;
  border: 1px solid var(--practice-border, #bdd3e7);
  border-radius: var(--practice-radius, .85rem);
  background: #fff;
}
.question-pane {
  display: flex;
  flex-direction: column;
  min-height: 0;
  overflow: hidden auto;
  overflow-anchor: none;
  scrollbar-gutter: stable;
  border-radius: inherit;
}
.pane-end { flex: none; height: 0; }
.scroll-cue { display: none; }
@media (max-width: 800px), (pointer: coarse) {
  .practice-scroll-pane:not([inert]) > .scroll-cue {
    position: absolute;
    inset: auto 0 .25rem;
    display: grid;
    place-items: center;
    width: 1.75rem;
    height: 1.125rem;
    margin-inline: auto;
    border: 1px solid var(--practice-border, #bdd3e7);
    border-radius: 1rem;
    background: #f5faff;
    box-shadow: 0 2px 6px #18344c20;
    color: var(--practice-blue, #165ca7);
    pointer-events: none;
  }
  .scroll-cue svg { width: .875rem; height: .875rem; transform: rotate(90deg); }
}
</style>
