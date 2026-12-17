import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { prepareChapter, bookProgress, readingFor, readingKey, remember, clock } from '../../resources/js/App/Components/Books/reading.js';
import { splitBook, invalidateTake, audioSummary, missingFields, searchText } from '../../resources/js/Admin/Pages/BookEditor/chapters.js';

const readBook = (slug, numbers) => numbers.flatMap(number => JSON.parse(readFileSync(
  new URL(`../../resources/books/${slug}/${number}.json`, import.meta.url))).sentences);
const red = readBook('le-petit-chaperon-rouge', [1, 2]);
const cendrillon = readBook('cendrillon', [1, 2, 3]);
const cat = readBook('le-chat-botte', [1, 2, 3]);
const parure = readBook('la-parure', [1, 2, 3]);
const boule = readBook('boule-de-suif', Array.from({length:12}, (_,i) => i + 1));
const books = [red, cendrillon, cat, parure, boule];

test('editor counts all chapters and finds incomplete phrases without changing their text', () => {
  assert.deepEqual(audioSummary([
    {ms: 730, count: 3, recorded: 2, draft: true},
    {ms: 5400, count: 5, recorded: 5, draft: false},
  ]), {ms: 6130, count: 8, recorded: 7, drafts: 1});
  assert.equal(searchText('  L’ŒIL ÉTONNÉ '), 'loeil etonne');
  assert.equal(searchText('Мушкетёры'), 'мушкетеры');
  const row = {...parure[0], notes:[{phrase:'missing',body:'текст'}], translation:'  '};
  invalidateTake(row);
  assert.deepEqual(missingFields(row), ['перевод', 'аудио', 'сноски']);
  assert.deepEqual(missingFields(parure[0]), []);
});

test('books keep French punctuation, word boundaries and timings across excerpts', () => {
  const { lines, paragraphs, at, duration } = prepareChapter(books.flat());
  assert.equal(paragraphs.flat().length, lines.length);
  for (const line of lines) {
    assert.equal(line.tokens.map(t=>t.text).join(''), line.fr);
    assert.equal(line.tokens.filter(t=>t.index >= 0).length, line.starts.length);
    assert.equal(at(line.start),line);
    assert.equal(at(line.end - 1),line);
    for (let i=0;i<line.notes.length;i++) assert.ok(line.tokens.some(t=>t.note === i));
  }
  assert.equal(at(duration),lines.at(-1));
  assert.equal(clock(3678123),'61:18');
});

test('all chapters keep word casing, sentence punctuation, verse lines and distinct voices', () => {
  const casing = word => /^\p{Lu}/u.test(word) ? 'A' : 'a';
  for (const { fr, transcription, narration } of books.flat()) {
    const original = fr.replace(/\p{L}+(?:[’'‑-]\p{L}+)*/gu, casing);
    const phonetic = transcription.replace(/[а-яё](?:[а-яё\p{M}]|(?<=н):|[-‑](?=[а-яё]))*/giu, casing);
    assert.equal(phonetic, original, fr);
    if (narration) assert.ok(fr.includes(narration));
  }
  assert.equal(red.filter(row => row.narration).length, 4);
  assert.equal(red.filter(row => row.voice === 'wolf').length, 11);
  assert.deepEqual(new Set(cendrillon.map(row => row.voice)), new Set(['paul','lea','fairy','elder','younger']));
  assert.deepEqual(new Set(cat.map(row => row.voice)), new Set(['paul','cat','marquis','king','ogre','villager']));
  assert.deepEqual(new Set(parure.map(row => row.voice)), new Set(['paul','lea','loisel','forestier','jeweller']));
  assert.equal(boule.length, 781);
  assert.equal(boule.filter(row => row.narration).length, 3);
  assert.equal(boule.at(-3).fr.split('\n').length, 4);
  assert.equal(boule.at(-3).translation.split('\n').length, 4);
  assert.ok(boule.at(-1).fr.endsWith('dans les ténèbres.'));
  assert.deepEqual(new Set(boule.map(row => row.voice)), new Set([
    'paul','lea','loisel','forestier','jeweller','cat','marquis','king','ogre','villager','fairy','elder','younger',
  ]));
  for (const rows of books) {
    assert.equal(rows[0].voice, 'paul');
    assert.equal(rows.at(-1).voice, rows === parure ? 'forestier' : 'paul');
  }
});

const sample = { slug: 'test', chapters: [{ number: 1, ms: 5000 }, { number: 3, ms: 9000 }] };
const second = { ...sample, slug: 'another' };
const position = { number: 3, ms: 1250 };

function storage(t) {
  const values = new Map();
  globalThis.localStorage = {
    getItem: key => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, value),
    removeItem: key => values.delete(key),
  };
  t.after(() => { delete globalThis.localStorage; });
  return values;
}

test('bookmarks survive switching books and clearing one leaves other books and accounts intact', t => {
  storage(t);
  const beginning = { number: 1, ms: 0 };
  assert.equal(remember(null, sample.slug, position), true);
  assert.equal(remember(null, second.slug, beginning), true);
  assert.deepEqual(readingFor(null, sample), position);
  assert.deepEqual(readingFor(null, second), beginning);
  assert.equal(readingFor(7, sample), null);
  remember(7, sample.slug, beginning);
  remember(null, sample.slug, null);
  assert.equal(readingFor(null, sample), null);
  assert.deepEqual(readingFor(7, sample), beginning);
  assert.deepEqual(readingFor(null, second), beginning);
});

test('legacy bookmark remains available until its own book is updated or cleared', t => {
  const values = storage(t);
  const legacy = JSON.stringify({ slug: sample.slug, title: 'Книга', chapter: 'Текст', duration: 9000, ...position });
  values.set('afr:reading:guest', legacy);
  assert.equal(readingFor(null, second), null);
  remember(null, second.slug, position);
  assert.deepEqual(readingFor(null, sample), position);
  remember(null, sample.slug, null);
  assert.equal(readingFor(null, sample), null);
  assert.deepEqual(readingFor(null, second), position);
  values.set('afr:reading:7', legacy);
  remember(7, sample.slug, { number: 1, ms: 321 });
  assert.equal(readingFor(7, sample).ms, 321);
  assert.equal(values.has('afr:reading:7'), false);
});

test('catalog progress uses all previous chapters including at a chapter boundary', () => {
  assert.deepEqual(bookProgress(sample, position), { duration: 14000, elapsed: 6250, chapter: sample.chapters[1] });
  assert.equal(bookProgress(sample, { number: 3, ms: 0 }).elapsed, 5000);
  assert.equal(bookProgress(sample, null).duration, 14000);
});

test('missing chapters, unavailable storage and corrupt records are handled per book', t => {
  const values = storage(t);
  remember(7, second.slug, position);
  const key = readingKey(7, sample.slug);
  for (const raw of ['{', 'null', '{"number":4,"ms":0}', '{"number":1,"ms":-1}', '{"number":1,"ms":"2"}']) {
    values.set(key, raw);
    assert.equal(readingFor(7, sample), null);
    assert.deepEqual(readingFor(7, second), position);
  }
  remember(7, sample.slug, { number: 3, ms: 9020 });
  assert.equal(readingFor(7, sample).ms, 8999);
  delete globalThis.localStorage;
  assert.equal(readingFor(7, sample), null);
  assert.equal(remember(7, sample.slug, null), false);
});

test('TXT chapter headings and paragraphs survive sentence splitting, editing clears stale audio', () => {
  const parts = splitBook('Chapitre I\r\nIl était une fois. Elle partit.\r\nElle arriva.\n\n# Retour\n« Qui est là ? »');
  assert.equal(parts.length,2);
  assert.equal(parts[1].chapter,'Retour');
  assert.deepEqual(parts[0].sentences.map(s=>s.paragraph),[true,false,true]);
  const first = parts[0].sentences[0];
  const changed = {...first,take:'recording',starts:[0],ms:200};
  invalidateTake(changed);
  assert.deepEqual(first,changed);
});
