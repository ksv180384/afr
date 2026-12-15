import assert from 'node:assert/strict';
import test from 'node:test';
import axios from 'axios';
import { createPinia } from 'pinia';
import { useDailyPostcardStore } from '../../resources/js/App/Store/dailyPostcard.js';

function setup(t, respond) {
  globalThis.route = (name, { day }) => {
    assert.equal(name, 'postcards.show');
    return day;
  };
  t.after(() => { delete globalThis.route; });
  const get = t.mock.method(axios, 'get', respond);
  const app = createPinia();
  return { app, store: useDailyPostcardStore(app), get };
}

function mockStorage(t, storage) {
  const original = Object.getOwnPropertyDescriptor(globalThis, 'localStorage');
  Object.defineProperty(globalThis, 'localStorage', { configurable: true, value: storage });
  t.after(() => {
    if (original) Object.defineProperty(globalThis, 'localStorage', original);
    else delete globalThis.localStorage;
  });
}

test('only opening a loaded card saves the local date, including its year', async t => {
  const saved = new Map();
  mockStorage(t, {
    getItem: key => saved.get(key) ?? null,
    setItem: (key, value) => saved.set(key, value),
  });
  const { store, app } = setup(t, async day => ({ data: { postcard: { day_key: day } } }));
  const pending = store.load('12-31', 2026);
  store.markOpened();
  await pending;
  assert.equal(saved.size, 0);
  assert.equal(store.opened, false);
  store.markOpened();
  assert.equal(useDailyPostcardStore(app).opened, true);
  assert.deepEqual([...saved.values()], ['2026-12-31']);

  const reloaded = useDailyPostcardStore(createPinia());
  await reloaded.load('12-31', 2026);
  assert.equal(reloaded.opened, true);
  await reloaded.load('01-01', 2027);
  assert.equal(reloaded.opened, false);
  await store.load('12-31', 2027);
  assert.equal(store.opened, false);
  store.markOpened();
  assert.deepEqual([...saved.values()], ['2027-12-31']);
});

test('blocked storage keeps the opened state in memory until the day changes', async t => {
  const blocked = () => { throw new Error('Storage disabled'); };
  mockStorage(t, { getItem: blocked, setItem: blocked });
  const { store, app } = setup(t, async day => ({ data: { postcard: { day_key: day } } }));
  await store.load('02-28', 2028);
  store.markOpened();
  const nextHeader = useDailyPostcardStore(app);
  await nextHeader.load('02-28', 2028);
  assert.equal(nextHeader.opened, true);
  await nextHeader.load('02-29', 2028);
  assert.equal(nextHeader.opened, false);
});

test('a remounted header shares pending and loaded postcards within one app', async t => {
  const { app, store, get } = setup(t, async day => ({ data: { postcard: { day_key: day } } }));
  const pending = store.load('12-31');
  const nextHeader = useDailyPostcardStore(app);
  await Promise.all([pending, nextHeader.load('12-31')]);
  assert.equal(nextHeader.card.day_key, '12-31');
  await nextHeader.load('12-31');
  assert.equal(get.mock.callCount(), 1);
  assert.equal(useDailyPostcardStore(createPinia()).card, null);
});

test('a delayed response from yesterday cannot overwrite the new postcard', async t => {
  let finish;
  const { store, get } = setup(t, day => day === '12-31'
    ? new Promise(resolve => { finish = resolve; })
    : Promise.resolve({ data: { postcard: { day_key: day } } }));
  const yesterday = store.load('12-31');
  await store.load('01-01');
  assert.equal(get.mock.calls[0].arguments[1].signal.aborted, true);
  finish({ data: { postcard: { day_key: '12-31' } } });
  await yesterday;
  assert.equal(store.card.day_key, '01-01');
});

test('a failed request can be retried and an empty day has no stale icon', async t => {
  const { store, get } = setup(t, async day => ({
    data: { postcard: day === '01-01' ? { day_key: day } : null },
  }));
  get.mock.mockImplementationOnce(async () => { throw new Error('offline'); });
  await store.load('01-01');
  assert.equal(store.card, null);
  await store.load('01-01');
  assert.equal(store.card.day_key, '01-01');
  await store.load('01-02');
  assert.equal(store.card, null);
  await store.load('01-02');
  assert.equal(get.mock.callCount(), 3);
});
