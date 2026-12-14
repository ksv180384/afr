<script setup>
import { Hide } from '@element-plus/icons-vue';
import { NodeViewContent, NodeViewWrapper, nodeViewProps } from '@tiptap/vue-3';
import { closeHistory } from '@tiptap/pm/history';
import AfrInput from '@/App/Components/Form/AfrInput.vue';
import { DEFAULT_SPOILER_LABEL, unwrapSpoiler } from './postSpoiler';

const props = defineProps(nodeViewProps);

function showText() {
  const pos = props.getPos();
  props.editor.chain().focus().command(({ tr }) => unwrapSpoiler(closeHistory(tr), pos)).scrollIntoView().run();
}

function continuePost() {
  const pos = props.getPos() + props.node.nodeSize;
  const { editor } = props;
  if (editor.state.doc.resolve(pos).nodeAfter?.isTextblock) {
    editor.commands.focus(pos + 1);
  } else {
    editor.chain().focus().insertContentAt(pos, { type: 'paragraph' }).run();
  }
}
</script>

<template>
  <node-view-wrapper :as="editor.isEditable ? 'div' : 'details'" class="post-spoiler">
    <div v-if="editor.isEditable" contenteditable="false" class="spoiler-settings">
      <div class="flex flex-wrap items-center justify-between gap-x-3">
        <span class="inline-flex items-center gap-1.5 font-semibold">
          <Hide class="size-4" aria-hidden="true" /> Скрытый текст
        </span>
        <button type="button" class="spoiler-action" @click="showText">Убрать скрытие</button>
      </div>
      <label class="flex flex-wrap items-center gap-x-3 gap-y-1">
        Подпись кнопки
        <afr-input class="min-w-0 flex-1 basis-44 bg-white" size="small"
          :model-value="node.attrs.label" :placeholder="DEFAULT_SPOILER_LABEL"
          @update:model-value="label => updateAttributes({ label })"
          @keydown.enter.prevent="editor.commands.focus(getPos() + 2)" />
      </label>
    </div>
    <summary v-else>{{ node.attrs.label || DEFAULT_SPOILER_LABEL }}</summary>
    <node-view-content class="spoiler-body"
      :class="{ 'is-blank': editor.isEditable && node.childCount === 1 && node.firstChild.isTextblock && !node.firstChild.content.size }" />
    <div v-if="editor.isEditable" contenteditable="false" class="px-3 text-right">
      <button type="button" class="spoiler-action" @click="continuePost">Продолжить после блока ↓</button>
    </div>
  </node-view-wrapper>
</template>

<style scoped>
.post-spoiler { @apply my-2 min-w-0 rounded-lg border border-sky-200 bg-white; }
.spoiler-settings { @apply grid gap-1.5 rounded-t-lg border-b border-sky-100 bg-sky-50 px-3 pb-3 pt-1.5 text-sm text-sky-950; }
.spoiler-action { @apply min-h-9 rounded text-sm font-medium text-sky-800 hover:underline focus-visible:outline-sky-700; }
.spoiler-body { @apply min-h-11 px-3 py-1; }
.spoiler-body.is-blank :deep(> p:first-child::before) {
  content: 'Введите скрытый текст…';
  @apply pointer-events-none float-left h-0 text-slate-500;
}
@media (pointer: coarse) {
  .spoiler-action { @apply min-h-11; }
}
</style>
