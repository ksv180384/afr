const datePattern = /^(?:(\d{4})-)?(\d{2})-(\d{2})$/;
const labels = new Map([
  ['fr', 'french'], ['транскрипция', 'transcription'], ['перевод', 'translation'],
  ['рубрика', 'category'], ['ответ', 'answer'],
]);

function parseDate(value) {
  const match = datePattern.exec(value);
  if (!match) return null;
  const [, year, month, day] = match;
  const y = Number(year ?? 2000);
  const leap = y % 4 === 0 && (y % 100 !== 0 || y % 400 === 0);
  const days = [31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
  if (!y || !days[Number(month) - 1] || Number(day) < 1 || Number(day) > days[Number(month) - 1]) {
    throw new Error('В календаре нет даты ' + value + '.');
  }
  return month + '-' + day;
}

export function parsePostcard(name, text) {
  const lines = text.trim().split(/\r\n|\r|\n/);
  const fromName = parseDate(name.replace(/\.txt$/i, ''));
  const fromText = parseDate(lines[0].trim());
  if (fromName && fromText && fromName !== fromText) throw new Error('Даты в имени и в первой строке различаются.');
  if (!fromName && !fromText) throw new Error('Укажите дату в имени файла или в первой строке.');
  if (fromText) lines.shift();

  const fields = new Map();
  let field;
  for (const line of lines) {
    const header = /^\s*(FR|Транскрипция|Перевод|Рубрика|Ответ)\s*:\s*(.*)$/iu.exec(line);
    if (header) {
      field = labels.get(header[1].toLowerCase());
      if (fields.has(field)) throw new Error('Поле «' + header[1] + '» указано дважды.');
      fields.set(field, [header[2]]);
    } else if (field) {
      fields.get(field).push(line);
    } else if (line.trim()) {
      throw new Error('Начните раздел с подписи, например «FR:».');
    }
  }
  const card = { day_key: fromName || fromText };
  for (const [key, parts] of fields) card[key] = parts.join('\n').trim();
  for (const [key, label] of [['french', 'FR'], ['transcription', 'Транскрипция'], ['translation', 'Перевод']]) {
    if (!card[key]) throw new Error('Заполните поле «' + label + '».');
  }
  return card;
}

export async function preparePostcards(files) {
  const rows = [];
  const dates = new Map();
  for (const file of files) {
    if (!/\.txt$/i.test(file.name)) continue;
    const row = { name: file.webkitRelativePath || file.name };
    rows.push(row);
    try {
      if (file.size > 128 * 1024) throw new Error('Файл больше 128 КБ.');
      let text;
      try {
        text = new TextDecoder('utf-8', { fatal: true }).decode(await file.arrayBuffer());
      } catch {
        throw new Error('Не удалось прочитать файл. Сохраните его в UTF-8.');
      }
      row.card = parsePostcard(file.name, text);
      const key = row.card.day_key;
      if (dates.has(key)) {
        dates.get(key).error = row.error = 'Несколько файлов на дату ' + key + '. Оставьте один.';
      } else {
        dates.set(key, row);
      }
    } catch (error) {
      row.error = error.message;
    }
  }
  return rows;
}
