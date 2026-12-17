import test from 'node:test';
import assert from 'node:assert/strict';
import { webcrypto } from 'node:crypto';
import { accountBookmark } from '../../resources/js/App/Components/Books/accountBookmarks.js';

const book = { slug: 'test', chapters: [{ number: 1, ms: 90000 }] };
const previous = { number: 1, ms: 45000 };
const latest = { number: 1, ms: 10300 };
const key = 'afr:reading:12:test';

function browser(t, request) {
  const values = new Map([[key, JSON.stringify(previous)], ['afr:reading:guest:test', JSON.stringify(latest)]]);
  const backup = globalThis.fetch;
  globalThis.document = { cookie: 'XSRF-TOKEN=testing' };
  globalThis.localStorage = { getItem: k => values.get(k) ?? null, removeItem: k => values.delete(k) };
  globalThis.crypto ??= webcrypto;
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/books/test/bookmark');
    assert.equal(options.keepalive, true);
    assert.equal(options.headers['X-XSRF-TOKEN'], 'testing');
    return request(options.method, JSON.parse(options.body));
  };
  t.after(() => {
    delete globalThis.document;
    delete globalThis.localStorage;
    globalThis.fetch = backup;
  });
  return values;
}

const response = (revision, position, status = 200) =>
  ({ ok: status === 200, status, json: async () => ({ revision, position }) });

test('an old account bookmark is only removed after a successful import and guests stay separate', async t => {
  let online = false;
  const values = browser(t, (method, body) => {
    if (!online) throw new Error('offline');
    assert.equal(method, 'PUT');
    assert.equal(body.account, 12);
    assert.equal(body.revision, 0);
    assert.equal(body.ms, previous.ms);
    return response(1, previous);
  });
  const reader = accountBookmark(12, book);
  await reader.importPrevious();
  assert.ok(reader.error.value);
  assert.ok(values.has(key));
  online = true;
  await reader.importPrevious();
  assert.deepEqual(reader.mark.value, previous);
  assert.equal(values.has(key), false);
  assert.equal(values.has('afr:reading:guest:test'), true);
});

test('server state wins over local positions even after a deletion or a competing import', async t => {
  let writes = 0;
  const values = browser(t, () => { writes++; return response(2, latest, 409); });
  const removed = accountBookmark(12, { ...book, bookmark: { revision: 1, position: null } });
  await removed.importPrevious();
  assert.equal(writes, 0);
  assert.equal(removed.mark.value, null);
  assert.equal(values.has(key), false);
  values.set(key, JSON.stringify(previous));
  const other = accountBookmark(12, book);
  await other.importPrevious();
  assert.deepEqual(other.mark.value, latest);
  assert.equal(writes, 1);
  assert.equal(other.error.value, '');
  assert.equal(values.has(key), false);
});

test('delayed seek is coalesced, and a late response cannot undo deletion', async t => {
  const requests = [];
  browser(t, (method, body) => new Promise(resolve => requests.push({ method, body, resolve })));
  const reader = accountBookmark(12, book);
  reader.save(previous, { delayed: true });
  reader.save(latest, { delayed: true });
  const seek = reader.flush();
  const clear = reader.save(null);
  assert.equal(requests.length, 2);
  assert.equal(requests[0].body.ms, latest.ms);
  assert.equal(requests[1].method, 'DELETE');
  assert.equal(requests[0].body.writer, requests[1].body.writer);
  assert.ok(requests[1].body.sequence > requests[0].body.sequence);
  requests[1].resolve(response(2, null));
  await clear;
  requests[0].resolve(response(1, latest));
  await seek;
  assert.equal(reader.mark.value, null);
  assert.equal(reader.error.value, '');
});

test('a stale device adopts the newer position and signals the reader to pause', async t => {
  browser(t, () => response(3, latest, 409));
  const reader = accountBookmark(12, book);
  assert.equal(await reader.save(previous), false);
  assert.deepEqual(reader.mark.value, latest);
  assert.equal(reader.conflict.value, true);
});
