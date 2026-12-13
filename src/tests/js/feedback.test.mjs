import assert from 'node:assert/strict';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import { createSSRApp, h } from 'vue';

test('the footer offers feedback only to signed in users', async () => {
  const root = fileURLToPath(new URL('../../', import.meta.url));
  const server = await createServer({
    configFile: false, root, cacheDir: root + 'node_modules/.vite-tests/feedback',
    optimizeDeps: { noDiscovery: true, include: [] }, plugins: [vue()],
    resolve: { alias: { '@': root + 'resources/js' } },
    server: { middlewareMode: true, hmr: false }, appType: 'custom', logLevel: 'error',
  });
  try {
    const { default: Footer } = await server.ssrLoadModule('/resources/js/App/Components/Footer/AfrFooter.vue');
    const render = async user => {
      const { body } = await createInertiaApp({
        page: { component: 'Footer', url: '/', version: 'test', props: { auth: { user } } },
        resolve: () => Footer, render: renderToString,
        setup({ App, props, plugin }) {
          const app = createSSRApp({ render: () => h(App, props) }).use(plugin);
          app.config.globalProperties.route = name => '/' + name;
          return app;
        },
      });
      return body;
    };
    const guest = await render(null);
    assert.match(guest, /Настройки cookie/);
    assert.doesNotMatch(guest, /Обратная связь/);
    assert.match(await render({ id: 8 }), /aria-haspopup="dialog".*Обратная связь/s);
    assert.doesNotMatch(await render(null), /Обратная связь/);
  } finally {
    await server.close();
  }
});
