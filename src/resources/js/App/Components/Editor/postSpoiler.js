import { Node } from '@tiptap/core';
import { Selection } from '@tiptap/pm/state';

export const DEFAULT_SPOILER_LABEL = 'Показать разгадку';

export const Spoiler = Node.create({
  name: 'spoiler',
  group: 'block',
  content: 'block+',
  defining: true,
  isolating: true,

  addAttributes() {
    return {
      label: {
        default: DEFAULT_SPOILER_LABEL,
        parseHTML: element => element.querySelector(':scope > summary')?.textContent.trim() || DEFAULT_SPOILER_LABEL,
      },
    };
  },

  parseHTML() {
    return [{ tag: 'details' }, { tag: 'details > summary', ignore: true }];
  },

  renderHTML({ node }) {
    const dom = document.createElement('details');
    const summary = document.createElement('summary');
    summary.textContent = node.attrs.label.trim() || DEFAULT_SPOILER_LABEL;
    dom.append(summary);
    return { dom, contentDOM: dom };
  },
});

export function insertSpoiler(tr) {
  const { selection, doc } = tr;
  const { $from, $to, empty } = selection;
  const { paragraph, spoiler } = doc.type.schema.nodes;
  let content = paragraph.create();
  if (!empty) {
    // Keep marks and partial paragraphs without hiding the rest of the line.
    content = $from.sameParent($to) && $from.parent.isTextblock
      ? $from.parent.cut($from.parentOffset, $to.parentOffset)
      : selection.content().content;
  }
  const block = spoiler.create(null, content);
  if (!spoiler.validContent(block.content)) return false;
  tr.replaceSelectionWith(block, false);
  // The default selection can land in the paragraph following the inserted block.
  tr.doc.descendants((node, pos) => {
    if (node !== block) return true;
    tr.setSelection(Selection.near(tr.doc.resolve(pos + node.nodeSize - 1), -1));
    return false;
  });
  return true;
}

export function unwrapSpoiler(tr, pos) {
  const block = tr.doc.nodeAt(pos);
  if (block?.type !== tr.doc.type.schema.nodes.spoiler) return false;
  tr.replaceWith(pos, pos + block.nodeSize, block.content);
  tr.setSelection(Selection.near(tr.doc.resolve(pos + block.content.size), -1));
  return true;
}
