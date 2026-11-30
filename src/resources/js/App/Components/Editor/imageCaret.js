import { NodeSelection, Plugin, TextSelection } from '@tiptap/pm/state';

export function placeCaretAfterImage(tr) {
  const { selection } = tr;
  if (!(selection instanceof NodeSelection) || selection.node.type.name !== 'image') return false;

  const { $to, to } = selection;
  if (!$to.nodeAfter?.isTextblock) {
    const paragraph = tr.doc.type.schema.nodes.paragraph;
    if (!$to.parent.canReplaceWith($to.index(), $to.index(), paragraph)) return false;
    tr.insert(to, paragraph.create());
  }
  tr.setSelection(TextSelection.create(tr.doc, to + 1));
  return true;
}

function typeAfterImage(view, text) {
  const tr = view.state.tr;
  if (!view.editable || !placeCaretAfterImage(tr)) return false;
  view.dispatch(tr.insertText(text).scrollIntoView());
  return true;
}

export const imageTyping = new Plugin({
  props: {
    handleTextInput: (view, from, to, text) => typeAfterImage(view, text),
    handlePaste(view, event, slice) {
      if (view.editable && view.state.selection instanceof NodeSelection && slice.content.textBetween(0, slice.content.size)) {
        const tr = view.state.tr;
        if (placeCaretAfterImage(tr)) view.dispatch(tr);
      }
      return false;
    },
    handleDOMEvents: {
      beforeinput(view, event) {
        if (event.inputType === 'insertText' && event.cancelable && event.data && typeAfterImage(view, event.data)) {
          event.preventDefault();
          return true;
        }
        return false;
      },
      compositionstart(view) {
        const tr = view.state.tr;
        if (view.editable && placeCaretAfterImage(tr)) view.dispatch(tr);
        return false;
      },
    },
  },
  appendTransaction(transactions, oldState, state) {
    if (transactions.some(tr => tr.docChanged && tr.getMeta('uiEvent') === 'paste')) {
      const tr = state.tr;
      if (placeCaretAfterImage(tr)) return tr.scrollIntoView();
    }
    return null;
  },
});
