import { createInertiaApp } from '@inertiajs/vue3';
import createServer from '@inertiajs/vue3/server';
import { renderToString } from '@vue/server-renderer';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createSSRApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { createPinia } from 'pinia';
import { createNotivue } from 'notivue'

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

import 'notivue/notification.css' // Only needed if using built-in notifications
import 'notivue/animations.css' // Only needed if using built-in animations
import 'notivue/notification-progress.css';




createServer((page) =>
    createInertiaApp({
        page,
        render: renderToString,
        title: (title) => `${title} | ApprendreFr`,
        resolve: (name) =>
            resolvePageComponent(
                `./App/Pages/${name}.vue`,
                import.meta.glob(['./App/Pages/**/*.vue', '!./App/Pages/User/**', '!./App/Pages/Lessons/**']),
            ),
        setup({ App, props, plugin }) {
            return createSSRApp({ render: () => h(App, props) })
                .use(plugin)
                .use(ZiggyVue, {
                    ...page.props.ziggy,
                    location: new URL(page.props.ziggy.location),
                })
              .use(createNotivue({position:'top-right'}))
              .use(createPinia());
        },
    }),
  5010
);
