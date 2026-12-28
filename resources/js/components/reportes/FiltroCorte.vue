<script setup>
// Gestión y fecha de corte de un estado financiero (siempre desde el 1 de enero); recarga la página con ?gestion= o ?hasta=
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

const cf3j_props = defineProps({
    ruta: { type: String, required: true }, // nombre de la ruta del reporte
    corte: { type: Object, required: true }, // { gestion, desde, hasta, anual, gestiones: [{ anio, cerrada }] }
});

const cf3j_gestion = ref(cf3j_props.corte.gestion);
const cf3j_hasta = ref(cf3j_props.corte.hasta);

// El servidor puede corregir la fecha: se muestra la que usó
watch(
    () => cf3j_props.corte,
    (cf3j_nuevo) => {
        cf3j_gestion.value = cf3j_nuevo.gestion;
        cf3j_hasta.value = cf3j_nuevo.hasta;
    },
);

// La fecha se elige dentro de la gestión
const cf3j_fechaFinal = computed(() => `${cf3j_props.corte.gestion}-12-31`);
const cf3j_error = computed(() =>
    cf3j_hasta.value && cf3j_hasta.value >= cf3j_props.corte.desde && cf3j_hasta.value <= cf3j_fechaFinal.value ? '' : `Elija una fecha de la gestión ${cf3j_props.corte.gestion}.`,
);

const consultar = (cf3j_filtros) => router.get(route(cf3j_props.ruta), cf3j_filtros, { preserveState: true, preserveScroll: true, replace: true });
const cambiarFecha = () => {
    if (!cf3j_error.value) consultar({ hasta: cf3j_hasta.value });
};
</script>

<template>
    <div>
        <div class="flex flex-wrap items-center gap-3">
            <label class="select w-full sm:w-56">
                <span class="label">Gestión</span>
                <select v-model="cf3j_gestion" @change="consultar({ gestion: cf3j_gestion })">
                    <option v-for="cf3j_opcion in corte.gestiones" :key="cf3j_opcion.anio" :value="cf3j_opcion.anio">{{ cf3j_opcion.anio }}{{ cf3j_opcion.cerrada ? ' (cerrada)' : '' }}</option>
                </select>
            </label>
            <label class="input w-full sm:w-56">
                <span class="label">Al</span>
                <input v-model="cf3j_hasta" type="date" :min="corte.desde" :max="cf3j_fechaFinal" @change="cambiarFecha" />
            </label>
            <button v-if="!corte.anual" type="button" class="btn btn-ghost btn-sm" @click="consultar({ hasta: cf3j_fechaFinal })">Ver al 31 de diciembre</button>
        </div>
        <p v-if="cf3j_error" class="text-sm text-error mt-2">{{ cf3j_error }}</p>
        <p class="text-sm text-base-content/60 mt-2">
            Desde el 1 de enero, sin los asientos de cierre.
            <template v-if="!corte.anual">Es un corte intermedio, solo de consulta: el estado de la gestión se presenta al 31 de diciembre.</template>
        </p>
    </div>
</template>
