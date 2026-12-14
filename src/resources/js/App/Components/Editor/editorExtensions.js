import { Mark } from '@tiptap/core';
import Image from '@tiptap/extension-image';
import { VueNodeViewRenderer } from '@tiptap/vue-3';
import { NodeSelection, Plugin } from '@tiptap/pm/state';
import { closeHistory } from '@tiptap/pm/history';
import { dropPoint } from '@tiptap/pm/transform';
import Table from '@tiptap/extension-table';
import TableCell from '@tiptap/extension-table-cell';
import TableHeader from '@tiptap/extension-table-header';
import PostImageView from './PostImageView.vue';
import PostSpoilerView from './PostSpoilerView.vue';
import { Spoiler } from './postSpoiler';
import { imageTyping, placeCaretAfterImage } from './imageCaret';

export const PostSpoiler = Spoiler.extend({
  addNodeView() {
    return VueNodeViewRenderer(PostSpoilerView);
  },
});

export function isWebImage(value, base) {
  if (!value?.trim()) return false;
  try {
    return ['https:', 'http:'].includes(new URL(value, base).protocol);
  } catch {
    return false;
  }
}

// Keep the image in document flow. A horizontal drop on its own row only changes alignment.
function moveImage(view, event, slice, moved) {
  const { selection, doc } = view.state;
  if (!moved || !(selection instanceof NodeSelection) || selection.node.type.name !== 'image'
    || slice.content.childCount !== 1 || !selection.node.eq(slice.content.firstChild)) return false;

  const row = view.nodeDOM(selection.from)?.getBoundingClientRect();
  const coords = view.posAtCoords({ left: event.clientX, top: event.clientY });
  if (!row || !coords) return false;
  const sameRow = event.clientY >= row.top && event.clientY <= row.bottom
    && event.clientX >= row.left && event.clientX <= row.right;
  const target = sameRow ? selection.from : dropPoint(doc, coords.pos, slice);
  if (target == null) return false;
  const parent = view.domAtPos(target).node;
  const container = sameRow ? row : (parent.nodeType === 1 ? parent : parent.parentElement).getBoundingClientRect();
  const fraction = (event.clientX - container.left) / Math.max(1, container.width);
  const align = fraction < 1 / 3 ? 'left' : fraction > 2 / 3 ? 'right' : 'center';
  const attrs = { ...selection.node.attrs, align };
  const tr = closeHistory(view.state.tr);
  let pos = selection.from;
  if (target === selection.from || target === selection.to) {
    tr.setNodeMarkup(pos, undefined, attrs);
  } else {
    tr.deleteSelection();
    pos = tr.mapping.map(target);
    const dest = tr.doc.resolve(pos);
    if (!dest.parent.canReplaceWith(dest.index(), dest.index(), selection.node.type)) return false;
    tr.insert(pos, selection.node.type.create(attrs));
  }
  tr.setSelection(NodeSelection.create(tr.doc, pos));
  view.dispatch(tr.setMeta('uiEvent', 'drop').scrollIntoView());
  view.focus();
  return true;
}

export const PostImage = Image.extend({
  addCommands() {
    return {
      ...this.parent(),
      continueAfterImage: () => ({ tr }) => tr.selection.$from.parent.isTextblock || placeCaretAfterImage(tr),
    };
  },
  addNodeView() {
    return VueNodeViewRenderer(PostImageView);
  },
  addProseMirrorPlugins() {
    return [imageTyping, new Plugin({ props: { handleDrop: moveImage } })];
  },
  parseHTML() {
    return [{ tag: 'img[src]', getAttrs: el => isWebImage(el.getAttribute('src'), el.baseURI) ? {} : false }];
  },
  addInputRules() {
    return [];
  },
  addAttributes() {
    return {
      ...this.parent(),
      width: {
        default: null,
        parseHTML: el => {
          const width = el.style.width || el.getAttribute('width') || '';
          if (/^\d{1,4}(px)?$/.test(width)) return parseInt(width, 10) + 'px';
          return /^\d{1,2}%$|^100%$/.test(width) ? width : null;
        },
        renderHTML: ({ width }) => width ? { style: 'width: ' + width } : {},
      },
      align: {
        default: 'left',
        parseHTML: el => el.style.marginLeft === 'auto' ? (el.style.marginRight === 'auto' ? 'center' : 'right') : 'left',
        renderHTML: ({ align }) => ({
          style: 'margin-left: ' + (align === 'left' ? '0' : 'auto') + '; margin-right: ' + (align === 'right' ? '0' : 'auto'),
        }),
      },
    };
  },
}).configure({ HTMLAttributes: { class: 'content-image', referrerpolicy: 'no-referrer' } });

export const PostLink = Mark.create({
  name: 'link',
  inclusive: false,
  addAttributes() { return { href: { default: null }, title: { default: null } }; },
  parseHTML() {
    return [{ tag: 'a[href]', getAttrs: el => {
      try {
        return ['http:', 'https:', 'mailto:'].includes(new URL(el.getAttribute('href'), el.baseURI).protocol) ? {} : false;
      } catch {
        return false;
      }
    } }];
  },
  renderHTML({ HTMLAttributes }) { return ['a', HTMLAttributes, 0]; },
});

export const tableClasses = ['w-full', 'table-border'];
export const PostTable = Table.extend({
  addAttributes() {
    return {
      class: {
        default: null,
        parseHTML: el => tableClasses.filter(name => el.classList.contains(name)).join(' ') || null,
      },
    };
  },
});

function boundedTableCell(extension) {
  return extension.extend({
    addAttributes() {
      const attributes = this.parent();
      for (const name of ['colspan', 'rowspan']) {
        attributes[name] = {
          default: 1,
          parseHTML: el => {
            const count = Number(el.getAttribute(name));
            return Number.isInteger(count) && count >= 1 && count <= 100 ? count : 1;
          },
        };
      }
      return attributes;
    },
  });
}
export const PostTableCell = boundedTableCell(TableCell);
export const PostTableHeader = boundedTableCell(TableHeader);
