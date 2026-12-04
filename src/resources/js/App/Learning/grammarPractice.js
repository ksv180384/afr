import { normalizeAnswer } from './answerChecker.js';

export function grammarRound(rules) {
  const pool = rules.flatMap(rule => rule.examples.map((_, variant) => ({ rule, variant })));
  const round = [];
  while (round.length < 5 && pool.length) {
    const index = Math.floor(Math.random() * pool.length);
    round.push(pool.splice(index, 1)[0]);
  }
  return round;
}

export function reviewGrammarRound(difficult, previousRound = difficult) {
  const exampleOf = ({ rule, variant }) => rule.examples[variant];
  const seen = new Set(previousRound.map(exampleOf));
  // Rotating the variants gives each mistake a distinct alternative even if its entire rule was drawn.
  const review = difficult.map(({ rule, variant }) => ({ rule, variant: (variant + 1) % rule.examples.length }));
  const reserved = new Set(review.map(exampleOf));
  for (const item of review) {
    if (!seen.has(exampleOf(item))) continue;
    const fresh = item.rule.examples.findIndex(example => !seen.has(example) && !reserved.has(example));
    if (fresh >= 0) {
      item.variant = fresh;
      reserved.add(exampleOf(item));
    }
  }
  return review;
}

// Use the same task formats and answer checker as the daily practice player.
export function grammarTask({ rule, variant }) {
  const example = rule.examples[variant];
  // For a transformation, the text after the arrow is the sentence the learner completes.
  const phrase = example.prompt.split(' → ').at(-1);
  const completed_phrases = phrase.includes('___') ? [{ fr: phrase.replace('___', example.answer) }] : [];
  if (example.pieces) {
    const tokens = example.pieces.map((text, index) => ({ id: String(index), text }));
    return {
      type: 'word_order', tokens, accepted_orders: [tokens.map(token => token.id)],
      completed_phrases: [{ fr: example.answer }],
    };
  }
  if (rule.choices) {
    return {
      type: 'single_choice',
      choices: rule.choices.map(text => ({ id: normalizeAnswer(text), text, text_lang: 'fr' })),
      correct_choice_id: normalizeAnswer(example.answer),
      completed_phrases,
    };
  }
  return {
    type: 'short_answer', answer_lang: rule.mode === 'listen' ? null : 'fr',
    accepted_answers: [example.answer, ...(example.also ?? [])],
    completed_phrases,
  };
}
