import test from 'node:test';
import assert from 'node:assert/strict';
import { Schema } from '@tiptap/pm/model';
import { EditorState, NodeSelection, TextSelection } from '@tiptap/pm/state';
import { imageTyping, placeCaretAfterImage } from '../../resources/js/App/Components/Editor/imageCaret.js';

const schema = new Schema({ nodes: {
  doc: { content: 'block+' },
  paragraph: { group: 'block', content: 'text*' },
  image: { group: 'block', attrs: { src: {} } },
  text: {},
} });
const image = schema.node('image', { src: '/paris.jpg' });
const paragraph = text => schema.node('paragraph', null, text ? [schema.text(text)] : []);

function selectedImage(...following) {
  const doc = schema.node('doc', null, [image, ...following]);
  return EditorState.create({ doc, selection: NodeSelection.create(doc, 0), plugins: [imageTyping] });
}

test('the first image gets a text cursor on the line below it', () => {
  const tr = selectedImage().tr;
  assert.equal(placeCaretAfterImage(tr), true);
  assert.ok(tr.selection instanceof TextSelection);
  tr.insertText('Bonjour');
  assert.ok(tr.doc.eq(schema.node('doc', null, [image, paragraph('Bonjour')])));
});

test('typing with the image selected reuses the following paragraph and preserves its text', () => {
  let state = selectedImage(paragraph('Paris'));
  const view = { editable: true, get state() { return state; }, dispatch(tr) { state = state.apply(tr); } };
  assert.equal(imageTyping.props.handleTextInput(view, 0, 1, 'Bonjour '), true);
  assert.ok(state.doc.eq(schema.node('doc', null, [image, paragraph('Bonjour Paris')])));
  assert.equal(imageTyping.props.handleTextInput(view, 2, 2, 'A'), false);
});

test('pasting an image into an empty post also leaves the cursor ready for typing', () => {
  const initial = EditorState.create({ schema, plugins: [imageTyping] });
  const paste = initial.tr.replaceWith(0, initial.doc.content.size, image);
  paste.setSelection(NodeSelection.create(paste.doc, 0)).setMeta('uiEvent', 'paste');
  const state = initial.apply(paste);
  assert.ok(state.selection instanceof TextSelection);
  assert.ok(state.tr.insertText('Paris').doc.eq(schema.node('doc', null, [image, paragraph('Paris')])));
});
