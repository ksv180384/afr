export function searchText(value) {
  return String(value ?? '').toLowerCase().normalize('NFD').replace(/\p{M}/gu, '')
    .replaceAll('œ', 'oe').replace(/[’']/g, '').trim();
}

export function audioSummary(chapters) {
  return chapters.reduce((sum, chapter) => ({
    ms: sum.ms + (chapter.ms || 0),
    count: sum.count + (chapter.count || 0),
    recorded: sum.recorded + (chapter.recorded || 0),
    drafts: sum.drafts + Number(Boolean(chapter.draft)),
  }), {ms:0, count:0, recorded:0, drafts:0});
}

export function missingFields(row) {
  const missing = [];
  if (!row.fr?.trim()) missing.push('оригинал');
  if (!row.translation?.trim()) missing.push('перевод');
  if (!row.transcription?.trim()) missing.push('произношение');
  if (!row.take) missing.push('аудио');
  if (row.notes.some(n => !n.phrase?.trim() || !n.body?.trim() || !row.fr.includes(n.phrase))) missing.push('сноски');
  return missing;
}

export function sentence(fr = '', paragraph = true) {
  return {fr, paragraph, voice:'lea', translation:'', transcription:'', notes:[]};
}

export function invalidateTake(row) {
  delete row.take;
  delete row.starts;
  delete row.ms;
}

export function splitBook(text) {
  const chapters = [];
  const splitter = new Intl.Segmenter('fr', {granularity:'sentence'});
  let current = null;
  for (const raw of text.split(/\r?\n/)) {
    const line = raw.trim();
    if (!line) continue;
    if (/^(?:#{1,3}\s+|(?:chapitre|partie|livre|глава)\s+(?:\d+|[ivxlcdm]+|premier|première)(?=\s|[.:—-]|$))/iu.test(line)) {
      current = {chapter:line.replace(/^#+\s+/, ''), sentences:[]};
      chapters.push(current);
      continue;
    }
    if (!current) {
      current = {chapter:'Глава 1', sentences:[]};
      chapters.push(current);
    }
    for (const {segment, index} of splitter.segment(line)) {
      if (segment.trim()) current.sentences.push(sentence(segment.trim(), !index));
    }
  }
  return chapters.filter(c => c.sentences.length);
}
