// The practice media library stores PCM WAV. Decode other formats in the editor
// so the production host only needs the existing upload and streaming endpoints.
export async function dialogueAudioFile(file) {
  if (file.size > 32 * 1024 * 1024) throw new Error('Выберите запись размером до 32 МБ.');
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
