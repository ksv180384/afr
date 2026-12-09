const lines = text => text.split(/\r?\n/).map(line => line.trim()).filter(Boolean);

export function exampleDraft(example = {}) {
  return {
    prompt: example.prompt ?? '', answer: example.answer ?? '',
    arrange: Boolean(example.pieces), pieces: (example.pieces ?? []).join('\n'),
    also: (example.also ?? []).join('\n'), lineup: (example.lineup ?? []).join('\n'),
    recording: example.recording ?? '',
  };
}

export function ruleDraft(rule = {}) {
  return {
    instruction: rule.instruction ?? '', explanation: rule.explanation ?? '', hint: rule.hint ?? '',
    kind: rule.mode === 'listen' ? 'listen' : rule.choices ? 'choice' : 'input',
    choices: (rule.choices ?? []).join('\n'),
    examples: (rule.examples ?? [{}]).map(exampleDraft),
  };
}

export function packRule(draft) {
  const rule = { instruction: draft.instruction, explanation: draft.explanation };
  if (draft.hint.trim()) rule.hint = draft.hint;
  if (draft.kind === 'listen') rule.mode = 'listen';
  if (draft.kind === 'choice') rule.choices = lines(draft.choices);
  rule.examples = draft.examples.map(item => {
    const example = { prompt: item.prompt, answer: item.answer };
    if (draft.kind === 'input' && item.arrange) {
      example.pieces = lines(item.pieces);
      example.answer = example.pieces.join(' ');
    } else if (draft.kind !== 'choice' && item.also.trim()) {
      example.also = lines(item.also);
    }
    if (draft.kind === 'listen' && item.recording) example.recording = item.recording;
    if (item.lineup.trim()) example.lineup = lines(item.lineup);
    return example;
  });
  return rule;
}
