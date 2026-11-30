<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { NodeViewWrapper, nodeViewProps } from '@tiptap/vue-3';
import { closeHistory } from '@tiptap/pm/history';

const props = defineProps(nodeViewProps);
const row = ref(null);
const frame = ref(null);
const liveWidth = ref(null);
const width = computed(() => liveWidth.value === null ? props.node.attrs.width : liveWidth.value + 'px');
const handles = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
let gesture;

function startResize(event, edge) {
  if (!props.editor.isEditable || gesture || !event.isPrimary || event.button !== 0) return;
  const rect = frame.value.getBoundingClientRect();
  if (!rect.width || !rect.height) return;
  props.editor.commands.setNodeSelection(props.getPos());
  const handle = event.currentTarget;
  gesture = {
    edge, handle, pointer: event.pointerId, x: event.clientX, y: event.clientY,
    width: rect.width, ratio: rect.width / rect.height,
    max: row.value.clientWidth,
  };
  handle.setPointerCapture(event.pointerId);
  window.addEventListener('keydown', cancelOnEscape);
}

function resize(event) {
  if (!gesture || event.pointerId !== gesture.pointer) return;
  const { edge, x, y, width, ratio, max } = gesture;
  const dx = edge.includes('w') ? x - event.clientX : edge.includes('e') ? event.clientX - x : 0;
  const dy = edge.includes('n') ? y - event.clientY : edge.includes('s') ? event.clientY - y : 0;
  const horizontal = props.node.attrs.align === 'center' ? dx * 2 : dx;
  const delta = Math.abs(horizontal) >= Math.abs(dy * ratio) ? horizontal : dy * ratio;
  liveWidth.value = Math.round(Math.min(max, Math.max(32, width + delta)));
}

function endResize(event, commit) {
  if (!gesture || (event && event.pointerId !== gesture.pointer)) return;
  const { handle, pointer } = gesture;
  gesture = null;
  if (commit && liveWidth.value !== null && props.editor.isEditable) {
    const { view } = props.editor;
    const tr = closeHistory(view.state.tr);
    tr.setNodeMarkup(props.getPos(), undefined, { ...props.node.attrs, width: liveWidth.value + 'px' });
    view.dispatch(tr);
  }
  liveWidth.value = null;
  if (handle.hasPointerCapture(pointer)) handle.releasePointerCapture(pointer);
  window.removeEventListener('keydown', cancelOnEscape);
}

function cancelOnEscape(event) {
  if (event.key === 'Escape') {
    event.preventDefault();
    endResize(null, false);
  }
}
onBeforeUnmount(() => endResize(null, false));
</script>

<template>
  <node-view-wrapper class="post-image-node" contenteditable="false">
    <div ref="row" class="image-row" :data-align="node.attrs.align">
      <div ref="frame" class="image-frame" :class="{ 'is-selected': selected && editor.isEditable }"
        :style="{ width: width || 'fit-content' }">
        <img :src="node.attrs.src" :alt="node.attrs.alt || ''" :title="node.attrs.title"
          data-drag-handle :draggable="editor.isEditable" referrerpolicy="no-referrer" />
        <template v-if="selected && editor.isEditable">
          <span v-for="edge in handles" :key="edge" class="resize-handle" :class="'edge-' + edge" aria-hidden="true"
            @pointerdown.stop.prevent="startResize($event, edge)" @pointermove="resize"
            @pointerup.stop="endResize($event, true)" @pointercancel="endResize($event, false)"
            @lostpointercapture="endResize($event, false)" @dragstart.prevent.stop />
          <span v-if="liveWidth !== null" class="width-label">{{ liveWidth }} px</span>
        </template>
      </div>
    </div>
  </node-view-wrapper>
</template>

<style scoped>
.image-row { display: flex; padding-block: 5px; }
.image-row[data-align="center"] { justify-content: center; }
.image-row[data-align="right"] { justify-content: flex-end; }
.image-frame { position: relative; max-width: 100%; min-width: 0; }
.image-frame img { display: block; width: 100%; height: auto; }
.image-frame img[draggable="true"] { cursor: grab; }
.image-frame img[draggable="true"]:active { cursor: grabbing; }
.image-frame:has(img[draggable="true"]:hover), .image-frame.is-selected { outline: 2px solid #0284c7; outline-offset: 1px; }
.resize-handle { position: absolute; z-index: 1; width: 22px; height: 22px; transform: translate(-50%, -50%); touch-action: none; }
.resize-handle::after { content: ''; position: absolute; inset: 6px; border: 2px solid #0369a1; background: white; border-radius: 3px; }
.edge-nw, .edge-n, .edge-ne { top: 0; }
.edge-w, .edge-e { top: 50%; }
.edge-sw, .edge-s, .edge-se { top: 100%; }
.edge-nw, .edge-w, .edge-sw { left: 0; }
.edge-n, .edge-s { left: 50%; cursor: ns-resize; }
.edge-ne, .edge-e, .edge-se { left: 100%; }
.edge-w, .edge-e { cursor: ew-resize; }
.edge-ne, .edge-sw { cursor: nesw-resize; }
.edge-nw, .edge-se { cursor: nwse-resize; }
.width-label { @apply pointer-events-none absolute bottom-2 left-1/2 -translate-x-1/2 whitespace-nowrap rounded bg-sky-950 px-2 py-1 text-xs font-semibold text-white; }
</style>
