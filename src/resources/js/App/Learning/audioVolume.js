// The file player and karaoke already store a fraction between 0 and 1 here.
const key = 'player-volume';
const previousKey = 'player-volume-before-mute';
const controls = new WeakMap();

function parseVolume(raw) {
  const value = Number(raw);
  return raw != null && String(raw).trim() && Number.isFinite(value) && value >= 0 && value <= 1 ? value : 1;
}

export function siteVolume(env = globalThis) {
  if (controls.has(env)) return controls.get(env);
  function read(name) {
    try { return parseVolume(env.localStorage?.getItem(name)); }
    catch { return 1; }
  }

  let value = read(key);
  let previous = value || read(previousKey) || 1;
  const listeners = new Set();

  function update(next, persist) {
    if (value === next) return;
    if (value > 0) previous = value;
    value = next;
    if (persist) {
      try {
        if (!value) env.localStorage?.setItem(previousKey, String(previous));
        env.localStorage?.setItem(key, String(value));
      } catch { /* Keep the setting in memory if storage is unavailable. */ }
    }
    for (const listener of listeners) listener(value);
  }

  const control = {
    get value() { return value; },
    get unmutedValue() { return value || previous; },
    set(next) {
      if (Number.isFinite(next)) update(Math.max(0, Math.min(1, next)), true);
    },
    toggle() { update(value ? 0 : previous, true); },
    subscribe(listener) {
      listeners.add(listener);
      listener(value);
      return () => listeners.delete(listener);
    },
  };
  env.addEventListener?.('storage', event => {
    if (event.key === key || event.key === null) update(read(key), false);
  });
  controls.set(env, control);
  return control;
}

// Some mobile browsers always report volume = 1. Use one output for local recordings
// in those browsers. A media element can only be attached to a Web Audio source once.
const outputs = new WeakMap();
const sources = new WeakMap();

function bindGain(media, env, control) {
  const AudioContext = env.AudioContext || env.webkitAudioContext;
  if (!AudioContext) return;

  let active = true;
  async function connect() {
    try {
      const url = media.currentSrc || media.src;
      if (!url || new URL(url, env.location.href).origin !== env.location.origin) return;
      if (!outputs.has(env)) {
        const context = new AudioContext();
        const gain = context.createGain();
        gain.connect(context.destination);
        control.subscribe(value => { gain.gain.value = value; });
        outputs.set(env, { context, gain });
      }
      const { context, gain } = outputs.get(env);
      // Leave normal playback intact until the browser allows Web Audio.
      if (context.state !== 'running') await context.resume();
      if (!active || context.state !== 'running') return;
      if (!sources.has(media)) sources.set(media, context.createMediaElementSource(media));
      sources.get(media).connect(gain);
    } catch { /* Native mute remains available when Web Audio is blocked. */ }
  }

  media.addEventListener('play', connect);
  connect();
  return () => {
    active = false;
    media.removeEventListener('play', connect);
    sources.get(media)?.disconnect();
  };
}

export function bindAudioVolume(media, env = globalThis) {
  const control = siteVolume(env);
  let fixedVolume = sources.has(media);
  let disconnect;
  const unsubscribe = control.subscribe(value => {
    // Native controls need a non-zero volume for their unmute button.
    const level = media.controls ? control.unmutedValue : value;
    if (!value) media.muted = true;
    if (!fixedVolume && media.volume !== level) {
      try { media.volume = level; }
      catch { /* Read-only volume. */ }
      fixedVolume = media.volume === 1 && level < 1;
    }
    if (fixedVolume && !disconnect) disconnect = bindGain(media, env, control);
    if (value && media.muted) media.muted = false;
  });
  const changed = () => control.set(media.muted ? 0 : fixedVolume ? control.unmutedValue : media.volume);
  if (media.controls) media.addEventListener('volumechange', changed);
  return () => {
    unsubscribe();
    disconnect?.();
    media.removeEventListener?.('volumechange', changed);
  };
}
