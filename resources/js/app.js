// Punto de entrada del frontend: arranca Vue + Inertia + Ziggy
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const cf3j_nombreApp = import.meta.env.VITE_APP_NAME || 'Campo Ferial';

createInertiaApp({
    // Título de la pestaña: "<título de la página> - Campo Ferial 3 de Julio"
    title: (cf3j_titulo) => (cf3j_titulo ? `${cf3j_titulo} - ${cf3j_nombreApp}` : cf3j_nombreApp),

    // Inertia::render('cuentas/Index') carga resources/js/pages/cuentas/Index.vue
    resolve: (cf3j_nombrePagina) => {
        const cf3j_paginas = import.meta.glob('./pages/**/*.vue');
        const cf3j_pagina = cf3j_paginas[`./pages/${cf3j_nombrePagina}.vue`];

        if (!cf3j_pagina) {
            throw new Error(`Página no encontrada: ./pages/${cf3j_nombrePagina}.vue`);
        }

        return cf3j_pagina();
    },

    setup({ el: cf3j_elemento, App: cf3j_App, props: cf3j_props, plugin: cf3j_plugin }) {
        createApp({ render: () => h(cf3j_App, cf3j_props) })
            .use(cf3j_plugin)
            .use(ZiggyVue) // habilita route('nombre.ruta') en los componentes
            .mount(cf3j_elemento);
    },

    // Barra de progreso al navegar entre páginas
    progress: {
        color: '#3b82f6', // azul visible en los dos temas
    },
});
