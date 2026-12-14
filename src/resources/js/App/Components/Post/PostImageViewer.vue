<script setup>
import { computed, nextTick, ref } from 'vue';
import { useSwipe } from '@vueuse/core';
import { ArrowLeftBold, ArrowRightBold, ZoomIn, ZoomOut } from '@element-plus/icons-vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';

const props = defineProps({
  images: { type: Array, required: true },
  initialIndex: { type: Number, required: true },
});
const emit = defineEmits(['close']);
const open = ref(true);
const stage = ref(null);
const photo = ref(null);
const index = ref(props.initialIndex);
const multiple = computed(() => props.images.length > 1);
const image = computed(() => props.images[index.value]);
const ratio = ref(image.value.ratio);
const failed = ref(false);
const zoomed = ref(false);
const action = computed(() => zoomed.value ? 'Уместить целиком' : 'Увеличить вдвое');
let drag = null;
let dragged = false;

function move(step) {
  if (!multiple.value) return;
  index.value = (index.value + step + props.images.length) % props.images.length;
  zoomed.value = false;
  drag = null;
  failed.value = false;
  ratio.value = image.value.ratio;
  stage.value.scrollTo(0, 0);
  // Swiping can also hide the focused image or disable the zoom button.
  if (!ratio.value) {
    const dialog = stage.value.closest('dialog');
    if (dialog.querySelector('.image-surface:focus, .zoom-control:focus')) {
      dialog.focus({ preventScroll: true });
    }
  }
}

function onKeydown(event) {
  if (!multiple.value || event.altKey || event.ctrlKey || event.metaKey) return;
  if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
  event.preventDefault();
  move(event.key === 'ArrowLeft' ? -1 : 1);
}

useSwipe(stage, {
  onSwipeEnd(event, direction) {
    if (zoomed.value || event.type !== 'touchend' || event.touches.length) return;
    if (direction === 'left') move(1);
    if (direction === 'right') move(-1);
  },
});

function onImageState({ target, type }) {
  if (target !== photo.value) return;
  failed.value = type === 'error';
  if (!failed.value) ratio.value = target.naturalWidth / target.naturalHeight;
}

function startPan(event) {
  dragged = false;
  if (!zoomed.value || event.pointerType !== 'mouse' || event.button !== 0) return;
  drag = { x: event.clientX, y: event.clientY, left: stage.value.scrollLeft, top: stage.value.scrollTop };
  event.currentTarget.setPointerCapture(event.pointerId);
}

function pan(event) {
  if (!drag) return;
  const x = drag.x - event.clientX;
  const y = drag.y - event.clientY;
  if (!dragged && Math.hypot(x, y) < 4) return;
  dragged = true;
  stage.value.scrollTo(drag.left + x, drag.top + y);
}

async function toggleZoom(event) {
  if (dragged && event?.detail) return;
  const viewport = stage.value;
  const rect = photo.value.getBoundingClientRect();
  const pointed = event?.target === photo.value && event.detail > 0;
  const x = pointed ? (event.clientX - rect.left) / rect.width : 0.5;
  const y = pointed ? (event.clientY - rect.top) / rect.height : 0.5;
  zoomed.value = !zoomed.value;
  await nextTick();
  // Keep the selected part of a tall illustration in view when zooming.
  viewport.scrollLeft = photo.value.clientWidth * x - viewport.clientWidth / 2;
  viewport.scrollTop = photo.value.clientHeight * y - viewport.clientHeight / 2;
}
</script>

<template>
  <afr-dialog v-model="open" class-style="post-image-viewer" width="84rem" @keydown="onKeydown" @closed="emit('close')">
    <template #header>
      <div v-if="multiple" class="gallery-navigation">
        <button type="button" class="gallery-arrow left-4" aria-label="Предыдущее изображение" aria-keyshortcuts="ArrowLeft" @click="move(-1)">
          <ArrowLeftBold class="size-5" aria-hidden="true" />
        </button>
        <span role="status" class="tabular-nums">
          <span class="sr-only sm:not-sr-only">Изображение </span>{{ index + 1 }} из {{ images.length }}
        </span>
        <button type="button" class="gallery-arrow right-4" aria-label="Следующее изображение" aria-keyshortcuts="ArrowRight" @click="move(1)">
          <ArrowRightBold class="size-5" aria-hidden="true" />
        </button>
      </div>
      <template v-else>Просмотр изображения</template>
    </template>
    <template #header-actions>
      <button type="button" class="zoom-control" :disabled="!ratio || failed" :aria-label="action" :title="action" @click="toggleZoom()">
        <component :is="zoomed ? ZoomOut : ZoomIn" class="size-5" aria-hidden="true" />
      </button>
    </template>
    <div ref="stage" class="image-stage" :class="{ 'has-gallery': multiple, 'can-swipe': multiple && !zoomed }"
      :style="{ '--image-ratio': ratio }" @click.self="open = false">
      <span v-if="failed || !ratio" role="status" class="m-auto p-4 text-center text-slate-200">
        {{ failed ? 'Не удалось загрузить изображение' : 'Загрузка…' }}
      </span>
      <button v-show="ratio && !failed" type="button" class="image-surface" :class="{ 'is-zoomed': zoomed }"
        :aria-label="image.alt || 'Изображение'" :aria-pressed="zoomed" :title="action"
        @pointerdown="startPan" @pointermove="pan" @lostpointercapture="drag = null" @click="toggleZoom">
        <img :key="index" ref="photo" :src="image.src" :alt="image.alt" decoding="async" draggable="false"
          @load="onImageState" @error="onImageState" />
      </button>
    </div>
  </afr-dialog>
</template>

<style>
dialog.afr-dialog.post-image-viewer {
  @apply border-0 bg-slate-950 p-0;
}
dialog.afr-dialog.post-image-viewer::backdrop { @apply bg-slate-950/80; }
.post-image-viewer .dialog-content {
  padding: 0 env(safe-area-inset-right, 0px) env(safe-area-inset-bottom, 0px) env(safe-area-inset-left, 0px);
}
.post-image-viewer .dialog-header { @apply py-1.5; }
.post-image-viewer .dialog-title { @apply text-base; }
</style>

<style scoped>
.gallery-navigation { @apply flex items-center gap-1 whitespace-nowrap; }
.gallery-arrow, .zoom-control {
  @apply grid size-11 shrink-0 place-items-center rounded-lg text-sky-700 hover:bg-sky-100 focus-visible:outline-sky-700 disabled:opacity-40;
}
@media (min-width: 640px) and (pointer: fine) {
  .gallery-arrow {
    @apply absolute z-10 -translate-y-1/2 rounded-full bg-slate-900/70 text-white ring-1 ring-white/40 hover:bg-slate-800 focus-visible:outline-white;
    top: calc(50% + 1.75rem);
  }
}
.image-stage {
  --available-height: calc(100dvh - 7rem - env(safe-area-inset-bottom, 0px));
  max-height: var(--available-height);
  @apply flex overflow-auto overscroll-contain;
}
.image-stage.has-gallery { height: var(--available-height); }
.image-stage.can-swipe { touch-action: pan-y pinch-zoom; }
.image-surface {
  --fit-width: min(100%, var(--available-height) * var(--image-ratio));
  width: var(--fit-width);
  @apply m-auto block shrink-0 cursor-zoom-in focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-sky-400;
}
.image-surface.is-zoomed { width: calc(2 * var(--fit-width)); cursor: grab; }
.image-surface.is-zoomed:active { cursor: grabbing; }
.image-surface img { @apply block h-auto w-full select-none; }
</style>
