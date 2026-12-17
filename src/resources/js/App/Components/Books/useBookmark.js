import { onBeforeUnmount, onMounted, shallowRef } from 'vue';
import { accountBookmark } from './accountBookmarks.js';
import { readingFor, readingKey, remember } from './reading.js';

export function useBookmark(userId, book) {
  if (userId) {
    const entry = accountBookmark(userId, book);
    onMounted(entry.importPrevious);
    return entry;
  }

  const mark = shallowRef(null);
  const error = shallowRef('');
  const refresh = () => { mark.value = readingFor(userId, book); };
  function onStorage({ key }) {
    if (key === null || key === readingKey(userId, book.slug) || key === readingKey(userId)) refresh();
  }
  onMounted(() => {
    refresh();
    window.addEventListener('storage', onStorage);
    window.addEventListener('pageshow', refresh);
  });
  onBeforeUnmount(() => {
    window.removeEventListener('storage', onStorage);
    window.removeEventListener('pageshow', refresh);
  });

  function save(position) {
    if (!remember(userId, book.slug, position)) {
      error.value = 'Не удалось изменить закладку. Хранилище браузера недоступно.';
      return false;
    }
    error.value = '';
    mark.value = position;
    return true;
  }
  return { mark, save, error, conflict: shallowRef(false), flush: () => {} };
}
