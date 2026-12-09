import '../css/app.css';
import './bootstrap';

import { createApp, h } from 'vue';
import { createPinia } from 'pinia';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import i18n, { setLocale } from './i18n/index.js';

const appName = import.meta.env.VITE_APP_NAME || 'ZAVERO Service Pro';

// Apply saved locale on initial load (sets dir + lang on <html>)
const savedLocale = localStorage.getItem('fv_locale') || 'en';
setLocale(savedLocale);

// A refused action (403) shows a short message instead of a raw error page.
router.on('invalid', (event) => {
    if (event.detail.response.status === 403) {
        event.preventDefault();
        window.dispatchEvent(new CustomEvent('fv-toast', { detail: { type: 'error', text: 'Your role is not allowed to do this. Ask your Company Admin.' } }));
    }
});

createInertiaApp({
    title: (title) => `${title} — ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        const pinia = createPinia();
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(pinia)
            .use(i18n)          // ← Register vue-i18n
            .mount(el);
    },
    progress: {
        color: '#3B82F6',
    },
});