import assert from 'node:assert/strict';
import test from 'node:test';
import { writingHint } from '../../resources/js/App/Learning/writingHint.js';

test('the three hint modes reveal only the selected part of the word', () => {
  for (const [prefix, next, rest] of [
    ['', 'v', 'vingt'], ['vi', 'n', 'ngt'], ['vx', '', ''], ['vingt', '', ''],
  ]) {
    assert.equal(writingHint('vingt', prefix, 'off'), '');
    assert.equal(writingHint('vingt', prefix, 'next'), next);
    assert.equal(writingHint('vingt', prefix, 'rest'), rest);
  }
});

test('hints follow accepted French spelling and preserve word boundaries while typing', () => {
  assert.equal(writingHint('l’été', "L'e\u0301", 'rest'), 'té');
  assert.equal(writingHint('très bien', 'très', 'next'), ' ');
  assert.equal(writingHint('très bien', ' TRÈS  ', 'next'), 'b');
  assert.equal(writingHint('français', 'franc', 'next'), '');
});
