<script setup>
import axios from 'axios';
import { computed, ref, shallowRef, watch } from 'vue';
import PostImageViewer from './PostImageViewer.vue';

const props = defineProps({
  html: { type: String, required: true },
  imagesUrl: { type: String, default: null },
  imageCount: { type: Number, default: 0 },
  openLinksInNewTab: Boolean,
});
const content = ref(null);
const gallery = shallowRef(null);
let imagesRequest = null;
let imageHeights;

// Set loading before v-html inserts the sanitized markup, including during SSR.
const markup = computed(() => {
  const html = props.html.replace(/<img(?=\s|>)/gi, '<img loading="lazy" decoding="async" data-pending');
  if (props.imageCount < 2) return html;

  // Post previews contain just the cover, in its original place in the text.
  return html.replace(/<img\b[^>]*>/i, image =>
    `<button type="button" class="post-cover" aria-haspopup="dialog" aria-label="Открыть галерею. Всего изображений — ${props.imageCount}">`
    + image + `<span class="cover-count" aria-hidden="true">${props.imageCount}</span></button>`);
});

function prepareImage(image) {
  if (!(image instanceof HTMLImageElement)) return;
  image.removeAttribute('data-pending');
  image.style.removeProperty('--post-image-height');
  if (!image.naturalWidth || !image.naturalHeight || image.closest('a, summary, .post-cover')) return;
  image.tabIndex = 0;
  image.setAttribute('role', 'button');
  image.setAttribute('aria-haspopup', 'dialog');
  image.setAttribute('aria-label', image.alt ? 'Увеличить изображение «' + image.alt + '»' : 'Увеличить изображение');
}

// v-html replaces even the cover shared by a preview and the full post.
// Reserve its rendered height until the browser has resolved the new image.
watch(markup, () => {
  imageHeights = new Map();
  for (const image of content.value?.querySelectorAll('img[src]') ?? []) {
    if (image.offsetHeight) imageHeights.set(image.src, image.offsetHeight);
  }
});

watch([content, markup, () => props.imagesUrl, () => props.openLinksInNewTab], () => {
  gallery.value = null;
  imagesRequest = null;
  if (props.openLinksInNewTab) {
    for (const link of content.value?.querySelectorAll('a[href]') ?? []) {
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
    }
  }
  const cover = content.value?.querySelector('.post-cover img');
  if (cover) {
    // Keep the author's alignment and width on the button enclosing the photo and counter.
    const button = cover.parentElement;
    button.style.cssText = cover.style.cssText;
    cover.removeAttribute('style');
    if (button.style.width) cover.style.width = '100%';
    if (cover.alt) button.setAttribute('aria-label', cover.alt + '. ' + button.getAttribute('aria-label'));
  }
  for (const image of content.value?.querySelectorAll('img[data-pending]') ?? []) {
    if (image.complete) prepareImage(image);
    else if (imageHeights?.has(image.src)) {
      image.style.setProperty('--post-image-height', imageHeights.get(image.src) + 'px');
    }
  }
  imageHeights = null;
}, { flush: 'post' });

async function preview(event) {
  const cover = event.target.closest('.post-cover');
  // Native buttons already turn Enter and Space into a click.
  if (cover && event.type !== 'click') return;
  const image = cover ? cover.querySelector('img') : event.target;
  if (!(image instanceof HTMLImageElement) || (!cover && image.getAttribute('role') !== 'button')) return;
  // Include lazy images that have not loaded yet, but never reveal a closed spoiler.
  const items = [...content.value.querySelectorAll('img[src]')].filter(item =>
    item.getAttribute('src').trim() && !item.closest('a, summary, details:not([open])'));
  const initialIndex = items.indexOf(image);
  if (initialIndex < 0) return;
  event.preventDefault();
  (cover || image).focus({ preventScroll: true });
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
  height: var(--post-image-height, auto);
  @apply rounded bg-slate-200/60;
}
.post-markup :deep(img[data-pending]:not([width])) { width: min(100%, 30rem); }
.post-markup :deep(img[role="button"]) { @apply cursor-zoom-in; }
.post-markup :deep(.post-cover) {
  @apply relative block w-fit max-w-full cursor-zoom-in text-left;
}
.post-markup :deep(.cover-count) {
  @apply absolute bottom-2 left-2 inline-flex items-center gap-1.5 rounded-full bg-slate-950/80 px-2.5 py-1 text-sm font-semibold leading-5 tabular-nums text-white shadow-sm;
}
.post-markup :deep(.cover-count::before) {
  content: '';
  width: 1rem;
  height: 1rem;
  background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none' stroke='white' stroke-width='1.7' stroke-linejoin='round' stroke-linecap='round'%3E%3Crect x='5' y='2' width='13' height='13' rx='2'/%3E%3Cpath d='M2 6v10q0 2 2 2h10M5 12l4-4 3 3 2-2 4 4'/%3E%3C/svg%3E") center/contain no-repeat;
}
.post-markup :deep(img[role="button"]:focus-visible),
.post-markup :deep(.post-cover:focus-visible) {
  @apply outline outline-2 -outline-offset-2 outline-sky-700;
}
</style>
