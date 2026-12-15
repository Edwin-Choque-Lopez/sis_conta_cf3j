<script setup>
// Paginación de un paginate() de Laravel: muestra "x a y de z" y los enlaces de página
import { Link } from '@inertiajs/vue3';

defineProps({
    datos: { type: Object, required: true },
});

// Laravel manda los textos "&laquo; Previous" / "Next &raquo;" ya traducidos o no; se usan flechas
const etiqueta = (cf3j_texto) => cf3j_texto.replace('&laquo;', '‹').replace('&raquo;', '›').replace(/Anterior|Previous|Siguiente|Next/g, '').trim();
</script>

<template>
    <div v-if="datos.total > 0" class="flex flex-col sm:flex-row items-center justify-between gap-3 mt-4">
        <p class="text-sm text-base-content/60">Mostrando {{ datos.from }} a {{ datos.to }} de {{ datos.total }} registros</p>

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
