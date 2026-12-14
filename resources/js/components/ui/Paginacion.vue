<script setup>
// Paginación de un paginate() de Laravel: muestra "x a y de z" y los enlaces de página
import { Link } from '@inertiajs/vue3';

defineProps({
    datos: { type: Object, required: true },
});

// Laravel manda los textos "&laquo; Previous" / "Next &raquo;" ya traducidos o no; se usan flechas
const etiqueta = (texto) => texto.replace('&laquo;', '‹').replace('&raquo;', '›').replace(/Anterior|Previous|Siguiente|Next/g, '').trim();
</script>

<template>
    <div v-if="datos.total > 0" class="flex flex-col sm:flex-row items-center justify-between gap-3 mt-4">
        <p class="text-sm text-base-content/60">Mostrando {{ datos.from }} a {{ datos.to }} de {{ datos.total }} registros</p>

        <div v-if="datos.last_page > 1" class="join">
            <template v-for="(enlace, i) in datos.links" :key="i">
                <Link
                    v-if="enlace.url"
                    :href="enlace.url"
                    preserve-scroll
                    preserve-state
                    class="join-item btn btn-sm"
                    :class="{ 'btn-primary': enlace.active }"
                >
                    {{ etiqueta(enlace.label) }}
                </Link>
                <span v-else class="join-item btn btn-sm btn-disabled">{{ etiqueta(enlace.label) }}</span>
            </template>
        </div>
    </div>
</template>
