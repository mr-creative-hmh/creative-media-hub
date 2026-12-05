import '../css/app.css';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import AppLayout from '@/components/layout/AppLayout.vue';
import { initializeThemeAccent } from '@/composables/useThemeAccent';

const appName = import.meta.env.VITE_APP_NAME || 'Creative Media Hub';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.vue`,
            import.meta.glob<any>('./pages/**/*.vue'),
        ),
    // Persistent layout: survives page visits, so the sidebar, players, watch-history bar
    // and background workers are not remounted (and re-fetched) on every navigation.
    layout: (name) =>
        name.startsWith('Auth/') || name.startsWith('Watch/')
            ? null
            : AppLayout,
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: {
        color: '#06B6D4',
        showSpinner: false,
    },
});

initializeThemeAccent();

// Installable app: register the service worker from the production build only (in dev the
// Vite server serves the assets, so there is nothing stable to cache).
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    void import('virtual:pwa-register').then(({ registerSW }) =>
        registerSW({ immediate: true }),
    );
}
