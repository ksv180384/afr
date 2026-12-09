export async function readDialogueText(file) {
  const message = 'Нужен непустой текстовый файл UTF-8 длиной до 16 000 символов.';
  if (file.size > 64000) throw new Error(message);
  let text;
  try {
    text = new TextDecoder('utf-8', { fatal: true }).decode(await file.arrayBuffer()).replace(/\r\n?/g, '\n');
  } catch { throw new Error(message); }
  if (!text.trim() || text.includes('\0') || text.length > 16000) throw new Error(message);
  return text;
}

export function validDialogueTiming(timing) {
  const marks = timing?.word_starts_ms;
  return typeof timing?.text === 'string' && timing.text.length <= 16000
    && Array.isArray(marks) && marks.length <= 1000 && marks.every((ms, i) =>
      Number.isInteger(ms) && ms >= 0 && ms < 300000 && (!i || ms > marks[i - 1]));
}

// Editor MP3 downloads carry a single ID3v2.3 private frame.
async function mp3Tag(file) {
  const header = new Uint8Array(await file.slice(0, 20).arrayBuffer());
  if (header.length !== 20 || new TextDecoder().decode(header.slice(0, 4)) !== 'ID3\x03'
    || new TextDecoder().decode(header.slice(10, 14)) !== 'PRIV') return null;
  const frameSize = new DataView(header.buffer).getUint32(14);
  const tagSize = header.slice(6, 10).reduce((n, byte) => n * 128 + byte, 0);
  if (frameSize + 10 !== tagSize || frameSize > 100000 || tagSize + 10 >= file.size) return null;
  const payload = await file.slice(20, tagSize + 10).text();
  if (!payload.startsWith('afr.dialogue\0')) return null;
  try {
    const timing = JSON.parse(payload.slice('afr.dialogue\0'.length));
    if (validDialogueTiming(timing)) return { timing, offset: tagSize + 10 };
  } catch { /* Other private tags do not belong to this editor. */ }
  return null;
}

export async function readDialogueTiming(file) {
  const header = new TextDecoder().decode(await file.slice(0, 12).arrayBuffer());
  if (header.startsWith('ID3')) return (await mp3Tag(file))?.timing ?? null;
  if (!header.startsWith('RIFF') || !header.endsWith('WAVE')) return null;
  const bytes = await file.arrayBuffer();
  const view = new DataView(bytes);
  let latest = null;
  for (let offset = 12; offset + 8 <= bytes.byteLength;) {
    const size = view.getUint32(offset + 4, true);
    const end = offset + 8 + size;
    if (end > bytes.byteLength) return null;
    if (view.getUint32(offset) === 0x61667274 && size <= 100000) { // "afrt"
      try {
        const timing = JSON.parse(new TextDecoder().decode(new Uint8Array(bytes, offset + 8, size)));
        if (validDialogueTiming(timing)) latest = timing;
      } catch { return null; }
    }
    offset = end + size % 2;
  }
  return latest;
}

// Preserve the worker's compact format. Normalize other uploaded formats in the browser.
export async function dialogueAudioFile(file) {
  if (file.size > 32 * 1024 * 1024) throw new Error('Выберите запись размером до 32 МБ.');
  const offset = (await mp3Tag(file))?.offset ?? 0;
  const header = new Uint8Array(await file.slice(offset, offset + 4).arrayBuffer());
  if (header[0] === 255 && header[1] === 243 && (header[2] & 252) === 132 && (header[3] & 192) === 192) {
    const audio = file.slice(offset, file.size, 'audio/mpeg');
    const data = new Uint8Array(await audio.arrayBuffer());
    let end = 0;
    while (end + 4 <= data.length && data[end] === 255 && data[end + 1] === 243
      && (data[end + 2] & 252) === 132 && (data[end + 3] & 192) === 192) {
      end += 192 + ((data[end + 2] >> 1) & 1);
    }
    if (end === data.length) return audio;
  }
  const Context = window.OfflineAudioContext || window.webkitOfflineAudioContext;
  if (!Context) {
    if (/\.wav$/i.test(file.name)) return file;
    throw new Error('В этом браузере можно загрузить запись в формате PCM WAV.');
  }
  const decoded = await new Context(1, 1, 24000).decodeAudioData(await file.arrayBuffer());
  if (!decoded.duration || decoded.duration > 300) throw new Error('Диалог должен длиться не более 5 минут.');
  const rate = decoded.duration * 48000 + 44 <= 10 * 1024 * 1024 ? 24000 : 16000;
  const render = new Context(1, Math.ceil(decoded.duration * rate), rate);
  const source = render.createBufferSource();
  source.buffer = decoded;
  source.connect(render.destination);
  source.start();
  const samples = (await render.startRendering()).getChannelData(0);
  const bytes = new ArrayBuffer(44 + samples.length * 2);
  const view = new DataView(bytes);
  const tag = (offset, text) => new Uint8Array(bytes, offset, text.length).set(new TextEncoder().encode(text));
  tag(0, 'RIFF'); view.setUint32(4, bytes.byteLength - 8, true);
  tag(8, 'WAVEfmt '); view.setUint32(16, 16, true);
  view.setUint16(20, 1, true); view.setUint16(22, 1, true);
  view.setUint32(24, rate, true); view.setUint32(28, rate * 2, true);
  view.setUint16(32, 2, true); view.setUint16(34, 16, true);
  tag(36, 'data'); view.setUint32(40, samples.length * 2, true);
  for (let i = 0; i < samples.length; i++) {
    const sample = Math.max(-1, Math.min(1, samples[i]));
    view.setInt16(44 + i * 2, Math.round(sample * (sample < 0 ? 32768 : 32767)), true);
  }
  return new File([bytes], 'dialogue.wav', {type:'audio/wav'});
}
