import { normalizeAnswer } from './answerChecker.js';

export const frenchSpeech = text => text ? {text, lang:'fr-FR'} : null;

export function pronunciationSolution(task) {
  if (task?.type === 'word_order' && task.accepted_orders) {
    return {accepted_orders:task.accepted_orders, completed_phrases:task.completed_phrases};
  }
  if (task?.choices && task.correct_choice_id) {
    return {choice_id:task.correct_choice_id, completed_phrases:task.completed_phrases};
  }
  return null;
}

const asksForHeardPhraseMeaning = task => [task?.instruction, task?.prompt?.text].some(text =>
  /(?:про|по)слушайте фразу[.!?]?\s*что она значит[?!.]?/iu.test(text ?? ''));

function frenchPrompt(prompt) {
  const audio = prompt?.audio;
  if ((audio?.text || audio?.asset_id) && /^fr(?:[-_]|$)/i.test(audio.lang || 'fr')) return audio;
  return prompt?.text_lang === 'fr' ? frenchSpeech(prompt.text) : null;
}

function vocabularyEquivalent(task, russian, vocabulary) {
  const ids = new Set([...(task.vocabulary_ids ?? []), ...(task.assessed_vocabulary_ids ?? [])]);
  const target = normalizeAnswer(russian);
  const matches = new Set();
  for (const word of vocabulary) {
    if (ids.size && !ids.has(word.id)) continue;
    const meanings = Array.isArray(word.ru) ? word.ru : [word.ru];
    if (word.fr && meanings.some(meaning => meaning && normalizeAnswer(meaning) === target)) matches.add(word.fr);
    if (word.example?.fr && word.example.ru && normalizeAnswer(word.example.ru) === target) matches.add(word.example.fr);
  }
  return matches.size === 1 ? frenchSpeech([...matches][0]) : null;
}

export function choicePronunciation(task, choice, vocabulary = [], solution = null) {
  const source = frenchPrompt(task.prompt);
  if (source && asksForHeardPhraseMeaning(task)) return source;
  if (choice.text_lang === 'fr') return frenchSpeech(choice.text);
  if (choice.text_lang !== 'ru') return null;
  if (solution?.completed_phrases?.length === 1) return frenchSpeech(solution.completed_phrases[0].fr);

  // In a translation exercise the original recording is the French version of the answer.
  const directions = [task.instruction, task.prompt?.text_lang === 'ru' && task.prompt.text].filter(Boolean).join(' ');
  if (source && /по-русски|выберите перевод|что (?:она |это )?значит/iu.test(directions)) return source;
  const equivalent = vocabularyEquivalent(task, choice.text, vocabulary);
  if (equivalent) return equivalent;
  // A vocabulary review can use a paraphrased Russian meaning for the displayed French entry.
  if (source && /выберите значение|верный пересказ|пересказ соответствует услышанному сообщению/iu.test(directions)) return source;
  const promptText = source?.text && normalizeAnswer(source.text);
  if (promptText && vocabulary.some(word => word.fr && normalizeAnswer(word.fr) === promptText)) return source;
  return null;
}
