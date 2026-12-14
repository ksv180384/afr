import test from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { createRenderer, createSSRApp, h, nextTick, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';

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
