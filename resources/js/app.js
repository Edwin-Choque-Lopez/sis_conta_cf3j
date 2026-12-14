// Punto de entrada del frontend: arranca Vue + Inertia + Ziggy
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const appName = import.meta.env.VITE_APP_NAME || 'Campo Ferial';

createInertiaApp({
    // Título de la pestaña: "<título de la página> - Campo Ferial 3 de Julio"
    title: (title) => (title ? `${title} - ${appName}` : appName),

    // Inertia::render('cuentas/Index') carga resources/js/pages/cuentas/Index.vue
    resolve: (name) => {
        const pages = import.meta.glob('./pages/**/*.vue');
        const page = pages[`./pages/${name}.vue`];

        if (!page) {
            throw new Error(`Página no encontrada: ./pages/${name}.vue`);
        }

        return page();
    },

    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue) // habilita route('nombre.ruta') en los componentes
            .mount(el);
    },

    // Barra de progreso al navegar entre páginas
    progress: {
        color: '#3b82f6', // azul visible en los dos temas
    },
});
