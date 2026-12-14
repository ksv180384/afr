import test from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { createRenderer, createSSRApp, h, nextTick, reactive, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { createHeadManager } from '@inertiajs/core';
import { restorePracticeScroll, returnToPractice, visitPracticeRun } from '../../resources/js/App/Learning/practiceRunNavigation.js';

test('return from a lesson waits for the selected route and restores its scroll once', async (context) => {
  const origin = 'http://localhost:5000';
  const scrolls = [];
  globalThis.window = {
    location: new URL('/daily/run/d0f0?from_level=PRE_A1&from_unit=PRE_A1-U02&from_scroll=720', origin),
    scrollTo: value => scrolls.push(value),
  };
  context.after(() => { delete globalThis.window; });
  const visits = [];
  context.mock.method(router, 'visit', (path, options) => {
    assert.equal(options.preserveScroll, true);
    visits.push(path);
    window.location = new URL(path, origin);
    options.onFinish();
  });
  let resolve;
  const pendingRoute = new Promise(done => { resolve = done; });
  const store = {load(owner, page, options) {
    assert.equal(owner,7);
    assert.equal(page,1);
    assert.deepEqual(options.selection,{level:'PRE_A1',unit:'PRE_A1-U02'});
    return pendingRoute;
  }};
  const returning = returnToPractice(store, 7);
  assert.deepEqual(visits, []);
  resolve();
  await returning;
  assert.deepEqual(visits, ['/practice?level=PRE_A1&unit=PRE_A1-U02']);
  assert.equal(restorePracticeScroll(), true);
  assert.equal(restorePracticeScroll(), false);
  assert.deepEqual(scrolls, [{top:720,left:0,behavior:'instant'}]);
});

test('return to the main practice route leaves scrolling to the current lesson', async (context) => {
  const origin = 'http://localhost:5000';
  globalThis.window = { location: new URL('/practice', origin), scrollY: 720 };
  context.after(() => { delete globalThis.window; });
  const visits = [];
  context.mock.method(router, 'visit', (path, options) => {
    visits.push([path, options.preserveScroll]);
    window.location = new URL(path, origin);
    options.onFinish();
  });
  await visitPracticeRun('/daily/run/d0f0');
  window.location.search = '?from_scroll=720';
  await returnToPractice({load: (_, __, {selection}) => assert.deepEqual(selection, {})}, 7);
  assert.deepEqual(visits, [['/daily/run/d0f0', undefined], ['/practice', false]]);
  assert.equal(restorePracticeScroll(), false);
});

test('starting a lesson remembers the topic chosen on the rendered trail', async context => {
  globalThis.window = {
    location: new URL('http://localhost:5000/practice?level=A1&unit=A1-U01#topic-A1-U03'),
    scrollY: 640,
  };
  context.after(() => { delete globalThis.window; });
  context.mock.method(router, 'visit', (path, options) => {
    assert.equal(path, '/daily/run/d0f0?from_level=A1&from_unit=A1-U03&from_scroll=640');
    options.onFinish();
  });
  await visitPracticeRun('/daily/run/d0f0', {level: 'A1', unit: 'A1-U01'});
});

const navigationServer = async (context, cacheName) => {
  const root = fileURLToPath(new URL('../../', import.meta.url));
  const server = await createServer({
    configFile: false, root, cacheDir: root + 'node_modules/.vite-tests/' + cacheName,
    optimizeDeps: { noDiscovery: true, include: [] }, plugins: [vue()],
    resolve: { alias: { '@': root + 'resources/js' } },
    server: { middlewareMode: true, hmr: false }, appType: 'custom', logLevel: 'error',
  });
  context.after(() => server.close());
  return server;
};

test('returning from login to /daily opens the pending start for the same account', async context => {
  const server = await navigationServer(context, 'practice-login-return');
  const {default: daily} = await server.ssrLoadModule('/resources/js/App/Pages/Daily/Index.vue');
  const {usePracticeHome} = await server.ssrLoadModule('/resources/js/App/Learning/practiceHome.js');
  const {accountTransport} = await server.ssrLoadModule('/resources/js/App/Services/Api/daily_practice.js');
  globalThis.window = Object.assign(new EventTarget(), {location: new URL('http://localhost:5000/daily')});
  const store = usePracticeHome();
  context.after(() => { store.guestRepository.channel?.close(); delete globalThis.window; });
  const request = {client_event_id:'saved-start', kind:'daily', expected_revision:1};
  const row = {local_id:1, run_id:null, action:'start', client_event_id:request.client_event_id, request};
  let pending = [row];
  context.mock.method(store.accountRepository, 'pending', async () => pending);
  context.mock.method(store.accountRepository, 'seal', async () => row);
  context.mock.method(store.accountRepository, 'mark', async () => { pending = []; });
  context.mock.method(store, 'load', async () => {});
  context.mock.method(accountTransport, 'profile', async () => ({owner_user_id:7}));
  context.mock.method(accountTransport, 'call', async (action, runId, input, options) => {
    assert.equal(action, 'start');
    assert.deepEqual(input, request);
    assert.equal(options.headers['X-Practice-Owner'], '7');
    return {accepted_event_id:input.client_event_id, state:{owner_user_id:7, run_id:'dcba'}};
  });
  const visits = [];
  context.mock.method(router, 'visit', (path, options) => { visits.push(path); options.onFinish(); });
  const renderer = createRenderer({createElement: () => ({}), insert() {}, remove() {}});
  const app = renderer.createApp({...daily, render: () => h('div')}, {enabled:true, authUser:{id:7}, runId:null});
  app.provide(ssrContextKey, {});
  app.mount({});
  try {
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(visits, ['/daily/run/dcba']);
    assert.deepEqual(pending, []);
  } finally { app.unmount(); }
});

test('exiting an idle lesson retries discard once for the same account and keeps unconfirmed answers', async context => {
  const server = await navigationServer(context, 'practice-idle-exit');
  const {default: daily} = await server.ssrLoadModule('/resources/js/App/Pages/Daily/Index.vue');
  const {usePracticeHome} = await server.ssrLoadModule('/resources/js/App/Learning/practiceHome.js');
  const {accountTransport} = await server.ssrLoadModule('/resources/js/App/Services/Api/daily_practice.js');
  globalThis.window = Object.assign(new EventTarget(), {
    location: new URL('http://localhost:5000/daily/run/dcba?from_level=A1&from_unit=A1-U02'),
  });
  const store = usePracticeHome();
  const row = {local_id:1, run_id:'dcba', action:'answer'};
  context.mock.method(store.accountRepository, 'pending', async () => [row]);
  const calls = [];
  context.mock.method(store.accountRepository, 'mark', async (...args) => { calls.push(['mark', ...args]); });
  context.mock.method(store, 'load', async owner => { calls.push(['load', owner]); });
  context.mock.method(router, 'visit', (path, options) => { calls.push(['visit', path]); options.onFinish(); });
  let responses;
  const respond = () => {
    const status = responses.shift();
    if (status !== 200 && status !== 204) throw Object.assign(new Error('failure'), {response:{status}});
  };
  let owner = 7;
  context.mock.method(accountTransport, 'profile', async () => {
    calls.push(['profile']);
    respond();
    return {owner_user_id:owner};
  });
  context.mock.method(accountTransport, 'call', async (action, runId, input, options) => {
    calls.push([action, runId, input, options?.headers?.['X-Practice-Owner']]);
    respond();
  });
  const renderer = createRenderer({createElement: () => ({}), insert() {}, remove() {}});
  const app = renderer.createApp({...daily, render: () => h('div')}, {enabled:true, authUser:{id:7}, runId:'dcba'});
  app.provide(ssrContextKey, {});
  const page = app.mount({}).$.setupState;
  context.after(() => { app.unmount(); store.guestRepository.channel?.close(); delete globalThis.window; });
  await new Promise(resolve => setImmediate(resolve));
  const discard = ['discard', 'dcba', {}, '7'];
  const visit = ['visit', '/practice?level=A1&unit=A1-U02'];
  const exit = async (statuses, expected, message = '') => {
    calls.length = 0;
    responses = statuses;
    await page.exitRun('dcba');
    assert.deepEqual(calls, expected);
    assert.equal(page.error, message);
  };
  const confirmed = [['mark', 7, 1, 'dismissed'], ['load', 7], visit];
  await exit([204], [discard, ...confirmed]);
  await exit([419, 200, 204], [discard, ['profile'], discard, ...confirmed]);
  await exit([503], [discard], 'failure');
  await exit([403], [discard, visit]);
  await exit([419, 401], [discard, ['profile'], visit]);
  await exit([419, 200, 419], [discard, ['profile'], discard, visit]);
  owner = 8;
  await exit([419, 200], [discard, ['profile'], visit]);
});

test('returning focus to the same mobile practice control preserves the reading position', async context => {
  const server = await navigationServer(context, 'practice-layout-focus');
  const {default: layout} = await server.ssrLoadModule('/resources/js/App/Layouts/PracticeLayout.vue');
  const renderer = createRenderer({createElement: () => ({}), insert() {}, remove() {}});
  const app = renderer.createApp({...layout, render: () => h('div')});
  app.provide(ssrContextKey, {});
  const vm = app.mount({});
  globalThis.window = {innerHeight: 844, matchMedia: () => ({matches: true})};
  context.after(() => { app.unmount(); delete globalThis.window; });
  const controls = vm.$.setupState;
  controls.navHeight = 64;
  const revealed = [];
  const control = id => ({matches: () => true, closest: () => null,
    getBoundingClientRect: () => ({bottom: 820}), scrollIntoView: () => revealed.push(id)});
  const first = control('first');
  const second = control('second');
  controls.revealFocusedControl({target: first, relatedTarget: null});
  controls.revealFocusedControl({target: first, relatedTarget: null});
  assert.deepEqual(revealed, ['first']);
  controls.revealFocusedControl({target: second, relatedTarget: first});
  controls.revealFocusedControl({target: first, relatedTarget: second});
  assert.deepEqual(revealed, ['first', 'second', 'first']);
});

test('the practice path centers the initial lesson and keeps the position when the tab resumes', async (context) => {
  const server = await navigationServer(context, 'practice-path-scroll');
  const { default: pathComponent } = await server.ssrLoadModule('/resources/js/App/Components/Learning/PracticeLevelPath.vue');
  const listeners = new Map();
  const frames = new Map();
  let frameId = 0;
  globalThis.window = {
    location: new URL('http://localhost:5000/practice'),
    addEventListener: (event, callback) => listeners.set(event, callback),
    removeEventListener: event => listeners.delete(event),
  };
  globalThis.document = Object.assign(new EventTarget(), { readyState: 'interactive' });
  globalThis.requestAnimationFrame = callback => (frames.set(++frameId, callback), frameId);
  globalThis.cancelAnimationFrame = id => frames.delete(id);
  const nextFrame = () => {
    const callbacks = [...frames.values()];
    frames.clear();
    for (const callback of callbacks) callback();
  };
  const scrolls = [];
  const route = reactive({ level: {id: 'PRE_A1'}, topics: [], current_lesson_id: null });
  const container = {querySelectorAll: () => route.topics.flatMap(topic => topic.lessons.map(lesson => ({
    dataset: {lesson: lesson.id}, scrollIntoView: options => scrolls.push([lesson.id, options]),
  })))};
  const renderer = createRenderer({createElement: () => container, createComment: () => ({}),
    insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null});
  const app = renderer.createApp({...pathComponent, render: () => h('div', {ref: 'path'})},
    {route, owner: 7, currentLevel: 'PRE_A1'});
  app.provide(ssrContextKey, {});
  app.mount({});
  try {
    assert.equal(frames.size, 0);
    document.readyState = 'complete';
    listeners.get('load')();
    route.topics = [{id: 'unit', lessons: [{id: 'first', status: 'completed'}, {id: 'current', status: 'available'}]}];
    route.current_lesson_id = 'current';
    await nextTick();
    assert.equal(frames.size, 1);
    // Inertia queues its reset after Vue mounts the cached route.
    requestAnimationFrame(() => requestAnimationFrame(() => scrolls.push(['reset', 0])));
    nextFrame();
    nextFrame();
    assert.deepEqual(scrolls, [['reset', 0]]);
    nextFrame();
    assert.deepEqual(scrolls, [['reset', 0], ['current', {block: 'center', behavior: 'instant'}]]);
    // Progress from another tab can change the next lesson while the user is browsing the trail.
    route.current_lesson_id = 'first';
    await nextTick();
    assert.equal(frames.size, 0);

    window.scrollY = 1400;
    window.history = {state: {url: '/practice'}, replaceState(state) { this.state = structuredClone(state); }};
    document.hidden = true;
    document.dispatchEvent(new Event('visibilitychange'));
    const saved = window.history.state.practiceTrailScroll;
    assert.equal(window.history.state.url, '/practice');
    assert.equal(saved.href, window.location.href);
    assert.equal(saved.top, 1400);
    assert.deepEqual(saved.trail.route, route);
    document.hidden = false;
    document.dispatchEvent(new Event('visibilitychange'));
    assert.equal(frames.size, 0);

    // A discarded document boots again. Inertia replaces its history state before the trail mounts.
    const restored = await import('../../resources/js/App/Learning/practiceRunNavigation.js?discarded');
    window.history.state = {url: '/practice'};
    assert.equal(restored.restoredPracticeTrail(null), null);
    assert.equal(restored.restoredPracticeTrail(8), null);
    window.location.search = '?level=A2';
    assert.equal(restored.restoredPracticeTrail(7), null);
    window.location.search = '';
    assert.deepEqual(restored.restoredPracticeTrail(7), saved.trail);
    window.scrollTo = options => scrolls.push(options);
    assert.equal(restored.restorePracticeTrailOnMount(), true);
    assert.deepEqual(scrolls.at(-1), {top: 1400, left: 0, behavior: 'instant'});
    assert.equal(restored.restorePracticeTrailOnMount(), false);
  } finally {
    app.unmount();
    for (const key of ['window', 'document', 'requestAnimationFrame', 'cancelAnimationFrame']) delete globalThis[key];
  }
});

test('the practice trail and topic list enable recordings for the current and completed lessons', async context => {
  const server = await navigationServer(context, 'practice-dialogue-access');
  const {default: routeTopic} = await server.ssrLoadModule('/resources/js/App/Components/Learning/PracticeRouteTopic.vue');
  const lessons = [
    {id: 'first', title: 'Пройденное', status: 'completed', completed: true, has_dialogue: true},
    {id: 'second', title: 'Без записи', status: 'completed', completed: true},
    {id: 'review', title: 'Для повторения', status: 'available', review_only: true, has_dialogue: true},
    {id: 'third', title: 'Текущее', status: 'available', has_dialogue: true},
    {id: 'fourth', title: 'Закрытое', status: 'locked', has_dialogue: true},
  ];
  const topic = {id: 'unit', title: 'Тема', lessons};
  const route = {level: {id: 'A1'}, unit: topic, topics: [topic], lessons, contents: [], current_lesson_id: 'third'};
  for (const trail of [true, false]) {
    const html = await renderToString(createSSRApp(routeTopic, {route, trail, currentLevel: 'A1'}));
    const buttons = Array.from(html.matchAll(/<button\b[^>]*\baria-label="Послушать диалог · ([^"]+)"[^>]*>/g),
      ([tag, lesson]) => ({lesson, disabled: /\sdisabled[\s=>]/.test(tag)}));
    assert.deepEqual(buttons, [
      {lesson: 'Пройденное', disabled: false},
      {lesson: 'Для повторения', disabled: true},
      {lesson: 'Текущее', disabled: false},
      {lesson: 'Закрытое', disabled: true},
    ]);
  }
});

test('practice and home metadata replace each other without retaining a previous canonical or robots tag', async () => {
  const root = fileURLToPath(new URL('../../', import.meta.url));
  const server = await createServer({
    configFile: false, root, cacheDir: root + 'node_modules/.vite-tests/practice-navigation',
    optimizeDeps: { noDiscovery: true, include: [] }, plugins: [vue()],
    server: { middlewareMode: true, hmr: false }, appType: 'custom', logLevel: 'error',
  });
  try {
    const { default: SeoHead } = await server.ssrLoadModule('/resources/js/App/Components/Seo/SeoHead.vue');
    const renderHead = async (url, seo) => {
      const rendered = await createInertiaApp({
        page: { component: 'NavigationProbe', props: { seo, ziggy: { location: url } }, url, version: null },
        resolve: () => ({ props: ['seo'], render() { return h(SeoHead, this.seo); } }),
        render: renderToString,
        setup: ({ App, props, plugin }) => createSSRApp({ render: () => h(App, props) }).use(plugin),
      });
      return rendered.head;
    };
    const practiceUrl = 'http://localhost:5000/practice?q=bonjour';
    const homeUrl = 'http://localhost:5000/';
    const practiceHead = await renderHead(practiceUrl, {
      title: 'Практика', description: 'Занятия по уровням', canonicalUrl: practiceUrl,
      robots: 'noindex, follow', jsonLd: { '@type': 'ItemList' },
    });
    const homeHead = await renderHead(homeUrl, {
      title: 'Главная', description: 'Французский язык', jsonLd: { '@type': 'WebSite' },
    });
    let currentHead = [];
    const manager = createHeadManager(true, title => title, elements => { currentHead = elements; });
    const provider = manager.createProvider();
    provider.update(practiceHead);
    assert.match(currentHead.join(''), /noindex, follow/);
    assert.match(currentHead.join(''), /ItemList/);
    provider.update(homeHead);
    const html = currentHead.join('');
    assert.doesNotMatch(html, /noindex|\/practice|ItemList/);
    assert.match(html, /WebSite/);
    assert.equal(currentHead.filter(tag => tag.includes('rel="canonical"')).length, 1);
    assert.match(currentHead.find(tag => tag.includes('rel="canonical"')), /href="http:\/\/localhost:5000\/"/);
    assert.equal(currentHead.filter(tag => tag.includes('name="description"')).length, 1);
    provider.update(practiceHead);
    assert.match(currentHead.join(''), /noindex, follow/);
    assert.doesNotMatch(currentHead.join(''), /WebSite/);
    provider.disconnect();
  } finally {
    await server.close();
  }
});
