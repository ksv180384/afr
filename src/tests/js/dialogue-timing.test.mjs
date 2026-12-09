import test from 'node:test';
import assert from 'node:assert/strict';
import { dialogueTokens, dialogueWordAt, spokenStarts } from '../../resources/js/App/Learning/dialogueTiming.js';
import { dialogueAudioFile, readDialogueTiming } from '../../resources/js/Admin/Pages/DailySession/dialogueAudioFile.js';
import { planDialogueImport } from '../../resources/js/Admin/Pages/DailySession/dialogueImport.js';
import { openDialogueArchive } from '../../resources/js/Admin/Pages/DailySession/dialogueArchive.js';
import { ZipWriter, BlobWriter, TextReader } from '@zip.js/zip.js';
import { withSessionToken } from '../../resources/js/Admin/Services/Api/withSessionToken.js';

test('dialogue submissions renew a stale token once and reuse it for the rest of the folder', async () => {
  let renewals = 0;
  const submit = withSessionToken(async () => ({ token: 'test-' + ++renewals }));
  const seen = [];
  const reject = status => Object.assign(new Error('HTTP ' + status), { response: { status } });
  const send = async token => {
    seen.push(token);
    if (!token) throw reject(419);
    return 'queued';
  };
  assert.equal(await submit(send), 'queued');
  assert.equal(await submit(send), 'queued');
  assert.deepEqual(seen, [undefined, 'test-1', 'test-1']);
  await assert.rejects(submit(async () => { throw reject(503); }), /503/);
  assert.equal(renewals, 1);
  await assert.rejects(submit(async () => { throw reject(419); }), /419/);
  assert.equal(renewals, 2);
});

test('one ZIP resolves recordings against the destination catalogue and reads audio only when imported', async () => {
  const zip = new ZipWriter(new BlobWriter(), { level: 0, useWebWorkers: false });
  const code = 'PRE_A1-U01-L02';
  await zip.add(code + '.mp3', new TextReader('first waveform'));
  await zip.add(code + '.json', new TextReader(JSON.stringify({ text: 'Bonjour, Léa !', word_starts_ms: [40, 350] })));
  await zip.add('A1-U01-L01.wav', new TextReader('other waveform'));
  await zip.add('B2-U01-L01.wav', new TextReader('incomplete'));
  const archive = await openDialogueArchive(await zip.close());
  try {
    const [first, missing, incomplete] = await planDialogueImport(archive.files, [
      { id: 739, external_id: code, dialogue_revision: null },
      { id: 800, external_id: 'B2-U01-L01', dialogue_revision: null },
    ], false);
    assert.equal(first.lesson.id, 739);
    assert.equal(first.text, 'Bonjour, Léa !');
    assert.deepEqual(first.starts, [40, 350]);
    assert.equal(await (await first.audio.loadAudio()).text(), 'first waveform');
    assert.equal((await first.audio.loadAudio()).type, 'audio/mpeg');
    assert.ok(missing.problem);
    assert.ok(incomplete.problem);
  } finally { await archive.close(); }
});

test('MP3 transfer restores the timing and uploads the original compressed frames', async () => {
  const timing = { text: 'Bonjour, Léa !', word_starts_ms: [40, 350] };
  const payload = Buffer.from('afr.dialogue\0' + JSON.stringify(timing));
  const header = Buffer.alloc(20);
  header.write('ID3\x03', 'latin1');
  header[9] = payload.length + 10;
  header.write('PRIV', 10);
  header.writeUInt32BE(payload.length, 14);
  const frames = new Uint8Array(384);
  frames.set([255, 243, 132, 196]);
  frames.set([255, 243, 132, 196], 192);
  const mp3 = new Blob([header, payload, frames]);
  assert.deepEqual(await readDialogueTiming(mp3), timing);
  const upload = await dialogueAudioFile(mp3);
  assert.equal(upload.type, 'audio/mpeg');
  assert.deepEqual(new Uint8Array(await upload.arrayBuffer()), frames);
});

test('WAV transfer restores the French transcript and its saved word timings', async () => {
  const timing = {text: 'Léa: Bonjour, Paul !', word_starts_ms: [40, 350]};
  const payload = new TextEncoder().encode(JSON.stringify(timing));
  const size = Buffer.alloc(4);
  size.writeUInt32LE(payload.length);
  const wav = new Blob(['RIFF', new Uint8Array(4), 'WAVEafrt', size, payload, new Uint8Array(payload.length % 2)]);
  assert.deepEqual(await readDialogueTiming(wav), timing);
  assert.equal(await readDialogueTiming(wav.slice(0, 21)), null);
  assert.equal(await readDialogueTiming(new Blob(['plain audio'])), null);
  const lesson = { id: 8, external_id: 'PRE_A1-U01-L02', dialogue_revision: 'previous' };
  const [row] = await planDialogueImport([Object.assign(wav, {name: lesson.external_id + '.wav'})], [lesson], false);
  assert.equal(row.lesson.id, 8);
  assert.equal(row.expectedRevision, 'previous');
  assert.deepEqual(row.starts, timing.word_starts_ms);
  assert.equal(row.text, timing.text);
});

test('bulk dialogues pair by lesson code in any order and leave ambiguous or incomplete inputs out', async () => {
  const lessons = ['A1-U01-L01', 'B2-U01-L02'].map((external_id, id) => ({ id, external_id, dialogue_revision: null }));
  const file = (name, value) => Object.assign(new Blob([value]), {name});
  const a = file('a1-u01-l01.mp3', 'audio');
  const t = file('A1-U01-L01.txt', 'Bonjour !');
  const other = file('B2-U01-L02.txt', 'Salut !');
  const [second, first, unknown] = await planDialogueImport([other, a, t, file('missing.wav', '')], lessons, true);
  assert.equal(second.text, 'Salut !');
  assert.equal(second.audio, undefined);
  assert.equal(first.audio, a);
  assert.equal(first.text, 'Bonjour !');
  assert.ok(unknown.problem);
  const [textOnly] = await planDialogueImport([other], lessons);
  assert.equal(textOnly.text, 'Salut !');
  assert.equal(textOnly.problem, undefined);
  for (const files of [[a], [a, t, a], [t, t, a]]) {
    const [row] = await planDialogueImport(files, lessons, false);
    assert.ok(row.problem);
  }
});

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
