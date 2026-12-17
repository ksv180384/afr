import { dialogueTokens, dialogueWordAt } from '../../Learning/dialogueTiming.js';

export function prepareChapter(sentences) {
  let duration = 0;
  const paragraphs = [];
  const lines = sentences.map((line, index) => {
    const start = duration;
    duration += line.ms;
    const tokens = dialogueTokens(line.fr);
    let offset = 0;
    const ranges = line.notes.map(({ phrase }) => {
      const first = line.fr.indexOf(phrase);
      return [first, first + phrase.length];
    });
    for (const token of tokens) {
      const note = token.index >= 0 ? ranges.findIndex(([from, to]) => offset >= from && offset < to) : -1;
      if (note >= 0) token.note = note;
      offset += token.text.length;
    }
    const item = { ...line, tokens, start, end: duration, index };
    if (!index || line.paragraph) paragraphs.push([]);
    paragraphs.at(-1).push(item);
    return item;
  });
  const starts = lines.map(item => item.start);
  const at = ms => lines[Math.max(0, dialogueWordAt(starts, ms))];
  return { lines, paragraphs, duration, at };
}

export function clock(ms) {
  const seconds = Math.floor(ms / 1000);
  return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
}

export function readingKey(id, slug) {
  const account = 'afr:reading:' + (id || 'guest');
  return slug ? account + ':' + slug : account;
}

// Previous versions stored a single bookmark per account, including the book slug.
function legacyReading(id, slug) {
  const raw = localStorage.getItem(readingKey(id));
  if (!raw) return null;
  try {
    const mark = JSON.parse(raw);
    return mark?.slug === slug ? mark : null;
  } catch { return null; }
}

export function readingFor(id, book) {
  try {
    const raw = localStorage.getItem(readingKey(id, book.slug));
    const mark = raw === null ? legacyReading(id, book.slug) : JSON.parse(raw);
    return validPosition(book, mark);
  } catch { return null; }
}

export function validPosition(book, mark) {
  const chapter = book.chapters.find(part => part.number === mark?.number);
  if (!chapter || !Number.isInteger(mark.ms) || mark.ms < 0 || !chapter.ms) return null;
  return { number: chapter.number, ms: Math.min(mark.ms, chapter.ms - 1) };
}

export function remember(id, slug, mark) {
  try {
    const key = readingKey(id, slug);
    if (mark) localStorage.setItem(key, JSON.stringify(mark));
    if (legacyReading(id, slug)) localStorage.removeItem(readingKey(id));
    if (!mark) localStorage.removeItem(key);
    return true;
  } catch { return false; }
}

export function bookProgress(book, mark) {
  const duration = book.chapters.reduce((sum, chapter) => sum + chapter.ms, 0);
  const index = book.chapters.findIndex(part => part.number === mark?.number);
  if (index < 0) return { duration, elapsed: 0, chapter: null };
  const elapsed = book.chapters.slice(0, index).reduce((sum, part) => sum + part.ms, mark.ms);
  return { duration, elapsed, chapter: book.chapters[index] };
}
