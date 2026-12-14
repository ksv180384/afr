import test from 'node:test';
import assert from 'node:assert/strict';
import { scoreAnswer, speedBonus, summarizeRound } from '../../resources/js/App/Games/FallingTranslations/scoring.js';
import { createRoundClock } from '../../resources/js/App/Games/FallingTranslations/roundClock.js';

test('loading time is not charged and the deadline is clamped', () => {
  let now = 4321;
  const clock = createRoundClock(14000, () => now);
  assert.equal(clock.read().progress, 0);
  now += 7000;
  assert.equal(clock.read().progress, .5);
  now += 17000;
  assert.equal(clock.read().elapsed, 14000);
  assert.equal(clock.freeze(), false);
});

test('a freeze keeps the same response time, cannot stack, and resumes between frames', () => {
  let now = 0;
  const clock = createRoundClock(8000, () => now);
  now = 2000;
  assert.equal(clock.freeze(), true);
  now = 5000;
  assert.equal(clock.freeze(), false);
  assert.deepEqual(clock.read(), { elapsed: 2000, frozen: 2000, progress: .25 });
  now = 7100;
  assert.equal(clock.read().elapsed, 2100);
  now = 13000;
  assert.equal(clock.read().progress, 1);
});

test('automatic or manual pause suspends both the freeze and the normal countdown', () => {
  let now = 0;
  const clock = createRoundClock(8000, () => now);
  clock.freeze();
  now = 1200;
  clock.pause(true);
  now += 24000;
  assert.equal(clock.read().frozen, 3800);
  clock.pause(false);
  now += 4800;
  clock.pause(true);
  now += 60000;
  clock.pause(false);
  assert.deepEqual(clock.read(), { elapsed: 1000, frozen: 0, progress: .125 });
});

function answer(changes = {}) {
  return scoreAnswer({
    level: 1, progress: 0, matched: true, misses: 0, hintUsed: false,
    streak: 0, doubleLeft: 0, ...changes,
  });
}

test('round summary counts recovered answers once, but only unaided answers extend a streak', () => {
  const clean = { matched: true, firstTry: true };
  const retry = { matched: true, firstTry: false };
  const hinted = { matched: true, firstTry: false, hintUsed: true };
  const missed = { matched: false, firstTry: false };
  const sprint = [clean, clean, retry, clean, hinted, clean, clean, clean, missed, clean];
  assert.deepEqual(summarizeRound(sprint), {
    correct: 9, firstTry: 7, bestStreak: 3, missed: 1, accuracy: 90,
  });
  assert.deepEqual(summarizeRound([missed, missed]), {
    correct: 0, firstTry: 0, bestStreak: 0, missed: 2, accuracy: 0,
  });
});

test('the last word counts in the best streak and a review starts its own totals', () => {
  const clean = { matched: true, firstTry: true };
  const route = Array(40).fill(clean);
  route[0] = { matched: false, firstTry: false };
  assert.deepEqual(summarizeRound(route), {
    correct: 39, firstTry: 39, bestStreak: 39, missed: 1, accuracy: 98,
  });
  assert.deepEqual(summarizeRound([clean]), {
    correct: 1, firstTry: 1, bestStreak: 1, missed: 0, accuracy: 100,
  });
});

test('live score includes the visible speed bonus and caps combo points', () => {
  assert.equal(speedBonus(1, 0, false, false), 150);
  assert.equal(answer().points, 250);
  assert.equal(answer({ streak: 15, progress: 1 }).points, 200);
  assert.equal(answer({ level: 10, streak: 10 }).points, 620);
  assert.equal(speedBonus(10, 0, false, true), 624);
  assert.equal(answer({ level: 10, streak: 10, doubleLeft: 3 }).points, 1240);
});

test('wrong attempts and hints break the streak and timeouts earn no points', () => {
  const wrong = answer({ progress: .5, misses: 2, streak: 4 });
  assert.equal(wrong.points, 105);
  assert.equal(wrong.streak, 0);
  assert.equal(wrong.extraFreeze, false);
  assert.equal(answer({ progress: 1, misses: 3 }).points, 10);
  const hinted = answer({ hintUsed: true, streak: 9 });
  assert.equal(hinted.points, 100);
  assert.equal(hinted.streak, 0);
  assert.equal(hinted.doubleLeft, 0);
  const timeout = answer({ matched: false, progress: 1, streak: 5, doubleLeft: 2 });
  assert.equal(timeout.points, 0);
  assert.equal(timeout.streak, 0);
  assert.equal(timeout.doubleLeft, 1);
});

test('a clean run earns a freeze every five words and doubles the next three after ten', () => {
  let streak = 0, doubleLeft = 0;
  for (let word = 1; word <= 40; word++) {
    const reward = answer({ streak, doubleLeft });
    assert.equal(reward.extraFreeze, word % 5 === 0);
    assert.equal(reward.doubled, word > 10 && [1, 2, 3].includes(word % 10));
    assert.equal(reward.streak, word);
    ({ streak, doubleLeft } = reward);
  }
});
