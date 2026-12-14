<script setup>
import axios from 'axios';
import { computed, ref, shallowRef, watch } from 'vue';
import PostImageViewer from './PostImageViewer.vue';

const props = defineProps({
  html: { type: String, required: true },
  imagesUrl: { type: String, default: null },
});
const content = ref(null);
const gallery = shallowRef(null);
let imagesRequest = null;

// Set loading before v-html inserts the sanitized markup, including during SSR.
const markup = computed(() => props.html.replace(/<img(?=\s|>)/gi, '<img loading="lazy" decoding="async" data-pending'));

function prepareImage(image) {
  if (!(image instanceof HTMLImageElement)) return;
  image.removeAttribute('data-pending');
  if (!image.naturalWidth || !image.naturalHeight || image.closest('a, summary')) return;
  image.tabIndex = 0;
  image.setAttribute('role', 'button');
  image.setAttribute('aria-haspopup', 'dialog');
  image.setAttribute('aria-label', image.alt ? 'Увеличить изображение «' + image.alt + '»' : 'Увеличить изображение');
}

watch([content, markup, () => props.imagesUrl], () => {
  gallery.value = null;
  imagesRequest = null;
  for (const image of content.value?.querySelectorAll('img[data-pending]') ?? []) {
    if (image.complete) prepareImage(image);
  }
}, { flush: 'post' });

async function preview(event) {
  const image = event.target;
  if (!(image instanceof HTMLImageElement) || image.getAttribute('role') !== 'button') return;
  // Include lazy images that have not loaded yet, but never reveal a closed spoiler.
  const items = [...content.value.querySelectorAll('img[src]')].filter(item =>
    item.getAttribute('src').trim() && !item.closest('a, summary, details:not([open])'));
  const initialIndex = items.indexOf(image);
  if (initialIndex < 0) return;
  event.preventDefault();
  image.focus({ preventScroll: true });
  const images = items.map(item => ({
    src: item.getAttribute('src'),
    alt: item.alt,
    ratio: item.naturalHeight ? item.naturalWidth / item.naturalHeight : null,
  }));
  const selection = { images, initialIndex };
  gallery.value = selection;

  // A feed preview may end before the last image. Fetch only the list, once per card.
  if (!props.imagesUrl) return;
  try {
    imagesRequest ??= axios.get(props.imagesUrl);
    const { data } = await imagesRequest;
    if (gallery.value !== selection || !Array.isArray(data) || data.length <= images.length) return;
    if (images.every((item, index) => item.src === data[index].src)) {
      gallery.value = { initialIndex, images: images.concat(data.slice(images.length)) };
    }
  } catch {
    // Keep the images available in the card and retry on the next open.
    imagesRequest = null;
  }
}
</script>

<template>
  <div class="post-content">
    <div ref="content" class="post-markup" v-html="markup"
      @load.capture="prepareImage($event.target)" @error.capture="prepareImage($event.target)"
      @click="preview" @keydown.enter="preview" @keydown.space="preview" />
    <post-image-viewer v-if="gallery" v-bind="gallery" @close="gallery = null" />
  </div>
</template>

<style scoped>
/* Unsized images must occupy space so a long strip does not all appear in the viewport. */
.post-markup :deep(img[data-pending]:not([width][height])) {
  aspect-ratio: auto 3 / 2;
  @apply rounded bg-slate-200/60;
}
.post-markup :deep(img[data-pending]:not([width])) { width: min(100%, 30rem); }
.post-markup :deep(img[role="button"]) { @apply cursor-zoom-in; }
.post-markup :deep(img[role="button"]:focus-visible) {
  @apply outline outline-2 -outline-offset-2 outline-sky-700;
}
</style>
