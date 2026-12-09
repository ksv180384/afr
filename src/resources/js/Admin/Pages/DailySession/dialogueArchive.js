import { BlobReader, BlobWriter, TextWriter, ZipReader } from '@zip.js/zip.js';
import { validDialogueTiming } from './dialogueAudioFile.js';

export async function openDialogueArchive(file) {
  const reader = new ZipReader(new BlobReader(file), { useWebWorkers: false, checkSignature: true });
  try {
    const entries = new Map();
    for await (const entry of reader.getEntriesGenerator()) {
      if (entry.directory) continue;
      if (entries.has(entry.filename)) throw new Error('В ZIP есть повторяющиеся имена файлов.');
      entries.set(entry.filename, entry);
    }
    const files = [];
    for (const [name, audio] of entries) {
      if (!/^[\w-]+\.(wav|mp3)$/i.test(name)) continue;
      const metadata = entries.get(name.slice(0, -4) + '.json');
      files.push({
        name, size: audio.uncompressedSize,
        async readTiming() {
          if (audio.encrypted || audio.uncompressedSize > 10 * 1024 * 1024) throw new Error('Запись недоступна или превышает 10 МБ.');
          if (!metadata || metadata.encrypted || metadata.uncompressedSize > 100000) throw new Error('В ZIP нет корректного описания этой записи.');
          const timing = JSON.parse(await metadata.getData(new TextWriter()));
          if (!validDialogueTiming(timing)) throw new Error('Некорректный текст или метки подсветки в ZIP.');
          return timing;
        },
        async loadAudio() {
          return audio.getData(new BlobWriter(/\.mp3$/i.test(name) ? 'audio/mpeg' : 'audio/wav'));
        },
      });
    }
    if (!files.length) throw new Error('В архиве нет готовых диалогов. Выберите ZIP из редактора.');
    return { files, close: () => reader.close() };
  } catch (error) {
    await reader.close();
    throw error;
  }
}
