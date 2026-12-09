import { dialogueTokens, spokenStarts } from '../../../App/Learning/dialogueTiming.js';
import { readDialogueText, readDialogueTiming } from './dialogueAudioFile.js';

export async function planDialogueImport(files, lessons) {
  const byCode = new Map(lessons.map(lesson => [lesson.external_id.toUpperCase(), lesson]));
  const groups = new Map();
  for (const file of files) {
    const dot = file.name.lastIndexOf('.');
    const code = (dot < 0 ? file.name : file.name.slice(0, dot)).toUpperCase();
    const extension = dot < 0 ? '' : file.name.slice(dot + 1).toLowerCase();
    if (!groups.has(code)) groups.set(code, { code, lesson: byCode.get(code), names: [], state: 'ready' });
    const row = groups.get(code);
    row.names.push(file.name);
    const kind = extension === 'txt' ? 'script' : 'audio';
    if (!['wav', 'mp3', 'm4a', 'ogg', 'txt'].includes(extension)) row.problem = 'Неизвестный формат файла.';
    else if (!row.lesson) row.problem = 'Занятие с таким кодом не найдено.';
    else if (row[kind]) row.problem = 'Оставьте одну запись и один текст на занятие.';
    else row[kind] = file;
  }
  for (const row of groups.values()) {
    if (row.problem) continue;
    try {
      if (row.audio?.size > 32 * 1024 * 1024) throw new Error('Запись должна быть до 32 МБ.');
      const timing = row.audio && await (row.audio.readTiming ? row.audio.readTiming() : readDialogueTiming(row.audio));
      const embeddedText = timing?.text.replace(/\r\n?/g, '\n').trim();
      row.text = row.script ? (await readDialogueText(row.script)).trim() : embeddedText;
      if (!row.text) throw new Error('Добавьте TXT с тем же именем, что и запись.');
      if (embeddedText && row.text !== embeddedText) throw new Error('Текст в записи и TXT различается. Выберите нужную версию.');
      const tokens = dialogueTokens(row.text);
      const words = tokens.filter(token => token.index >= 0).length;
      if (!words || words > 1000) throw new Error('В диалоге должно быть от 1 до 1000 слов.');
      row.starts = spokenStarts(tokens, timing?.word_starts_ms ?? []);
      if (row.starts.length && row.starts.length !== words) throw new Error('Число меток записи не совпадает с числом слов.');
      row.expectedRevision = row.lesson.dialogue_revision;
    } catch (error) {
      row.problem = error.message;
    }
  }
  return [...groups.values()];
}
