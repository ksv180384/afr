// Keep punctuation and original line breaks outside the timed words.
export function dialogueTokens(text) {
  const words = /(^[^\S\r\n]*(?:[—–-][^\S\r\n]*)?(?:Léa|Lea|Paul)[^\S\r\n]*:)|[\p{L}\p{N}][\p{L}\p{M}\p{N}]*(?:[’'‑-][\p{L}\p{N}][\p{L}\p{M}\p{N}]*)*/gimu;
  const tokens = [];
  let end = 0;
  let index = 0;
  for (const match of text.matchAll(words)) {
    if (match.index > end) tokens.push({text:text.slice(end, match.index), index:-1});
    if (match[1]) tokens.push({text:match[0], index:-1, speaker:true});
    else tokens.push({text:match[0], index:index++});
    end = match.index + match[0].length;
  }
  if (end < text.length) tokens.push({text:text.slice(end), index:-1});
  return tokens;
}

// Older transcripts could have a time mark for the speaker's printed name.
export function spokenStarts(tokens, starts) {
  if (!starts.length || !tokens.some(token => token.speaker)) return starts;
  const named = tokens.filter(token => token.speaker || token.index >= 0);
  return named.length === starts.length ? starts.filter((_, i) => !named[i].speaker) : starts;
}

export function dialogueWordAt(starts, milliseconds) {
  let low = 0, high = starts.length;
  while (low < high) {
    const middle = Math.floor((low + high) / 2);
    if (starts[middle] <= milliseconds) low = middle + 1;
    else high = middle;
  }
  return low - 1;
}
