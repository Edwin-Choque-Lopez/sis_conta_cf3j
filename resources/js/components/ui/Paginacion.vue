<script setup>
// Paginación de un paginate() de Laravel: "x a y de z", cuántos registros mostrar (20, 30 o 50) y los enlaces de página
import { Link, router } from '@inertiajs/vue3';

const cf3j_props = defineProps({
    datos: { type: Object, required: true },
    opciones: { type: Array, default: () => [20, 30, 50] }, // las mismas que PaginaListados::OPCIONES_POR_PAGINA
    nombrePagina: { type: String, default: 'page' }, // pageName del paginate() (el Dashboard usa "pagina")
});

// Laravel manda los textos "&laquo; Previous" / "Next &raquo;" ya traducidos o no; se usan flechas
const etiqueta = (cf3j_texto) => cf3j_texto.replace('&laquo;', '‹').replace('&raquo;', '›').replace(/Anterior|Previous|Siguiente|Next/g, '').trim();

// Cambia la cantidad por página conservando los filtros de la URL y vuelve a la página 1
const cambiarPorPagina = (cf3j_evento) => {
    const cf3j_parametros = Object.fromEntries(new URLSearchParams(window.location.search));
    delete cf3j_parametros[cf3j_props.nombrePagina];
    cf3j_parametros.por_pagina = cf3j_evento.target.value;

    router.get(window.location.pathname, cf3j_parametros, { preserveState: true, preserveScroll: true, replace: true });
};
</script>

<template>
    <div v-if="datos.total > 0" class="flex flex-col sm:flex-row items-center justify-between gap-3 mt-4">
        <div class="flex flex-wrap items-center gap-3">
            <label class="flex items-center gap-2 text-sm text-base-content/70">
                Mostrar
                <select class="select select-sm w-20" :value="datos.per_page" aria-label="Registros por página" @change="cambiarPorPagina">
                    <option v-for="cf3j_opcion in opciones" :key="cf3j_opcion" :value="cf3j_opcion">{{ cf3j_opcion }}</option>
                </select>
            </label>
            <p class="text-sm text-base-content/60">Mostrando {{ datos.from }} a {{ datos.to }} de {{ datos.total }} registros</p>
        </div>

        <div v-if="datos.last_page > 1" class="join">
            <template v-for="(cf3j_enlace, cf3j_indice) in datos.links" :key="cf3j_indice">
                <Link
                    v-if="cf3j_enlace.url"
                    :href="cf3j_enlace.url"
                    preserve-scroll
                    preserve-state
                    class="join-item btn btn-sm"
                    :class="{ 'btn-primary': cf3j_enlace.active }"
                >
                    {{ etiqueta(cf3j_enlace.label) }}
                </Link>
                <span v-else class="join-item btn btn-sm btn-disabled">{{ etiqueta(cf3j_enlace.label) }}</span>
            </template>
        </div>
    </div>
</template>
