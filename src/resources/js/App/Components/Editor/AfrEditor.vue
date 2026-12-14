<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { closeHistory } from '@tiptap/pm/history';
import { Back, Right, List, Picture, ArrowDown, Grid, Hide } from '@element-plus/icons-vue';
import StarterKit from '@tiptap/starter-kit';
import Color from '@tiptap/extension-color';
import Highlight from '@tiptap/extension-highlight';
import Placeholder from '@tiptap/extension-placeholder';
import TableRow from '@tiptap/extension-table-row';
import TextAlign from '@tiptap/extension-text-align';
import TextStyle from '@tiptap/extension-text-style';
import Underline from '@tiptap/extension-underline';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrInput from '@/App/Components/Form/AfrInput.vue';
import AfrInputErrorMessage from '@/App/Components/Form/AfrInputErrorMessage.vue';
import AfrSelect from '@/App/Components/Form/Select/AfrSelect.vue';
import AfrOption from '@/App/Components/Form/Select/AfrOption.vue';
import { FontSize } from './FontSize';
import { isWebImage, PostImage, PostLink, PostSpoiler, PostTable, PostTableCell, PostTableHeader, tableClasses } from './editorExtensions';
import { insertSpoiler } from './postSpoiler';

const props = defineProps({
  labelledBy: { type: String, required: true },
  readOnly: Boolean,
  errorId: { type: String, default: null },
});
const model = defineModel({ type: String, default: '' });
const toolbar = ref(null);
const expanded = ref(false);
const imageOpen = ref(false);
const imageUrl = ref('');
const imageAlt = ref('');
const imageError = ref('');
const editingImage = ref(false);
let focusAfterImageSave = false;
const previewUrl = ref('');
const previewFailed = ref(false);
const validImageUrl = computed(() => {
  const url = imageUrl.value.trim();
  if (editingImage.value && url === editor.value?.getAttributes('image').src && isWebImage(url, document.baseURI)) return url;
  return /^https?:\/\//i.test(url) && isWebImage(url) ? url : '';
});
watch([imageOpen, validImageUrl], ([open, url], _, onCleanup) => {
  previewUrl.value = '';
  previewFailed.value = false;
  imageError.value = '';
  if (open && url) {
    const timer = setTimeout(() => { previewUrl.value = url; }, 300);
    onCleanup(() => clearTimeout(timer));
  }
});
const focus = () => editor.value?.commands.focus();
defineExpose({ focus, getText: () => editor.value?.getText() ?? '' });

function editorAttributes() {
  const attrs = {
    role: 'textbox', 'aria-multiline': 'true', 'aria-labelledby': props.labelledBy,
    'aria-readonly': String(props.readOnly), 'aria-invalid': String(!!props.errorId),
  };
  if (props.errorId) attrs['aria-describedby'] = props.errorId;
  return attrs;
}

const editor = useEditor({
  content: model.value,
  editable: !props.readOnly,
  editorProps: { attributes: editorAttributes() },
  extensions: [
    StarterKit.configure({ dropcursor: { color: '#0284c7', width: 3 } }), Underline, Highlight, TextStyle, Color, FontSize,
    PostTable, TableRow, PostTableHeader, PostTableCell, PostImage, PostLink, PostSpoiler,
    TextAlign.configure({ types: ['heading', 'paragraph'] }),
    Placeholder.configure({ placeholder: 'Начните писать здесь…' }),
  ],
  onSelectionUpdate({ editor, transaction }) {
    if (transaction.docChanged || !editor.isFocused || !editor.state.selection.empty) return;
    nextTick(() => {
      if (!toolbar.value) return;
      const top = editor.view.coordsAtPos(editor.state.selection.head).top;
      const edge = toolbar.value.getBoundingClientRect().bottom;
      if (top < edge) window.scrollBy(0, top - edge - 8);
    });
  },
  onUpdate: ({ editor }) => { model.value = editor.getHTML(); },
});

watch(model, html => {
  if (editor.value && html !== editor.value.getHTML()) editor.value.commands.setContent(html, false);
});
watch(() => [props.readOnly, props.errorId, props.labelledBy], () => {
  editor.value?.setEditable(!props.readOnly, false);
  editor.value?.setOptions({ editorProps: { attributes: editorAttributes() } });
});

const colorPresets = [
  { value: '#16a34a', label: 'Зелёный текст' }, { value: '#ea580c', label: 'Оранжевый текст' },
];
const marks = [
  { name: 'bold', label: 'Полужирный', glyph: 'B', command: 'toggleBold' },
  { name: 'italic', label: 'Курсив', glyph: 'I', command: 'toggleItalic' },
];
const tableAction = ref('');
async function applyTableAction(action) {
  run(action);
  await nextTick();
  tableAction.value = '';
}
const extraMarks = [
  { name: 'underline', label: 'Подчёркивание', glyph: 'U', command: 'toggleUnderline' },
  { name: 'strike', label: 'Зачёркивание', glyph: 'S', command: 'toggleStrike' },
];
const alignments = [
  { value: 'left', label: 'По левому краю' }, { value: 'center', label: 'По центру' }, { value: 'right', label: 'По правому краю' },
];
const tableActions = [
  ['addColumnBefore', 'Добавить столбец слева'], ['addColumnAfter', 'Добавить столбец справа'], ['deleteColumn', 'Удалить столбец'],
  ['addRowBefore', 'Добавить строку выше'], ['addRowAfter', 'Добавить строку ниже'], ['deleteRow', 'Удалить строку'],
  ['mergeCells', 'Объединить ячейки'], ['splitCell', 'Разделить ячейку'],
  ['toggleHeaderColumn', 'Переключить заголовки столбца'], ['toggleHeaderRow', 'Переключить заголовки строки'],
  ['toggleHeaderCell', 'Переключить заголовок ячейки'], ['deleteTable', 'Удалить таблицу'],
];

function run(command, ...args) {
  editor.value.chain().focus()[command](...args).run();
}
function hideText() {
  editor.value.chain().focus().command(({ tr }) => insertSpoiler(closeHistory(tr))).scrollIntoView().run();
}
function toggleTableClass(name) {
  const current = (editor.value.getAttributes('table').class || '').split(' ');
  const classes = tableClasses.filter(item => item === name ? !current.includes(item) : current.includes(item));
  run('updateAttributes', 'table', { class: classes.join(' ') });
}
function openImage(edit = false) {
  editingImage.value = edit;
  const attrs = edit ? editor.value.getAttributes('image') : {};
  imageUrl.value = attrs.src || '';
  imageAlt.value = attrs.alt || '';
  imageError.value = '';
  imageOpen.value = true;
}
function saveImage() {
  const src = validImageUrl.value;
  if (!src) {
    imageError.value = 'Введите полный адрес изображения, начинающийся с https:// или http://.';
    return;
  }
  const attrs = { src, alt: imageAlt.value.trim() };
  const chain = editor.value.chain();
  if (editingImage.value) chain.updateAttributes('image', attrs);
  else chain.setImage(attrs);
  chain.continueAfterImage().run();
  focusAfterImageSave = true;
  imageOpen.value = false;
}

function onImageDialogClosed() {
  if (!focusAfterImageSave) return;
  focusAfterImageSave = false;
  if (editor.value && !editor.value.isDestroyed) {
    const { view } = editor.value;
    view.focus();
    view.dispatch(closeHistory(view.state.tr).scrollIntoView());
  }
}
</script>

<template>
  <div class="editor-frame" :class="{ 'has-error': errorId }">
    <div v-if="editor && !readOnly" ref="toolbar" class="editor-toolbar">
      <div class="tool-row" role="group" aria-label="Форматирование текста">
        <div class="tool-group">
          <button type="button" title="Подзаголовок" aria-label="Подзаголовок" :aria-pressed="editor.isActive('heading', { level: 3 })"
            @click="run('toggleHeading', { level: 3 })"><strong>H</strong></button>
          <button v-for="mark in marks" :key="mark.name" type="button" :title="mark.label" :aria-label="mark.label"
            :aria-pressed="editor.isActive(mark.name)" @click="run(mark.command)">
            <span :class="mark.name">{{ mark.glyph }}</span>
          </button>
        </div>
        <div class="tool-group">
          <button type="button" title="Маркированный список" aria-label="Маркированный список" :aria-pressed="editor.isActive('bulletList')" @click="run('toggleBulletList')"><List /></button>
          <button type="button" title="Нумерованный список" aria-label="Нумерованный список" :aria-pressed="editor.isActive('orderedList')" @click="run('toggleOrderedList')"><strong>1.</strong></button>
          <button type="button" title="Цитата" aria-label="Цитата" :aria-pressed="editor.isActive('blockquote')" @click="run('toggleBlockquote')"><span class="quote">“</span></button>
        </div>
        <button type="button" title="Вставить изображение" aria-label="Вставить изображение" aria-haspopup="dialog" @click="openImage()"><Picture /></button>
        <button type="button" class="wide-tool spoiler-tool" title="Скрыть выделенный текст или вставить скрытый блок"
          :disabled="editor.isActive('spoiler')" @click="hideText">
          <Hide aria-hidden="true" class="hidden sm:block" /> Скрытый текст
        </button>
        <button type="button" class="wide-tool" :aria-expanded="expanded" aria-label="Дополнительные инструменты" @click="expanded = !expanded">Ещё <ArrowDown :class="{ 'rotate-180': expanded }" /></button>
        <div class="tool-group history-tools">
          <button type="button" title="Отменить" aria-label="Отменить" :disabled="!editor.can().undo()" @click="run('undo')"><Back /></button>
          <button type="button" title="Повторить" aria-label="Повторить" :disabled="!editor.can().redo()" @click="run('redo')"><Right /></button>
        </div>
      </div>

      <div v-if="expanded" class="tool-row extra-tools" role="group" aria-label="Дополнительные инструменты">
        <afr-select native aria-label="Размер шрифта" :model-value="parseInt(editor.getAttributes('textStyle').fontSize) || 16"
          @change="value => run('setFontSize', value + 'px')">
          <afr-option v-for="size in [13,14,15,16,17,18,19,20,22,24,26]" :key="size" :value="size" :label="size + ' px'" />
        </afr-select>
        <label class="color-tool" title="Цвет текста">Цвет
          <input type="color" aria-label="Цвет текста" :value="editor.getAttributes('textStyle').color || '#1f2937'" @input="run('setColor', $event.target.value)" />
        </label>
        <button v-for="preset in colorPresets" :key="preset.value" type="button" :aria-label="preset.label" :title="preset.label"
          :aria-pressed="editor.isActive('textStyle', { color: preset.value })" @click="run('setColor', preset.value)">
          <span class="h-4 w-4 rounded-full" :style="{ backgroundColor: preset.value }" />
        </button>
        <button v-for="mark in extraMarks" :key="mark.name" type="button" :title="mark.label" :aria-label="mark.label"
          :aria-pressed="editor.isActive(mark.name)" @click="run(mark.command)"><span :class="mark.name">{{ mark.glyph }}</span></button>
        <button type="button" class="wide-tool" title="Выделить маркером" aria-label="Выделить маркером"
          :aria-pressed="editor.isActive('highlight')" @click="run('toggleHighlight')">
          <span class="marker-sample" aria-hidden="true">Аа</span> Маркер
        </button>
        <afr-select native aria-label="Выравнивание текста" :model-value="editor.getAttributes('paragraph').textAlign || editor.getAttributes('heading').textAlign || 'left'"
          @change="value => run('setTextAlign', value)">
          <afr-option v-for="align in alignments" :key="align.value" v-bind="align" />
        </afr-select>
        <button type="button" class="wide-tool" @click="run('insertTable', { rows: 3, cols: 3, withHeaderRow: true })"><Grid /> Таблица</button>
        <button type="button" class="wide-tool" @click="run('setHorizontalRule')">Разделитель</button>
        <button type="button" class="wide-tool" @click="run('setHardBreak')">Перенос строки</button>
        <button type="button" class="wide-tool" @click="editor.chain().focus().unsetAllMarks().clearNodes().run()">Сбросить формат</button>
      </div>
      <div v-if="editor.isActive('table')" class="tool-row extra-tools" role="group" aria-label="Таблица">
        <afr-select native aria-label="Действия с таблицей" v-model="tableAction" @change="applyTableAction">
          <afr-option label="Действия с таблицей" value="" disabled />
          <afr-option v-for="[command, label] in tableActions" :key="command" :value="command" :label="label" :disabled="!editor.can()[command]()" />
        </afr-select>
        <button type="button" class="wide-tool" :aria-pressed="(editor.getAttributes('table').class || '').includes('w-full')" @click="toggleTableClass('w-full')">Во всю ширину</button>
        <button type="button" class="wide-tool" :aria-pressed="(editor.getAttributes('table').class || '').includes('table-border')" @click="toggleTableClass('table-border')">Границы</button>
      </div>
      <div v-if="editor.isActive('image')" class="tool-row image-tools" role="group" aria-label="Изображение">
        <button type="button" class="wide-tool" aria-haspopup="dialog" @click="openImage(true)"><Picture /> Изменить</button>
        <afr-select native aria-label="Ширина изображения" :model-value="editor.getAttributes('image').width || ''"
          @change="width => run('updateAttributes', 'image', { width: width || null })">
          <afr-option label="Исходный размер" value="" />
          <afr-option v-if="editor.getAttributes('image').width?.endsWith('px')" :value="editor.getAttributes('image').width" :label="editor.getAttributes('image').width" />
          <afr-option v-for="width in ['25%', '50%', '75%', '100%']" :key="width" :value="width" :label="width + ' ширины'" />
        </afr-select>
        <afr-select native aria-label="Выравнивание изображения" :model-value="editor.getAttributes('image').align"
          @change="align => run('updateAttributes', 'image', { align })">
          <afr-option v-for="align in alignments" :key="align.value" v-bind="align" />
        </afr-select>
        <p class="image-tip">Тяните за край, чтобы изменить размер, или за саму картинку, чтобы переместить её.</p>
      </div>
    </div>

    <editor-content :editor="editor" class="writing-area" />

    <afr-dialog v-model="imageOpen" width="31rem" @closed="onImageDialogClosed">
      <template #header>{{ editingImage ? 'Изменить изображение' : 'Вставить изображение' }}</template>
      <form class="space-y-4" novalidate @submit.prevent="saveImage">
        <div>
          <afr-input id="post-image-url" v-model="imageUrl" label="Адрес изображения" placeholder="https://…" native-type="url"
            autofocus :aria-invalid="!!imageError" :aria-describedby="imageError ? 'image-error' : undefined" />
          <afr-input-error-message v-if="imageError" id="image-error" role="alert">{{ imageError }}</afr-input-error-message>
        </div>
        <div v-if="previewUrl" class="image-preview">
          <img v-if="!previewFailed" :key="previewUrl" :src="previewUrl" :alt="imageAlt || 'Предпросмотр изображения'"
            referrerpolicy="no-referrer" @error="previewFailed = true" />
          <span v-else role="status">Не удалось загрузить предпросмотр. Проверьте ссылку.</span>
        </div>
        <afr-input id="post-image-alt" v-model="imageAlt" label="Описание для читателей (необязательно)" maxlength="255" />
        <div class="flex justify-end gap-2">
          <afr-button @click="imageOpen = false">Отмена</afr-button>
          <afr-button native-type="submit" type="success">{{ editingImage ? 'Сохранить' : 'Вставить' }}</afr-button>
        </div>
      </form>
    </afr-dialog>
  </div>
</template>

<style scoped>
.editor-frame { @apply isolate min-w-0 rounded-lg border border-slate-300 bg-white; }
.editor-frame:focus-within { @apply border-sky-500 ring-2 ring-sky-100; }
.editor-frame.has-error { @apply border-red-500; }
.editor-toolbar { @apply sticky top-14 z-10 max-h-[50dvh] overflow-y-auto rounded-t-lg bg-slate-50; }
.tool-row { @apply flex flex-wrap items-center gap-1 border-b border-slate-200 px-2 py-1.5 text-slate-700; }
.tool-group { @apply flex items-center gap-0.5 border-r border-slate-200 pr-1; }
.history-tools { @apply ml-auto border-0 p-0; }
.tool-row button { @apply inline-flex h-9 min-w-9 items-center justify-center gap-1 rounded-md px-1.5 hover:bg-sky-100 focus-visible:outline-sky-700; }
.tool-row button[aria-pressed="true"] { @apply bg-sky-200 text-sky-950; }
.tool-row button:disabled { @apply cursor-default bg-transparent text-slate-400; }
.tool-row button svg { @apply h-4 w-4; }
.tool-row button.wide-tool, .color-tool { @apply px-2 text-sm; }
.tool-row button.spoiler-tool { @apply px-1 sm:px-2; }
@media (max-width: 359px) {
  .tool-row button[aria-expanded] { @apply px-1; }
  .tool-row button[aria-expanded] svg { @apply hidden; }
}
.extra-tools :deep(select) { @apply min-h-9 text-sm; }
.color-tool { @apply inline-flex min-h-9 items-center gap-1; }
.color-tool input { @apply h-7 w-9 cursor-pointer rounded-md border border-slate-300 bg-white p-0.5; }
.color-tool input::-webkit-color-swatch-wrapper { padding: 0; }
.color-tool input::-webkit-color-swatch { border: 0; border-radius: 3px; }
.color-tool input::-moz-color-swatch { border: 0; border-radius: 3px; }
.bold { font-weight: 800; }
.italic { font: italic 700 1.15rem Georgia, serif; }
.strike { text-decoration: line-through; }
.marker-sample { @apply inline-flex h-6 min-w-8 items-center justify-center rounded border border-amber-300 bg-yellow-200 px-1 text-sm font-semibold text-amber-950; }
.image-tools :deep(select) { @apply min-h-9 text-sm; }
.image-tip { @apply w-full px-1 py-0.5 text-xs leading-relaxed text-slate-600; }
.image-preview { @apply grid min-h-20 place-items-center rounded-lg border border-sky-100 bg-slate-50 p-3 text-center text-sm text-slate-600; }
.image-preview img { @apply max-h-44 max-w-full rounded object-contain; }
.quote { font: bold 1.7rem Georgia, serif; line-height: 1; transform: translateY(.18em); }
.writing-area { @apply min-w-0 overflow-x-auto; }
:deep(.tiptap) { @apply min-h-64 px-4 py-3 leading-relaxed outline-none sm:min-h-80 sm:px-5; overflow-wrap: anywhere; }
:deep(.tiptap p.is-editor-empty:first-child::before) { content: attr(data-placeholder); @apply pointer-events-none float-left h-0 text-slate-500; }
:deep(.tiptap img) { @apply block h-auto max-w-full; }
:deep(.post-image-node.ProseMirror-selectednode) { outline: none; }
:deep(.tiptap td), :deep(.tiptap th) { @apply min-w-10 border border-dashed border-slate-300 px-2 py-1; }
:deep(.tiptap th) { @apply bg-slate-100; }
:deep(.tiptap .selectedCell) { @apply bg-sky-100; }
@media (pointer: coarse) {
  .tool-row button, .color-tool, .tool-row :deep(select) { @apply min-h-11; }
  .tool-row button { @apply min-w-11; }
}
</style>
