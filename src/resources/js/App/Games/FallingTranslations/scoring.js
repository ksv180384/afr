export function speedBonus(level, progress, hintUsed, doubled) {
  if (hintUsed) return 0;
  const factor = 1 + (level - 1) * 0.12;
  return Math.round(150 * (1 - progress) * factor) * (doubled ? 2 : 1);
}

export function summarizeRound(answers) {
  let correct = 0, firstTry = 0, streak = 0, bestStreak = 0;
  for (const answer of answers) {
    if (answer.matched) correct++;
    if (answer.firstTry) {
      firstTry++;
      streak++;
      bestStreak = Math.max(bestStreak, streak);
    } else {
      streak = 0;
    }
  }
  return {
    correct, firstTry, bestStreak,
    missed: answers.length - correct,
    accuracy: answers.length ? Math.round(correct / answers.length * 100) : 0,
  };
}

export function scoreAnswer({ level, progress, matched, misses, hintUsed, streak, doubleLeft }) {
  const clean = matched && !misses && !hintUsed;
  const nextStreak = clean ? streak + 1 : 0;
  const base = Math.round(100 * (1 + (level - 1) * 0.12));
  const speed = speedBonus(level, progress, hintUsed, false);
  const combo = clean ? Math.min(100, streak * 10) : 0;
  const doubled = doubleLeft > 0;
  const points = matched ? Math.max(10, base + speed + combo - misses * 35) * (doubled ? 2 : 1) : 0;

  return {
    points,
    doubled,
    extraFreeze: clean && nextStreak % 5 === 0,
    streak: nextStreak,
    doubleLeft: clean && nextStreak % 10 === 0 ? 3 : Math.max(0, doubleLeft - 1),
  };
}
