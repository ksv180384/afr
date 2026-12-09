import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { ruleDraft, packRule } from '../../resources/js/Admin/Pages/Grammar/Components/exerciseDraft.js';

test('opening and saving all imported exercises preserves every player field and the order', () => {
  for (let topic = 1; topic <= 15; topic++) {
    const bank = JSON.parse(readFileSync(new URL(`../../resources/grammar/${topic}.json`, import.meta.url)));
    assert.deepEqual(bank.map(ruleDraft).map(packRule), bank);
  }
});

test('changing the exercise format publishes only fields used by that format', () => {
  const draft = ruleDraft({ instruction: 'Соберите фразу.', explanation: 'Порядок слов.',
    examples: [{ prompt: '?', pieces: ['Qui', 'parle ?'], answer: 'Qui parle ?' }] });
  draft.examples[0].pieces = 'Où\n habite Paul ?';
  assert.equal(packRule(draft).examples[0].answer, 'Où habite Paul ?');
  draft.kind = 'choice';
  draft.choices = 'Qui\n Où';
  draft.examples[0].answer = 'Qui';
  assert.deepEqual(packRule(draft).examples, [{ prompt: '?', answer: 'Qui' }]);
  assert.deepEqual(packRule(draft).choices, ['Qui', 'Où']);
});
