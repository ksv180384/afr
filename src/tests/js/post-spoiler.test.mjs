import test from 'node:test';
import assert from 'node:assert/strict';
import { getSchema } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { EditorState, TextSelection } from '@tiptap/pm/state';
import { history, undo } from '@tiptap/pm/history';
import { Spoiler, insertSpoiler, unwrapSpoiler } from '../../resources/js/App/Components/Editor/postSpoiler.js';

const schema = getSchema([StarterKit, Spoiler]);
const paragraph = text => schema.node('paragraph', null, text ? schema.text(text) : []);
const doc = (...nodes) => schema.node('doc', null, nodes);
const spoiler = (...nodes) => schema.node('spoiler', null, nodes);

function select(document, from, to = from) {
  return EditorState.create({
    doc: document,
    selection: TextSelection.create(document, from, to),
    plugins: [history()],
  });
}

test('a new disclosure captures typing inside the block, even before existing text', () => {
  const tr = select(doc(paragraph('AB')), 2).tr;
  assert.ok(insertSpoiler(tr));
  assert.equal(tr.doc.child(1).attrs.label, 'Показать разгадку');
  tr.insertText('Кот');
  assert.ok(tr.doc.eq(doc(paragraph('A'), spoiler(paragraph('Кот')), paragraph('B'))));
});

test('hiding part of a line preserves its marks, and undo restores the exact line', () => {
  const answer = schema.text('chat', [schema.mark('bold')]);
  const line = schema.node('paragraph', null, [schema.text('Un '), answer, schema.text(' !')]);
  const initial = select(doc(line), 4, 8);
  const tr = initial.tr;
  insertSpoiler(tr);
  const hidden = initial.apply(tr);
  assert.ok(hidden.doc.eq(doc(paragraph('Un '), spoiler(schema.node('paragraph', null, answer)), paragraph(' !'))));
  assert.ok(undo(hidden, transaction => assert.ok(transaction.doc.eq(initial.doc))));
});

test('a disclosure can be removed without losing paragraphs or changing the next answer', () => {
  const next = spoiler(paragraph('Autre réponse'));
  const tr = select(doc(paragraph('Un chat'), paragraph('Кот'), next), 1, 13).tr;
  insertSpoiler(tr);
  assert.ok(tr.doc.eq(doc(spoiler(paragraph('Un chat'), paragraph('Кот')), next)));
  assert.ok(unwrapSpoiler(tr, 0));
  assert.ok(tr.doc.eq(doc(paragraph('Un chat'), paragraph('Кот'), next)));
});

test('an empty block in a quote keeps the cursor inside the hidden text', () => {
  const quote = child => schema.node('blockquote', null, child);
  const tr = select(doc(quote(paragraph('')), paragraph('Suite')), 2).tr;
  insertSpoiler(tr);
  tr.insertText('Voilà');
  assert.ok(tr.doc.eq(doc(quote(spoiler(paragraph('Voilà'))), paragraph('Suite'))));
});
