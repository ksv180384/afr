import { computed, onScopeDispose, ref, shallowRef } from 'vue';

export function useWordRounds(fetchBatch, onBatch) {
  const words = shallowRef([]);
  const index = ref(0);
  const round = ref(0);
  const current = computed(() => words.value[index.value]);
  const loading = ref(false);
  const error = ref('');
  let pending = null;
  let ready = null;
  let closed = false;
  onScopeDispose(() => { closed = true; ready = null; });

  function prefetchIfNeeded() {
    if (index.value < words.value.length - 2 || !words.value.length || pending || ready) return;
    pending = fetchBatch().then(batch => {
      if (!closed) ready = batch;
      return batch;
    }).catch(() => null);
  }

  function begin(batch) {
    pending = null;
    ready = null;
    words.value = batch.words;
    index.value = 0;
    round.value++;
    onBatch(batch.dictionary);
    if (!words.value.length) {
      error.value = batch.dictionary.source === 'difficult'
        ? 'В личном словаре пока нет слов с отметкой «Сложное».'
        : 'Пока нет слов для тренировки.';
    }
    prefetchIfNeeded();
  }

  async function loadRound() {
    if (loading.value || closed) return;
    error.value = '';
    if (ready) {
      begin(ready);
      return;
    }
    loading.value = true;
    try {
      let batch = await pending;
      if (!batch && !closed) batch = await fetchBatch();
      if (!closed) begin(batch);
    } catch {
      words.value = [];
      pending = null;
      error.value = 'Не удалось загрузить слова. Попробуйте ещё раз.';
    } finally {
      loading.value = false;
    }
  }

  function advance() {
    if (loading.value || !current.value) return;
    if (index.value + 1 === words.value.length) return loadRound();
    index.value++;
    prefetchIfNeeded();
  }

  return { words, index, round, current, loading, error, loadRound, advance };
}
