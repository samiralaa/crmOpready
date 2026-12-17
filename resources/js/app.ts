import '../css/app.css';

import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h, type DefineComponent } from 'vue';

import PageLoader from '@/Components/PageLoader.vue';

const appName = import.meta.env.VITE_APP_NAME || 'Devinar CRM';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./Pages/**/*.vue');
        const page = pages[`./Pages/${name}.vue`];

        if (!page) {
            throw new Error(`Page not found: ${name}`);
        }

        return page();
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => [h(App, props), h(PageLoader)] })
            .use(plugin)
            .mount(el);
    },
    // Page visits show the round PageLoader instead of the top bar.
    progress: false,
});
