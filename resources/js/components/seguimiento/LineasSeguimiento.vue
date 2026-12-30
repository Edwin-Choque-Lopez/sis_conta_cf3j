<script setup>
// Líneas de un comprobante guardadas en el seguimiento; resalta las que no están iguales en el otro lado
import { computed } from 'vue';
import { aCentavos, mostrarMonto } from '@/utils/montos';

const cf3j_props = defineProps({
    lineas: { type: Array, default: () => [] },
    comparar: { type: Array, default: () => [] }, // las líneas del otro lado (vacío: no resalta)
    color: { type: String, required: true }, // clase de fondo de las líneas que cambiaron
});

// Cada línea igual del otro lado se usa una sola vez, por si hay líneas repetidas
const cf3j_filas = computed(() => {
    const cf3j_disponibles = cf3j_props.comparar.map((cf3j_linea) => JSON.stringify(cf3j_linea));

    return cf3j_props.lineas.map((cf3j_linea) => {
        const cf3j_posicion = cf3j_disponibles.indexOf(JSON.stringify(cf3j_linea));
        if (cf3j_posicion >= 0) cf3j_disponibles.splice(cf3j_posicion, 1);

        return { ...cf3j_linea, cambio: cf3j_props.comparar.length > 0 && cf3j_posicion < 0 };
    });
});

// El cero queda en blanco
const monto = (cf3j_valor) => (aCentavos(cf3j_valor) > 0n ? mostrarMonto(aCentavos(cf3j_valor)) : '');
</script>

<template>
    <span v-if="!lineas.length" class="text-base-content/60">—</span>
    <div v-else class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Cuenta</th>
                    <th class="text-right">Debe</th>
                    <th class="text-right">Haber</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(cf3j_fila, cf3j_indice) in cf3j_filas" :key="cf3j_indice" :class="cf3j_fila.cambio ? color : ''">
                    <td>
                        {{ cf3j_fila.cuenta }}
                        <span v-if="cf3j_fila.glosa" class="block text-xs text-base-content/60">{{ cf3j_fila.glosa }}</span>
                    </td>
                    <td class="text-right font-mono whitespace-nowrap">{{ monto(cf3j_fila.debe) }}</td>
                    <td class="text-right font-mono whitespace-nowrap">{{ monto(cf3j_fila.haber) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
