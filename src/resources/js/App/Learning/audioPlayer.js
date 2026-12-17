import { bindAudioVolume, siteVolume } from './audioVolume.js';

const frenchVoices = voices => voices.filter(({lang}) => /^fr(?:[-_]|$)/i.test(lang));
const voiceKey = voice => voice.voiceURI || voice.name + ':' + voice.lang;
const preferencesKey = 'practice-audio-preferences';

function readPreferences(env) {
  try {
    const {voice, pace, recordingVoice} = JSON.parse(env.localStorage?.getItem(preferencesKey) ?? '{}') ?? {};
    return {
      recordingVoice: recordingVoice === 'paul' ? 'paul' : 'lea',
      voice: typeof voice === 'string' ? voice : '',
      pace: pace === 'deliberate' ? 'deliberate' : 'normal',
    };
  } catch {
    return {voice: '', recordingVoice: 'lea', pace: 'normal'};
  }
}

export const createAudioPlayer = ({ environment = () => globalThis, resolveAsset = () => null, lookupRecording = null, timeoutMs = 10000 } = {}) => {
  let cancel = null;
  let currentPreferences;
  const preferences = () => currentPreferences ??= readPreferences(environment());
  const recordingUrl = files => files?.[preferences().recordingVoice] ?? files?.lea ?? files?.paul;
  const configure = next => {
    currentPreferences = {...preferences(), ...next};
    try { environment().localStorage?.setItem(preferencesKey, JSON.stringify(currentPreferences)); } catch {}
  };
  const watchVoices = callback => {
    const speech = environment().speechSynthesis;
    const notify = () => callback(frenchVoices(speech?.getVoices() ?? []).map(voice => ({id: voiceKey(voice), name: voice.name, lang: voice.lang})));
    speech?.addEventListener?.('voiceschanged', notify);
    notify();
    return () => speech?.removeEventListener?.('voiceschanged', notify);
  };
  const stop = () => { if (cancel) cancel(); cancel = null; };
  const play = (audio, { slow = false, preparedMedia = null, onState = () => {} } = {}) => {
    stop();
    const env = environment();
    const {voice: preferredVoice, pace} = preferences();
    const deliberate = pace === 'deliberate';
    let done = false;
    let media;
    let unbindVolume;
    let ownsSpeech = false;
    let timer;
    const finish = (state, message = '') => {
      if (done) return;
      done = true;
      unbindVolume?.();
      env.clearTimeout(timer);
      if (media) {
        media.onplaying = media.onended = media.onerror = media.onwaiting = media.onstalled = null;
        media.pause();
        if (media !== preparedMedia) { media.removeAttribute?.('src'); media.load?.(); }
      }
      if (ownsSpeech) env.speechSynthesis.cancel();
      cancel = null;
      onState({ state, message });
    };
    cancel = () => finish('idle');
    onState({ state: 'loading', message: '' });
    const failed = () => finish('error', 'Звук недоступен.');
    const recording = recordingUrl(audio?.recordings);
    if (audio?.asset_id || recording) {
      const url = audio?.asset_id ? resolveAsset(audio.asset_id) : recording;
      if (!url || !env.Audio) { failed(); return; }
      if (preparedMedia?.getAttribute('src') === url) {
        media = preparedMedia;
        if (media.currentTime) media.currentTime = 0;
      } else {
        media = new env.Audio(url);
        media.preload = 'none';
      }
      unbindVolume = bindAudioVolume(media, env);
      media.playbackRate = slow ? (deliberate ? 0.6 : 0.7) : (deliberate ? 0.85 : 1);
      media.onplaying = () => { if (!done) { env.clearTimeout(timer); onState({ state: 'playing', message: '' }); } };
      media.onended = () => finish('idle');
      media.onerror = failed;
      media.onwaiting = media.onstalled = () => { if (!done) { env.clearTimeout(timer); timer = env.setTimeout(failed, timeoutMs); } };
      timer = env.setTimeout(failed, timeoutMs);
      try { Promise.resolve(media.play()).catch(failed); } catch { failed(); }
      return;
    }
    const speech = env.speechSynthesis;
    if (!audio?.text || !speech || !env.SpeechSynthesisUtterance) { failed(); return; }
    const inventory = speech.getVoices();
    const language = (audio.lang || 'fr-FR').replace('_', '-');
    const primaryLanguage = language.split('-')[0].toLowerCase();
    const voices = inventory.filter(item => item.lang.split(/[-_]/)[0].toLowerCase() === primaryLanguage);
    const voice = voices.find(item => voiceKey(item) === preferredVoice)
      ?? voices.find(item => item.localService && item.lang.toLowerCase().replace('_', '-') === language.toLowerCase())
      ?? voices.find(item => item.localService)
      ?? voices.find(item => item.lang.toLowerCase().replace('_', '-') === language.toLowerCase())
      ?? voices.find(item => item.default) ?? voices[0];
    const missingVoice = () => finish('error', (primaryLanguage === 'fr' ? 'Французский голос недоступен.' : 'Голос для этого языка недоступен.') + ' Проверьте настройки синтеза речи на устройстве.');
    if (inventory.length && !voice) { missingVoice(); return; }

    // A mobile browser can require speak() to run during the tap, before voiceschanged.
    const utterance = new env.SpeechSynthesisUtterance(audio.text);
    const volume = siteVolume(env);
    utterance.volume = volume.value;
    utterance.lang = voice?.lang ?? language;
    if (voice) utterance.voice = voice;
    utterance.rate = slow ? (deliberate ? 0.55 : 0.65) : (deliberate ? 0.8 : 0.9);
    utterance.onstart = () => { if (!done) { env.clearTimeout(timer); onState({ state: 'playing', message: '' }); } };
    utterance.onend = () => { ownsSpeech = false; finish('idle'); };
    utterance.onerror = ({ error } = {}) => {
      ownsSpeech = false;
      if (error === 'language-unavailable' || error === 'voice-unavailable') missingVoice();
      else failed();
    };
    timer = env.setTimeout(failed, timeoutMs);
    ownsSpeech = true;
    if (volume.value) unbindVolume = volume.subscribe(level => { if (!level) stop(); });
    try { speech.speak(utterance); } catch { failed(); }
  };
  return { play, stop, preferences, configure, watchVoices, lookupRecording, recordingUrl };
};
