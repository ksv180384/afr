import test from 'node:test';
import assert from 'node:assert/strict';
import { parsePostcard, preparePostcards } from '../../resources/js/Admin/Pages/DailyPostcards/postcardFiles.js';

const body = 'Рубрика: Юмор\r\nFR: Bonjour, Nina !\r\n\r\nÇa va ?\r\nТранскрипция: Бо(н)жур, Нина!\r\n\r\nСа ва?\r\nПеревод: Привет, Нина! Как дела?';
const file = (name, text) => ({ name, arrayBuffer: () => new TextEncoder().encode(text).buffer });

test('accepts both date sources and formats, UTF-8 BOM, multiline text and leap day', () => {
  const expected = parsePostcard('12-02.txt', body);
  assert.equal(expected.french, 'Bonjour, Nina !\n\nÇa va ?');
  assert.equal(expected.transcription, 'Бо(н)жур, Нина!\n\nСа ва?');
  for (const [name, text] of [
    ['2026-12-02.txt', body], ['phrase.txt', '\uFEFF12-02\r\n' + body],
    ['12-02.txt', '2027-12-02\n' + body], ['phrase.TXT', '2026-12-02\n' + body],
  ]) assert.deepEqual(parsePostcard(name, text), expected);
  assert.equal(parsePostcard('02-29.txt', body).day_key, '02-29');
  assert.throws(() => parsePostcard('2025-02-29.txt', body));
  assert.throws(() => parsePostcard('04-31.txt', body));
  assert.throws(() => parsePostcard('12-02.txt', '12-03\n' + body));
  assert.throws(() => parsePostcard('empty.txt', body));
});

test('blocks every duplicate, keeps independent files and reports missing fields', async () => {
  const rows = await preparePostcards([
    file('12-02.txt', body), file('another.txt', '2027-12-02\n' + body), file('12-03.txt', body),
    file('12-04.txt', 'FR: Oui'), file('image.jpg', ''),
  ]);
  assert.equal(rows.length, 4);
  assert.match(rows[0].error, /Несколько/);
  assert.equal(rows[1].error, rows[0].error);
  assert.equal(rows[2].card.day_key, '12-03');
  assert.equal(rows[2].error, undefined);
  assert.match(rows[3].error, /Транскрипция/);
});
