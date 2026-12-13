import { guestWordSource } from './guestVocabulary.js';

function shuffled(values) {
  const result = [...values];
  for (let i = result.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [result[i], result[j]] = [result[j], result[i]];
  }
  return result;
}

export function guestWordDictionary(state) {
  if (!state || state.bound_user_id != null || state.sync?.owner_user_id != null) return null;
  if (!Object.keys(state.vocabulary).length) return null;
  return { guestId: state.guest_id, source: state.word_exercise_dictionary ?? 'personal' };
}

export function guestWordPreview(state, previous, limit = 7) {
  const dictionary = guestWordDictionary(state);
  if (!dictionary) return null;
  const eligible = Object.values(state.vocabulary).filter(word => dictionary.source !== 'difficult' || word.is_difficult);
  const retained = previous?.guestId === dictionary.guestId && previous.source === dictionary.source
    ? previous.words.map(word => state.vocabulary[word.id]).filter(word => eligible.includes(word)).slice(0, limit) : [];
  if (retained.length < limit && dictionary.source !== 'site') {
    const remaining = eligible.filter(word => !retained.includes(word));
    retained.push(...shuffled(remaining).slice(0, limit - retained.length));
  }
  const words = retained.map(word => {
    const entry = guestWordSource(word);
    return { id: word.id, word: entry.fr, translation: entry.ru.join(' / '), transcription: entry.transcription_ru };
  });
  return { ...dictionary, words };
}

export function saveGuestWordSource(repository, guestId, source) {
  return repository.mutate(state => {
    if (guestWordDictionary(state)?.guestId === guestId && guestId != null) {
      state.word_exercise_dictionary = source;
    }
    return guestWordPreview(state);
  }, { profile: true });
}

export function listeningQuestions(words) {
  return words.map(answer => {
    const options = new Map([[answer.translation, answer]]);
    for (const word of words) {
      if (word.word !== answer.word && !options.has(word.translation)) options.set(word.translation, word);
    }
    options.delete(answer.translation);
    const alternatives = shuffled(options.values()).slice(0, 4);
    return { answer, answer_options: shuffled([answer, ...alternatives]) };
  });
}
