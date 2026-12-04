import { normalizeSurface, normalizeSurfacePrefix } from './answerChecker.js';

export function writingHint(word, answer, mode) {
  if (mode === 'off') return '';

  const expected = normalizeSurface(word);
  const prefix = normalizeSurfacePrefix(answer);
  if (!expected.toLowerCase().startsWith(prefix.toLowerCase())) return '';

  const rest = expected.slice(prefix.length);
  return mode === 'next' ? Array.from(rest)[0] ?? '' : rest;
}
