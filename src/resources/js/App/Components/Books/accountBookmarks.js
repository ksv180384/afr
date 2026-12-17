import { shallowRef } from 'vue';
import { readingFor, remember, validPosition } from './reading.js';

// Share pending writes across Inertia navigation, never across SSR requests.
const sessions = new Map();

function writerId() {
  return Array.from(crypto.getRandomValues(new Uint8Array(16)), n => n.toString(16).padStart(2, '0')).join('');
}

async function send(account, slug, position, revision, writer, sequence) {
  const token = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1];
  const response = await fetch('/books/' + slug + '/bookmark', {
    method: position ? 'PUT' : 'DELETE',
    headers: {
      'Content-Type': 'application/json', Accept: 'application/json',
      'X-XSRF-TOKEN': decodeURIComponent(token || ''),
    },
    body: JSON.stringify({ account, revision, writer, sequence, ...position }),
    keepalive: true,
    redirect: 'error',
  });
  if (!response.ok && response.status !== 409) throw new Error('Bookmark request failed');
  return { state: await response.json(), conflict: response.status === 409 };
}

function createBookmark(account, book) {
  const mark = shallowRef(null);
  const error = shallowRef('');
  const conflict = shallowRef(false);
  let confirmed = { revision: 0, position: null };
  let writer, timer, pending = false, sequence = 0;

  function receive(state) {
    if (!state || state.revision <= confirmed.revision) return;
    confirmed = state;
    if (!pending) mark.value = validPosition(book, state.position);
  }

  async function commit(position, order, importing) {
    try {
      writer ??= writerId();
      const result = await send(account, book.slug, position, confirmed.revision, writer, order);
      receive(result.state);
      if (order !== sequence) return false;
      pending = false;
      mark.value = validPosition(book, confirmed.position);
      if (result.conflict && !importing) {
        conflict.value = true;
        error.value = 'Закладка изменена на другом устройстве. Откройте «Книги», чтобы продолжить с нового места.';
        return false;
      }
      error.value = '';
      return true;
    } catch {
      if (order === sequence) {
        pending = false;
        mark.value = validPosition(book, confirmed.position);
        error.value = 'Не удалось сохранить закладку в аккаунте. Проверьте подключение и повторите попытку.';
      }
      return false;
    }
  }

  function flush() {
    if (!timer) return;
    clearTimeout(timer);
    timer = null;
    return commit(mark.value, sequence, false);
  }

  function save(position, { delayed = false, importing = false } = {}) {
    clearTimeout(timer);
    timer = null;
    sequence++;
    pending = true;
    conflict.value = false;
    mark.value = position;
    if (delayed) {
      // Collapse slider drags into one write. Pause and page exit flush immediately.
      timer = setTimeout(flush, 400);
      return;
    }
    return commit(position, sequence, importing);
  }

  async function importPrevious() {
    const previous = readingFor(account, book);
    if (!previous || pending) return;
    if (confirmed.revision || await save(previous, { importing: true })) {
      remember(account, book.slug, null);
    }
  }

  return { mark, error, conflict, save, flush, receive, importPrevious };
}

export function accountBookmark(account, book) {
  const key = account + ':' + book.slug;
  const entry = sessions.get(key) ?? createBookmark(account, book);
  if (typeof window !== 'undefined') sessions.set(key, entry);
  entry.receive(book.bookmark);
  return entry;
}

export async function refreshCatalog(account, books) {
  try {
    const response = await fetch('/books/bookmarks', { headers: { Accept: 'application/json' }, cache: 'no-store' });
    if (!response.ok) return;
    const data = await response.json();
    if (data.account !== account) return;
    for (const book of books) {
      sessions.get(account + ':' + book.slug)?.receive(data.bookmarks[book.slug]);
    }
  } catch { /* Keep the last confirmed state while the connection is unavailable. */ }
}
