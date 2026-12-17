import test from 'node:test';
import assert from 'node:assert/strict';
import { bindAudioVolume, siteVolume } from '../../resources/js/App/Learning/audioVolume.js';
import { createAudioPlayer } from '../../resources/js/App/Learning/audioPlayer.js';

function browser(storage = new Map()) {
  return Object.assign(new EventTarget(), {
    localStorage: { getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value) },
    setTimeout, clearTimeout,
  });
}

test('existing player levels survive migration, mute, reload and unmute', () => {
  const storage = new Map([['player-volume', '0.37']]);
  const first = siteVolume(browser(storage));
  assert.equal(first.value, 0.37);
  first.set(0.65);
  first.toggle();
  const next = siteVolume(browser(storage));
  assert.equal(next.value, 0);
  next.toggle();
  assert.equal(next.value, 0.65);
  assert.equal(storage.get('player-volume'), '0.65');
});

test('invalid or blocked storage cannot break playback', () => {
  for (const raw of [null, '', 'not a number', '1.3', '-1']) {
    assert.equal(siteVolume(browser(new Map([['player-volume', raw]]))).value, 1);
  }
  const env = browser();
  Object.defineProperty(env, 'localStorage', { get() { throw new Error('denied'); } });
  const control = siteVolume(env);
  control.set(0.45);
  control.set(NaN);
  assert.equal(siteVolume(env).value, 0.45);
  control.set(-1);
  assert.equal(control.value, 0);
  control.toggle();
  assert.equal(control.value, 0.45);
  control.set(2);
  assert.equal(control.value, 1);
});

test('active media follow storage events and native controls, including muted on load', () => {
  const env = browser();
  const book = { volume: 1 };
  const disconnect = bindAudioVolume(book, env);
  env.localStorage.setItem('player-volume', '0.32');
  env.dispatchEvent(Object.assign(new Event('storage'), { key: 'player-volume' }));
  assert.equal(book.volume, 0.32);
  siteVolume(env).toggle();
  const native = Object.assign(new EventTarget(), { controls: true, volume: 1 });
  const stop = bindAudioVolume(native, env);
  assert.equal(native.muted, true);
  native.muted = false;
  native.dispatchEvent(new Event('volumechange'));
  assert.equal(book.volume, 0.32);
  native.volume = 0.55;
  native.dispatchEvent(new Event('volumechange'));
  assert.equal(book.volume, 0.55);
  disconnect();
  native.muted = true;
  native.dispatchEvent(new Event('volumechange'));
  assert.equal(siteVolume(env).value, 0);
  assert.equal(book.volume, 0.55);
  stop();
  native.muted = false;
  native.dispatchEvent(new Event('volumechange'));
  assert.equal(siteVolume(env).value, 0);
});

test('dictionary and practice recordings track live changes only while active', () => {
  const env = browser();
  const played = [];
  env.Audio = class {
    constructor(url) { this.src = url; }
    getAttribute(key) { return this[key]; }
    play() { played.push(this); this.onplaying(); }
    pause() {}
  };
  const player = createAudioPlayer({ environment: () => env, resolveAsset: id => '/' + id });
  const preparedMedia = new env.Audio('/word');
  const volume = siteVolume(env);
  volume.set(0.42);
  player.play({ recordings: { lea: '/word' } }, { preparedMedia });
  assert.equal(played[0], preparedMedia);
  assert.equal(preparedMedia.volume, 0.42);
  volume.set(0.18);
  assert.equal(preparedMedia.volume, 0.18);
  preparedMedia.onended();
  player.play({ asset_id: 'lesson' }, { slow: true });
  assert.equal(played[1].volume, 0.18);
  assert.equal(played[1].playbackRate, 0.7);
  volume.toggle();
  assert.equal(played[1].volume, 0);
  assert.equal(preparedMedia.volume, 0.18);
  player.stop();
  volume.toggle();
  assert.equal(played[1].volume, 0);
});

test('speech uses site volume and stops on mute without losing voice or pace', () => {
  const env = browser();
  const spoken = [];
  let cancelled = 0;
  const french = { lang: 'fr-FR', voiceURI: 'fr' };
  env.speechSynthesis = { getVoices: () => [french], speak: u => spoken.push(u), cancel: () => cancelled++ };
  env.SpeechSynthesisUtterance = class {};
  const player = createAudioPlayer({ environment: () => env });
  player.configure({ pace: 'deliberate', voice: 'fr' });
  const volume = siteVolume(env);
  volume.set(0.4);
  player.play({ text: 'Bonjour' });
  assert.equal(spoken[0].volume, 0.4);
  volume.toggle();
  assert.equal(cancelled, 1);
  volume.set(0.2);
  player.play({ text: 'Salut' });
  assert.equal(spoken[1].volume, 0.2);
  assert.equal(spoken[1].voice, french);
  assert.equal(spoken[1].rate, 0.8);
  player.stop();
});

test('fixed-volume devices share one local output and reuse the source for preloaded words', () => {
  const env = browser();
  env.location = new URL('https://example.test/books');
  const volume = siteVolume(env);
  const gains = [];
  let created = 0;
  let attached = false;
  env.AudioContext = class {
    state = 'running';
    createGain() {
      const gain = {};
      gains.push(gain);
      return { gain, connect() {} };
    }
    createMediaElementSource() {
      created++;
      return { connect() { attached = true; }, disconnect() { attached = false; } };
    }
  };
  const recording = src => Object.defineProperty(Object.assign(new EventTarget(), { src }), 'volume', { get: () => 1 });
  const word = recording('/word.mp3');
  const release = bindAudioVolume(word, env);
  assert.equal(gains.length, 0);
  volume.set(0.35);
  assert.equal(gains[0].value, 0.35);
  assert.equal(attached, true);
  release();
  assert.equal(attached, false);
  volume.set(1);
  const stop = bindAudioVolume(word, env);
  assert.equal(attached, true);
  assert.equal(created, 1);
  volume.toggle();
  assert.equal(gains[0].value, 0);
  assert.equal(word.muted, true);
  stop();
  volume.set(0.6);
  bindAudioVolume(recording('https://elsewhere.test/music.mp3'), env)();
  assert.equal(created, 1);
  bindAudioVolume(recording('/chapter.mp3'), env)();
  assert.equal(gains.length, 1);
  assert.equal(created, 2);
});
