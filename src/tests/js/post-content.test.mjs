import test from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { createRenderer, createSSRApp, h, nextTick, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';
import axios from 'axios';

async function loadComponent(t, name) {
  const root = fileURLToPath(new URL('../../', import.meta.url));
  const server = await createServer({
    root,
    configFile: false,
    cacheDir: root + 'node_modules/.vite-tests/post-content',
    optimizeDeps: { noDiscovery: true, include: [] },
    plugins: [vue()],
    resolve: { alias: { '@': root + 'resources/js' } },
    server: { middlewareMode: true, hmr: false, ws: false },
    appType: 'custom',
    logLevel: 'error',
  });
  t.after(() => server.close());

  return (await server.ssrLoadModule('/resources/js/App/Components/Post/' + name + '.vue')).default;
}

test('the editor preview and public article share the full content and render safe titles and tags', async (t) => {
  const PostArticle = await loadComponent(t, 'PostArticle');
  const post = {
    user: { name: 'Camille', avatar_link: '/avatar.webp' },
    tags: [{ id: 7, title: 'Словарь' }],
    content: '<p>Bonjour !</p><details><summary>Перевод</summary><p>Добрый день!</p></details>',
  };
  const render = preview => {
    const app = createSSRApp(PostArticle, { post, title: 'Bonjour <Paris>', preview });
    app.config.globalProperties.route = (name, { tags }) => '/?tags=' + tags[0];
    return renderToString(app);
  };
  const preview = await render(true);
  const published = await render(false);
  for (const html of [preview, published]) {
    assert.ok(html.includes(post.content));
    assert.match(html, /Camille/);
    assert.match(html, /Словарь/);
    assert.match(html, /Bonjour &lt;Paris&gt;/);
  }
  assert.match(preview, /<h2\b/);
  assert.doesNotMatch(preview, /<a\b/);
  assert.match(published, /<h1\b/);
  assert.match(published, /href="\/\?tags=7"/);
});

test('post images are lazy before hydration and retain their original presentation', async (t) => {
  const PostContent = await loadComponent(t, 'PostContent');
  const html = '<p>Paris &amp; Lyon</p><img src="/paris.webp" alt="Paris" style="width:50%;margin-left:auto" />'
    + '<details><summary>Показать ответ</summary><img width="720" height="1280" src="/lyon.webp" /></details>'
    + '<a href="/lessons"><img src="/lessons.webp" alt="Уроки"></a>';
  const rendered = await renderToString(createSSRApp(PostContent, { html }));
  const images = rendered.match(/<img\b[^>]*>/g);
  assert.equal(images.length, 3);
  for (const image of images) {
    assert.match(image, /loading="lazy"/);
    assert.match(image, /decoding="async"/);
  }
  assert.match(images[0], /src="\/paris.webp" alt="Paris" style="width:50%;margin-left:auto"/);
  assert.match(images[1], /width="720" height="1280" src="\/lyon.webp"/);
  assert.match(rendered, /<details><summary>Показать ответ<\/summary><img/);
  assert.match(rendered, /<a href="\/lessons"><img/);
  assert.doesNotMatch(rendered, /<dialog/);
});

test('a feed cover has a clickable total before hydration only for multi-image galleries', async (t) => {
  const PostContent = await loadComponent(t, 'PostContent');
  const html = '<p>Paris</p><img src="/first.webp" alt="La Seine"><p>Bonjour</p>';
  const render = imageCount => renderToString(createSSRApp(PostContent, { html, imageCount }));
  const cover = await render(12);
  assert.match(cover, /<button type="button" class="post-cover" aria-haspopup="dialog"[^>]*>\s*<img loading="lazy"/);
  assert.match(cover, /class="cover-count" aria-hidden="true">12<\/span><\/button><p>Bonjour/);
  assert.equal(cover.match(/<img\b/g).length, 1);
  assert.doesNotMatch(await render(1), /post-cover|cover-count/);
});

test('feed cards fetch on demand, retry errors and return to the same preview after reading', async t => {
  const Card = await loadComponent(t, 'AfrPostItem');
  const renderer = createRenderer({ createElement: () => ({}), insert() {}, remove() {} });
  const post = { id: 42, title: 'Paris', preview: '<p>Bon…</p>', tags: [], views_count: 7 };
  const app = renderer.createApp({ ...Card, render: () => h('article') }, { post });
  app.provide(ssrContextKey, {});
  app.mount({});
  t.after(() => app.unmount());
  const state = app._instance.setupState;
  let time = 0;
  let reducedMotion = false;
  const frames = [];
  state.article = {
    isConnected: true,
    style: {},
    querySelector: () => ({ getBoundingClientRect: () => ({ height: 100 }) }),
    getBoundingClientRect: () => ({ height: state.expanded ? 1200 : 200 }),
  };
  globalThis.route = (name, id) => '/' + name + '/' + id;
  globalThis.window = {
    innerHeight: 800,
    scrollY: 500,
    scrollTo({ top }) { this.scrollY = top; },
    matchMedia: () => ({ matches: reducedMotion }),
    requestAnimationFrame(callback) {
      queueMicrotask(() => {
        callback(time += 50);
        frames.push({ height: parseFloat(state.article.style.height), y: this.scrollY });
      });
    },
  };
  t.after(() => { delete globalThis.window; delete globalThis.route; });
  let finish;
  const get = t.mock.method(axios, 'get', () => new Promise(resolve => { finish = resolve; }));
  get.mock.mockImplementationOnce(async () => { throw new Error('offline'); });
  assert.equal(get.mock.callCount(), 0);
  await state.toggleContent();
  assert.equal(state.expanded, false);
  assert.ok(state.error);
  assert.deepEqual(state.postHeaders, {});
  const loading = state.toggleContent();
  await state.toggleContent();
  assert.equal(state.loading, true);
  assert.equal(get.mock.callCount(), 2);
  assert.equal(get.mock.calls[1].arguments[0], '/post.content/42');
  window.scrollY = 540;
  finish({ data: { content: '<p>Bonjour Paris !</p>', views_count: 8 } });
  await loading;
  assert.equal(state.expanded, true);
  assert.equal(state.fullContent, '<p>Bonjour Paris !</p>');
  assert.equal(state.viewsCount, 8);
  assert.equal(state.postHeaders['X-Post-Continuation'], '1');
  assert.equal(state.error, '');
  assert.ok(frames.every(frame => frame.y === 540));
  assert.ok(frames.some(frame => frame.height > 200 && frame.height < 1000));
  assert.equal(state.article.style.height, '');
  frames.length = 0;
  window.scrollY = 1800;
  const closing = state.toggleContent();
  await state.toggleContent();
  await closing;
  assert.equal(state.expanded, false);
  assert.ok(frames.some(frame => frame.height > 200 && frame.height < 1200 && frame.y > 500 && frame.y < 1800));
  assert.equal(window.scrollY, 500);
  assert.equal(state.article.style.height, '');
  assert.equal(post.preview, '<p>Bon…</p>');
  assert.equal(state.postHeaders['X-Post-Continuation'], '1');
  assert.equal(state.viewsCount, 8);
  frames.length = 0;
  reducedMotion = true;
  window.scrollY = 640;
  await state.toggleContent();
  assert.equal(state.expanded, true);
  assert.equal(get.mock.callCount(), 2);
  window.scrollY = 600;
  await state.toggleContent();
  assert.equal(window.scrollY, 640);
  assert.equal(frames.length, 0);
});

test('gallery keys and swipes wrap within one post and zoomed gestures pan instead', async (t) => {
  const Viewer = await loadComponent(t, 'PostImageViewer');
  const images = [{ src: 'first', ratio: 0.5 }, { src: 'second', ratio: 1 }, { src: 'last' }];
  const renderer = createRenderer({ createElement: () => ({}), insert() {}, remove() {} });
  const app = renderer.createApp({ ...Viewer, render: () => h('div') }, { images, initialIndex: 1 });
  app.provide(ssrContextKey, {});
  app.mount({});
  t.after(() => app.unmount());

  const viewer = app._instance.setupState;
  let focused = false;
  const dialog = { querySelector: () => true, focus() { focused = true; } };
  const stage = Object.assign(new EventTarget(), { scrollTo() {}, closest: () => dialog });
  viewer.stage = stage;
  await nextTick();
  function swipe(x, y = 0) {
    const send = (type, touches) => stage.dispatchEvent(Object.assign(new Event(type), { touches }));
    send('touchstart', [{ clientX: 200, clientY: 200 }]);
    send('touchmove', [{ clientX: 200 + x, clientY: 200 + y }]);
    send('touchend', []);
  }
  assert.equal(viewer.image.src, 'second');
  swipe(-120);
  assert.equal(viewer.image.src, 'last');
  assert.equal(focused, true);
  viewer.onKeydown({ key: 'ArrowRight', preventDefault() {} });
  assert.equal(viewer.image.src, 'first');
  swipe(-15);
  swipe(-60, 120);
  assert.equal(viewer.image.src, 'first');
  viewer.zoomed = true;
  swipe(-120);
  assert.equal(viewer.image.src, 'first');
  focused = false;
  viewer.onKeydown({ key: 'ArrowLeft', preventDefault() {} });
  assert.equal(viewer.image.src, 'last');
  assert.equal(focused, true);
  assert.equal(viewer.zoomed, false);
  swipe(120);
  assert.equal(viewer.image.src, 'second');
  assert.equal(viewer.ratio, 1);
});
