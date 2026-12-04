import test from 'node:test';
import assert from 'node:assert/strict';
import { dialogueTokens, dialogueWordAt, spokenStarts } from '../../resources/js/App/Learning/dialogueTiming.js';

test('speaker labels select voices without consuming a karaoke mark', () => {
  const text = 'Paul: Salut, Léa !\n— Léa : Bonjour !';
  const tokens = dialogueTokens(text);
  assert.equal(tokens.map(token => token.text).join(''), text);
  assert.deepEqual(tokens.filter(token => token.index >= 0).map(token => token.text), ['Salut', 'Léa', 'Bonjour']);
  assert.deepEqual(spokenStarts(tokens, [0, 100, 300, 500, 600]), [100, 300, 600]);
  assert.deepEqual(spokenStarts(tokens, [50, 200, 400]), [50, 200, 400]);
});

test('dialogue words preserve accents, apostrophes, hyphens, dialogue dashes and line breaks', () => {
  const text = "— Aujourd’hui, allez-vous bien ?\n— Tre\u0300s bien !";
  const tokens = dialogueTokens(text);
  assert.equal(tokens.map(token => token.text).join(''), text);
  assert.deepEqual(tokens.filter(token => token.index >= 0).map(token => token.text),
    ['Aujourd’hui', 'allez-vous', 'bien', 'Tre\u0300s', 'bien']);
});

test('highlight follows the recording clock, including pauses before speech and seeking backwards', () => {
  const starts = [40, 350, 800];
  assert.deepEqual([0, 40, 349, 350, 900, 120].map(time => dialogueWordAt(starts, time)), [-1, 0, 0, 1, 2, 0]);
  assert.equal(dialogueWordAt([], 700), -1);
});
