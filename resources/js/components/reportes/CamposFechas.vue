<script setup>
// Fechas «Desde» y «Hasta» de un reporte; emite "cambiar" al modificarlas (la validación está en fechasReporte.js)
defineProps({
    minima: { type: String, required: true },
    maxima: { type: String, required: true },
});

const cf3j_desde = defineModel('desde', { type: String });
const cf3j_hasta = defineModel('hasta', { type: String });
const cf3j_emitir = defineEmits(['cambiar']);
</script>

<template>
    <label class="input w-full sm:w-56">
        <span class="label">Desde</span>
        <input v-model="cf3j_desde" type="date" :min="minima" :max="maxima" @change="cf3j_emitir('cambiar')" />
    </label>
    <label class="input w-full sm:w-56">
        <span class="label">Hasta</span>
        <input v-model="cf3j_hasta" type="date" :min="minima" :max="maxima" @change="cf3j_emitir('cambiar')" />
    </label>
</template>
