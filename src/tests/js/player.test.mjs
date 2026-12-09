import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createLocalPlayerAdapter, createPreviewAdapter, createTransportAdapter } from '../../resources/js/App/Learning/playerAdapter.js';
import { trainingSession, trainingModes, guestTrainingProgress } from '../../resources/js/App/Learning/training.js';
import { createAudioPlayer } from '../../resources/js/App/Learning/audioPlayer.js';
import { choicePronunciation } from '../../resources/js/App/Learning/answerPronunciation.js';
import { emptyAnswer, answerComplete, introductionPages, insertedValue, questionSupport, taskHelp } from '../../resources/js/App/Learning/playerUi.js';

const packages = ['pre-a1-u01-examples', 'task-types'].map((name) => JSON.parse(readFileSync(new URL('../../resources/practice/templates/' + name + '.json', import.meta.url))));
packages.push({ sessions: [JSON.parse(readFileSync(new URL('../Fixtures/Learning/twelve-task-package.json', import.meta.url))).sessions[0]] });
let serial = 0;
const adapterFor = (session) => createPreviewAdapter({ loadSession: async () => session, idFactory: () => 'presentation-' + ++serial });
const input = (view, extra = {}) => ({ client_event_id: 'event-' + ++serial, presentation_id: view.presentation.presentation_id, ...extra });

test('Russian answer choices use the authored French equivalent from the exercise', () => {
  const task = {instruction:'Что делает посетитель?', prompt:{text:'Le client entre. Il demande un café.',text_lang:'fr'}, vocabulary_ids:['coffee']};
  const vocabulary = [{id:'coffee',fr:'un café',ru:['кофе'],example:{fr:'Il demande un café.',ru:'Он просит кофе.'}}];
  const choice = text => choicePronunciation(task, {text,text_lang:'ru'}, vocabulary)?.text;
  assert.equal(choice('Кофе.'), 'un café');
  assert.equal(choice('Он просит кофе'), 'Il demande un café.');
  assert.equal(choice('Это его любимый напиток.'), undefined);
});

test('question help groups matching directions without hiding context needed to answer', () => {
  const task = { type: 'matching_pairs', prompt: { text_lang: 'ru' } };
  const direction = 'У каждого выражения одно соответствие.';
  const help = taskHelp(task, direction);
  assert.equal(help.prompt, direction);
  assert.match(help.controls, /Можно начать с любой стороны/);
  assert.equal(taskHelp(task, direction + ' Начните с приветствия.').prompt, '');
  assert.equal(taskHelp({ type: 'word_order' }, 'Начните с «Je».').prompt, '');
  assert.equal(taskHelp({ type: 'single_choice', prompt: { text_lang: 'fr' } }, direction).prompt, '');
  assert.equal(taskHelp({ type: 'single_choice' }, 'Выберите один ответ.').controls, '');
});
const correct = (task) => task.type === 'matching_pairs' ? { pairs: task.correct_pairs.map(({ left_id, right_id }) => ({ left_id, right_id })) }
  : task.type === 'word_order' ? { token_ids: task.accepted_orders[0] }
    : task.correct_choice_id ? { choice_id: task.correct_choice_id } : { value: task.accepted_answers[0] };

test('training keeps lesson-local IDs distinct and resumes at the next question', async () => {
  const source = packages[0].sessions[0];
  const items = ['one', 'two'].map(id => ({source: id, task: source.tasks[0], level: source.level, vocabulary: source.vocabulary}));
  const session = trainingSession(trainingModes[0], items);
  assert.notEqual(session.tasks[0].id, session.tasks[1].id);
  let saved;
  const adapter = () => createLocalPlayerAdapter({mode: 'training', saved, loadSession: () => session,
    persist: state => { saved = structuredClone(state); }});
  let player = adapter();
  let view = await player.start();
  await player.answer(input(view, {answer: correct(view.task)}));
  await player.load({advanceFrom: view.presentation.presentation_id});
  player = adapter();
  view = await player.load();
  assert.equal(view.position, 2);
  await player.answer(input(view, {answer: correct(view.task)}));
  const result = await player.finish();
  assert.equal(result.summary.independent_correct_steps, 2);
});

for (const session of packages.flatMap(({ sessions }) => sessions)) {
  test('complete arbitrary preview without global storage or transport: ' + session.id, async () => {
    const original = structuredClone(session);
    const adapter = adapterFor(session);
    let view = await adapter.load();
    assert.equal(view.started, false);
    view = await adapter.start();
    for (const task of session.tasks) {
      assert.equal(view.task.id, task.id);
      if (view.introductions.length) {
        view = await adapter.load({ introductionSeen: view.presentation.presentation_id });
        assert.equal(view.presentation.help_used, false);
      }
      const answer = correct(task);
      assert.equal(answerComplete(task, emptyAnswer(task)), false);
      assert.equal(answerComplete(task, answer), true);
      const request = input(view, { answer });
      view = await adapter.answer(request);
      assert.equal(view.presentation.first_result.correct, true);
      assert.equal(view.presentation.first_result.score, 1);
      assert.deepEqual(await adapter.answer(request), view);
      const oldId = view.presentation.presentation_id;
      if (view.position < view.total) {
        view = await adapter.load({ advanceFrom: oldId });
        const position = view.position;
        assert.equal((await adapter.load({ advanceFrom: oldId })).position, position);
      }
    }
    assert.equal(view.finished, false);
    view = await adapter.finish();
    assert.equal(view.finished, true);
    assert.equal(view.summary.independent_correct_steps, session.tasks.length);
    assert.equal(view.summary.score_denominator, session.tasks.length);
    assert.deepEqual(await adapter.finish(), view);
    assert.deepEqual(session, original);
  });
}

test('transcript and reference are assistance; introductions are free; help has no solution', async () => {
  const adapter = adapterFor(packages[0].sessions[0]);
  let view = await adapter.start();
  view = await adapter.load({ introductionSeen: view.presentation.presentation_id });
  assert.equal(view.presentation.help_used, false);
  view = await adapter.help(input(view, { event_type: 'help', help_kind: 'audio_transcript' }));
  assert.equal(view.presentation.help_used, true);
  assert.equal(view.presentation.last_result.solution, null);
  assert.equal(view.presentation.first_result, null);
  view = await adapter.answer(input(view, { answer: correct(view.task) }));
  assert.equal(view.presentation.first_result.correct, true);
  assert.equal(view.presentation.first_result.score, 0);
  assert.equal(view.presentation.first_result.objective_evidence_eligible, false);
});

test('unknown and technical skip are distinct; stale requests and conflicting IDs reject', async () => {
  const adapter = adapterFor(packages[0].sessions[0]);
  let view = await adapter.start();
  const request = input(view, { event_type: 'technical_skip', reason: 'audio_unavailable' });
  view = await adapter.help(request);
  assert.equal(view.presentation.first_result.technical_skip, true);
  assert.ok(view.presentation.first_result.assessed_lexemes.every(({ effect }) => effect !== 'error'));
  await assert.rejects(adapter.help({ ...request, event_type: 'unknown' }));
  view = await adapter.load({ advanceFrom: view.presentation.presentation_id });
  await assert.rejects(adapter.answer(input({ presentation: { presentation_id: 'stale' } }, { answer: correct(view.task) })));
  view = await adapter.help(input(view, { event_type: 'unknown' }));
  assert.equal(view.presentation.first_result.technical_skip, false);
  assert.ok(view.presentation.first_result.solution);
  await assert.rejects(adapter.finish());
});

test('retry load, detached snapshots, empty state and no browser globals', async () => {
  let calls = 0;
  const adapter = createPreviewAdapter({ idFactory: () => 'test', loadSession: async () => {
    if (++calls === 1) throw new Error('offline');
    return { tasks: [], vocabulary: [], title: 'Empty' };
  } });
  await assert.rejects(adapter.load(), /offline/);
  const view = await adapter.load();
  assert.equal(view.total, 0);
  assert.equal(view.summary.all_steps_processed, false);
  view.session.title = 'changed';
  assert.equal((await adapter.load()).session.title, 'Empty');
  await assert.rejects(adapter.finish());
});

test('account and guest delegate without client grading or implicit storage', async () => {
  for (const mode of ['account', 'guest']) {
    const calls = [];
    const actions = Object.fromEntries(['load', 'start', 'answer', 'help', 'finish'].map((name) => [name, async (...args) => {
      calls.push([name, args]); if (name === 'answer') throw new Error('network'); return { mode };
    }]));
    const adapter = createTransportAdapter({ mode, actions });
    assert.deepEqual(await adapter.load(), { mode });
    await assert.rejects(adapter.answer({ answer: 'draft' }), /network/);
    assert.deepEqual(calls.map(([name]) => name), ['load', 'answer']);
    assert.equal(adapter.saveDraft, undefined);
  }
});

test('introduction paging and French symbol replacement', () => {
  const words = Array.from({ length: 9 }, (_, id) => ({ id }));
  const pages = introductionPages([{ vocabulary_ids: words.map(({ id }) => id) }], words);
  assert.deepEqual(pages.map(({ words }) => words.length), [4, 4, 1]);
  assert.deepEqual(pages.map(({ showText }) => showText), [true, false, false]);
  assert.deepEqual(insertedValue('cafe', 'é', 3, 4), { value: 'café', caret: 4 });
});

const speechEnv = (voices = []) => {
  let timeout;
  const listeners = new Set();
  const utterances = [];
  let cancellations = 0;
  const env = {
    setTimeout: (fn) => { timeout = fn; return 1; }, clearTimeout: () => {},
    SpeechSynthesisUtterance: function (text) { this.text = text; },
    speechSynthesis: {
      getVoices: () => voices,
      addEventListener: (name, fn) => { listeners.add(fn); },
      removeEventListener: (name, fn) => { listeners.delete(fn); },
      speak: (utterance) => { utterances.push(utterance); },
      cancel: () => { cancellations++; utterances.at(-1)?.onerror(); },
    },
  };
  return { env, utterances, timeout: () => timeout(), voicesChanged: () => [...listeners].forEach(listener => listener()), cancellations: () => cancellations };
};

test('speech starts on the tap even before the browser lists its French voices', () => {
  const voices = [];
  const fake = speechEnv(voices);
  const states = [];
  const player = createAudioPlayer({ environment: () => fake.env });
  player.play({ text: 'Bonjour' }, { slow: true, onState: ({ state }) => states.push(state) });
  assert.equal(fake.utterances.length, 1);
  const [utterance] = fake.utterances;
  assert.equal(utterance.voice, undefined);
  const french = { lang: 'fr-FR' };
  voices.push(french);
  fake.voicesChanged();
  assert.equal(fake.utterances.length, 1);
  assert.equal(utterance.lang, 'fr-FR');
  assert.equal(utterance.rate, 0.65);
  utterance.onstart();
  player.stop();
  utterance.onend();
  assert.deepEqual(states, ['loading', 'playing', 'idle']);
  assert.equal(fake.cancellations(), 1);
  player.play({ text: 'Salut' });
  assert.equal(fake.utterances.length, 2);
  assert.equal(fake.utterances[1].voice, french);
  fake.utterances[1].onend();
  assert.equal(fake.cancellations(), 1);
});

test('a list with only English voices asks for French rather than using an English voice', () => {
  const voices = [{ lang: 'en-US' }];
  const fake = speechEnv(voices);
  const player = createAudioPlayer({ environment: () => fake.env });
  const states = [];
  player.play({ text: 'Bonjour' }, { onState: state => states.push(state) });
  assert.deepEqual(states.map(({state}) => state), ['loading', 'error']);
  assert.match(states[1].message, /Французский голос недоступен/);
  voices.push({ lang: 'fr-FR' });
  fake.voicesChanged();
  assert.equal(fake.utterances.length, 0);
  player.play({ text: 'Bonjour' });
  assert.equal(fake.utterances[0].voice.lang, 'fr-FR');
});

test('Russian dictionary headwords use a Russian voice when a French voice is preferred', () => {
  const fake = speechEnv([{ voiceURI: 'fr', lang: 'fr-FR' }, { voiceURI: 'ru', lang: 'ru-RU' }]);
  const player = createAudioPlayer({ environment: () => fake.env });
  player.configure({ voice: 'fr' });
  player.play({ text: 'до встречи', lang: 'ru-RU' });
  assert.equal(fake.utterances[0].voice.voiceURI, 'ru');
});

test('a browser that cannot select a French voice reports the device setting', () => {
  const fake = speechEnv();
  const states = [];
  createAudioPlayer({ environment: () => fake.env }).play({ text: 'Bonjour', lang: 'fr-CA' }, { onState: state => states.push(state) });
  const [utterance] = fake.utterances;
  assert.equal(utterance.lang, 'fr-CA');
  utterance.onerror({ error: 'language-unavailable' });
  assert.deepEqual(states.map(({state}) => state), ['loading', 'error']);
  assert.match(states[1].message, /Французский голос недоступен/);
});

test('speech that never starts is cancelled on timeout', () => {
  const fake = speechEnv([{ lang: 'fr-FR' }]);
  const states = [];
  createAudioPlayer({ environment: () => fake.env }).play({ text: 'Bonjour' }, { onState: ({state}) => states.push(state) });
  fake.timeout();
  assert.deepEqual(states, ['loading', 'error']);
  assert.equal(fake.cancellations(), 1);
});

test('a prepared dictionary recording starts on the same element and stays ready for replay', () => {
  const url = '/salut.mp3';
  const env = {setTimeout, clearTimeout, Audio: class { constructor() { throw new Error('unexpected download'); } }};
  let plays = 0;
  const media = { currentTime: 2, getAttribute: () => url, play() { plays++; }, pause() {} };
  const player = createAudioPlayer({ environment: () => env });
  for (let i = 0; i < 2; i++) {
    player.play({ text: 'Salut', recordings: { lea: url } }, { preparedMedia: media });
    assert.equal(media.currentTime, 0);
    media.onended();
  }
  assert.equal(plays, 2);
});

test('asset failures and stalled playback surface an error', async () => {
  let timeout;
  let media;
  class Audio {
    constructor(url) { this.url = url; media = this; }
    play() { return Promise.resolve(); }
    pause() { this.paused = true; }
    load() {}
    removeAttribute() {}
  }
  const states = [];
  const player = createAudioPlayer({ resolveAsset: () => '/private/audio', environment: () => ({
    Audio, setTimeout: (fn) => { timeout = fn; return 1; }, clearTimeout: () => {},
  }) });
  player.play({ asset_id: 'id' }, { slow: true, onState: ({ state }) => states.push(state) });
  assert.equal(media.playbackRate, 0.7);
  media.onplaying();
  media.onstalled();
  timeout();
  assert.deepEqual(states, ['loading', 'playing', 'error']);
  assert.equal(media.paused, true);
});


test('practice recordings play without system voices and support both narrators and existing media', () => {
  const urls = [];
  const env = {setTimeout, clearTimeout, Audio: class {
    constructor(url) { urls.push(url); }
    play() { return Promise.resolve(); }
    pause() {}
  }};
  const player = createAudioPlayer({environment: () => env, resolveAsset: () => '/uploaded.wav'});
  const recordings = {lea: '/lea.mp3', paul: '/paul.mp3'};
  player.play({text: 'Salut', recordings});
  player.configure({recordingVoice: 'paul'});
  player.play({text: 'Salut', recordings});
  player.play({text: 'Salut', recordings: {lea: '/lea.mp3'}}, {slow: true});
  player.play({asset_id: 'uploaded', recordings});
  player.stop();
  assert.deepEqual(urls, ['/lea.mp3', '/paul.mp3', '/lea.mp3', '/uploaded.wav']);
});

test('voice and pace persist and fall back to a French voice without splitting the passage', () => {
  const voices = [{voiceURI:'en', lang:'en-GB'}, {voiceURI:'fr-ca', lang:'fr-CA'}, {voiceURI:'fr-fr', lang:'fr-FR'}];
  const fake = speechEnv(voices);
  const storage = new Map();
  fake.env.localStorage = {getItem:key => storage.get(key), setItem:(key, value) => storage.set(key, value)};
  const player = createAudioPlayer({environment: () => fake.env});
  const notifications = [];
  const unwatch = player.watchVoices(options => notifications.push(options.map(voice => voice.id)));
  player.configure({voice:'fr-ca', pace:'deliberate'});
  const second = createAudioPlayer({environment: () => fake.env});
  const passage = 'Bonjour ! Comment allez-vous ? Très bien.';
  second.play({text:passage, lang:'fr-FR'});
  assert.equal(fake.utterances.length, 1);
  assert.equal(fake.utterances[0].voice.voiceURI, 'fr-ca');
  assert.equal(fake.utterances[0].text, passage);
  assert.equal(fake.utterances[0].rate, 0.8);
  voices.splice(1, 1);
  fake.voicesChanged();
  second.play({text:passage, lang:'fr-FR'}, {slow:true});
  assert.equal(fake.utterances[1].voice.voiceURI, 'fr-fr');
  assert.equal(fake.utterances[1].rate, 0.55);
  unwatch();
  fake.voicesChanged();
  assert.deepEqual(notifications, [['fr-ca','fr-fr'], ['fr-fr']]);
});

test('question support keeps PRE_A1 and legacy defaults and fades progressively', () => {
  const task = {prompt:{text_lang:'fr',transcription_ru:'бонжур'},choices:[{text_lang:'fr',transcription_ru:'салю'}]};
  for (const level of ['PRE_A1', undefined]) {
    assert.deepEqual(questionSupport(level, task), {prompt:true, choices:true, canReveal:false});
  }
  assert.deepEqual(questionSupport('A1', task), {prompt:true, choices:false, canReveal:true});
  for (const level of ['A2','B1']) {
    assert.deepEqual(questionSupport(level, task), {prompt:false, choices:false, canReveal:true});
    assert.deepEqual(questionSupport(level, task, {revealed:true}), {prompt:true, choices:true, canReveal:false});
    assert.deepEqual(questionSupport(level, task, {graded:true}), {prompt:true, choices:true, canReveal:false});
  }
  assert.equal(questionSupport('B1', {prompt:task.prompt}, {promptVisible:false}).canReveal, false);
});

test('language support before an answer costs independence and after grading preserves the first result', async () => {
  const session = packages[0].sessions[0];
  const assisted = adapterFor(session);
  let view = await assisted.start();
  view = await assisted.help(input(view, {event_type:'help', help_kind:'language_support'}));
  assert.equal(view.presentation.help_used, true);
  view = await assisted.answer(input(view, {answer:correct(view.task)}));
  assert.equal(view.presentation.first_result.correct, true);
  assert.equal(view.presentation.first_result.score, 0);

  const independent = adapterFor(session);
  view = await independent.start();
  view = await independent.answer(input(view, {answer:correct(view.task)}));
  const first = view.presentation.first_result;
  view = await independent.help(input(view, {event_type:'help', help_kind:'language_support'}));
  assert.deepEqual(view.presentation.first_result, first);
  assert.equal(view.presentation.first_result.score, 1);
});

test('listening hides pronunciation even for beginners and audio-only vocabulary review', () => {
  const task = {skill:'listening', prompt:{text:'Какую букву назвали?',text_lang:'ru',audio:{text:'La lettre I.'}},
    choices:[{text:'I',text_lang:'fr',transcription_ru:'и'}]};
  for (const level of ['PRE_A1','A1','A2']) {
    assert.deepEqual(questionSupport(level,task),{prompt:false,choices:false,canReveal:true});
    assert.deepEqual(questionSupport(level,task,{revealed:true}),{prompt:true,choices:true,canReveal:false});
    assert.deepEqual(questionSupport(level,task,{graded:true}),{prompt:true,choices:true,canReveal:false});
  }
  const {skill,...review} = task;
  assert.equal(questionSupport('PRE_A1',review).choices,false);
});

test('guest topic training includes seen intros and attempts but not future material or review runs', () => {
  const snapshot = {id:'L1',level:'PRE_A1',tasks:[{id:'Q1',vocabulary_ids:['bonjour']},{id:'Q2',vocabulary_ids:['i']},{id:'Q3',vocabulary_ids:['m']}],
    introductions:[{before_task_id:'Q2',vocabulary_ids:['a','i']},{before_task_id:'Q3',vocabulary_ids:['m']}]};
  const state = {current_level:'PRE_A1',runs:{r:{kind:'daily',started_at:'2026-11-25T10:00:00Z',snapshot,
    presentations:[{presentation_id:'p1',first_result:{correct:false}},{presentation_id:'p2'},{presentation_id:'p3'}],introductions_seen:['p2']},
    review:{kind:'review',started_at:'2026-11-25T11:00:00Z',snapshot:{...snapshot,id:'review'}}}};
  assert.deepEqual(guestTrainingProgress(state),{completed:[],current_level:'PRE_A1',current:'L1',seen:['bonjour','a','i']});
  assert.deepEqual(guestTrainingProgress(null).seen,[]);
});
