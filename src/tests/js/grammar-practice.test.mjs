import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { grammarRound, grammarTask, reviewGrammarRound } from '../../resources/js/App/Learning/grammarPractice.js';
import { checkAnswer, normalizeAnswer } from '../../resources/js/App/Learning/answerChecker.js';
import { PRACTICE_CONTRACT } from '../../resources/js/App/Learning/types/index.js';

const version = PRACTICE_CONTRACT.checking.current_version;
const exampleOf = ({ rule, variant }) => rule.examples[variant];

test('all 25 examples can be drawn first, including multiple examples of the same rule in a round', (t) => {
  const rules = Array.from({ length: 5 }, (_, rule) => ({
    examples: Array.from({ length: 5 }, (_, variant) => ({ rule, variant })),
  }));
  const pool = rules.flatMap(rule => rule.examples);
  let draw = 0;
  t.mock.method(Math, 'random', () => draw);
  for (let first = 0; first < pool.length; first++) {
    draw = (first + 0.5) / pool.length;
    const round = grammarRound(rules).map(exampleOf);
    assert.equal(round[0], pool[first]);
    assert.equal(new Set(round).size, 5);
  }
  draw = 0;
  assert.deepEqual(grammarRound(rules).map(exampleOf), rules[0].examples);
});

test('review uses unseen examples when possible and stays distinct when a whole rule was drawn', () => {
  const rule = { examples: ['a', 'b', 'c', 'd', 'e'] };
  const round = [0, 1, 2, 3, 4].map(variant => ({ rule, variant }));
  const partial = reviewGrammarRound(round.slice(0, 2), round.slice(0, 3)).map(exampleOf);
  assert.deepEqual(new Set(partial), new Set(['d', 'e']));
  const review = reviewGrammarRound(round, round);
  assert.equal(new Set(review.map(exampleOf)).size, 5);
  review.forEach((item, index) => assert.notEqual(item.variant, round[index].variant));
});

for (let topic = 1; topic <= 15; topic++) {
  test(`grammar topic ${topic}: every example is answerable and review changes the example`, () => {
    const rules = JSON.parse(readFileSync(new URL(`../../resources/grammar/${topic}.json`, import.meta.url)));
    const pool = rules.flatMap(rule => rule.examples);
    assert.equal(pool.length, 25);
    assert.equal(new Set(pool.map(({ prompt, lineup }) => JSON.stringify([prompt, lineup]))).size, 25);
    const round = grammarRound(rules);
    assert.equal(round.length, 5);
    assert.equal(new Set(round.map(exampleOf)).size, 5);
    const difficult = round.filter((_, index) => index % 2 === 0);
    const review = reviewGrammarRound(difficult, round);
    assert.deepEqual(review.map(item => item.rule), difficult.map(item => item.rule));
    review.forEach((item, index) => assert.notEqual(item.variant, difficult[index].variant));

    for (const rule of rules) {
      assert.ok(rule.instruction && rule.explanation && rule.examples.length >= 2);
      assert.equal(new Set(rule.examples.map(example => example.prompt)).size, rule.examples.length);
      rule.examples.forEach((example, variant) => {
        const task = grammarTask({ rule, variant });
        if (rule.mode === 'listen') {
          const mp3 = readFileSync(new URL('../../public/grammar-audio/' + example.recording, import.meta.url));
          assert.ok(mp3.length > 0);
        }
        if (task.type === 'single_choice') {
          assert.equal(new Set(task.choices.map(choice => choice.id)).size, task.choices.length);
          for (const choice of task.choices) {
            assert.equal(checkAnswer(task, { choice_id: choice.id }, version).correct, choice.id === normalizeAnswer(example.answer));
          }
          assert.ok(task.choices.some(choice => choice.id === task.correct_choice_id));
        } else if (task.type === 'word_order') {
          assert.equal(task.tokens.map(token => token.text).join(' '), example.answer);
          assert.ok(checkAnswer(task, { token_ids: task.tokens.map(token => token.id) }, version).correct);
        } else {
          for (const value of [example.answer, ...(example.also ?? [])]) {
            assert.ok(checkAnswer(task, { value }, version).correct);
          }
          assert.equal(checkAnswer(task, { value: 'xyz' }, version).correct, false);
        }
      });
    }
  });
}
