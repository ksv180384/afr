import test from 'node:test';
import assert from 'node:assert/strict';
import { effectScope } from 'vue';
import { guestWordPreview, listeningQuestions } from '../../resources/js/App/Learning/wordTraining.js';
import { useWordRounds } from '../../resources/js/App/Learning/useWordRounds.js';

const vocabulary = Object.fromEntries(Object.entries({ maison: 'дом', ville: 'город', rue: 'улица', pont: 'мост' })
  .map(([fr, ru]) => [fr, { id: fr, snapshot: { fr, ru: [ru] } }]));

test('guest preview uses up to seven local words and respects the saved source', () => {
  const manyWords = Object.fromEntries(Array.from({ length: 14 }, (_, i) =>
    ['mot' + i, { id: 'mot' + i, snapshot: { fr: 'mot' + i, ru: ['слово' + i] }, is_difficult: i === 12 }]));
  const state = { guest_id: 'guest', vocabulary: manyWords };
  const preview = guestWordPreview(state);
  assert.equal(preview.source, 'personal');
  assert.equal(preview.words.length, 7);
  assert.equal(new Set(preview.words.map(word => word.id)).size, 7);
  assert.equal(guestWordPreview(state, null, 10).words.length, 10);
  for (const word of preview.words) assert.equal(word.translation, manyWords[word.id].snapshot.ru[0]);
  assert.deepEqual(guestWordPreview(structuredClone(state), preview).words, preview.words);
  assert.equal(guestWordPreview({ ...state, word_exercise_dictionary: 'site' }).source, 'site');
  assert.equal(guestWordPreview({ ...state, vocabulary: {} }), null);
  assert.equal(guestWordPreview({ ...state, bound_user_id: 7 }), null);
  assert.equal(guestWordPreview({ ...state, sync: { owner_user_id: 7 } }), null);
  const difficult = { ...state, word_exercise_dictionary: 'difficult' };
  assert.deepEqual(guestWordPreview(difficult, preview).words.map(word => word.id), ['mot12']);
  assert.deepEqual(guestWordPreview({ ...difficult, vocabulary }).words, []);
});

test('listening batches support one word and duplicate translations', () => {
  const single = guestWordPreview({ guest_id: 'guest', vocabulary: { maison: vocabulary.maison } }).words;
  assert.deepEqual(listeningQuestions(single), [{ answer: single[0], answer_options: single }]);
  const words = [...single, { id: 'demeure', word: 'demeure', translation: 'дом' },
    { id: 'rue', word: 'rue', translation: 'улица' }];
  const questions = listeningQuestions(words);
  assert.deepEqual(questions.map(({ answer }) => answer), words);
  for (const { answer, answer_options } of questions) {
    assert.ok(answer_options.includes(answer));
    assert.deepEqual(new Set(answer_options.map(word => word.translation)), new Set(['дом', 'улица']));
    assert.equal(answer_options.length, 2);
  }
});

test('both trainers can consume consecutive independent tens with one prefetch on the ninth word', async () => {
  let requests = 0;
  const scope = effectScope();
  const rounds = scope.run(() => useWordRounds(async () => {
    const batch = ++requests;
    return { dictionary: { source: 'site' }, words: Array.from({ length: 10 }, (_, i) => batch * 10 + i) };
  }, () => {}));
  await rounds.loadRound();
  for (let batch = 1; batch <= 3; batch++) {
    for (let i = 0; i < 10; i++) {
      assert.equal(rounds.current.value, batch * 10 + i);
      assert.equal(requests, i < 8 ? batch : batch + 1);
      await rounds.advance();
      assert.equal(rounds.loading.value, false);
    }
  }
  scope.stop();
});

test('failed background loads can be retried and one-word dictionaries continue playing', async () => {
  let requests = 0;
  const scope = effectScope();
  const rounds = scope.run(() => useWordRounds(async () => {
    if (++requests === 2) throw new Error('offline');
    return { dictionary: { source: 'difficult' }, words: ['maison'] };
  }, () => {}));
  await rounds.loadRound();
  await rounds.advance();
  assert.equal(rounds.round.value, 2);
  assert.equal(rounds.error.value, '');
  assert.equal(requests, 4);
  scope.stop();
});
