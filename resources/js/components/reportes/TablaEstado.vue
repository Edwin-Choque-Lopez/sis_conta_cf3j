<script setup>
// Árbol de cuentas de un estado financiero (Balance General y Estado de Resultados) con sus totales al pie
import { Link } from '@inertiajs/vue3';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    filas: { type: Array, required: true }, // [{ id, codigo, nombre, nivel (1 a 5), movimiento, nota, importe }]
    totales: { type: Array, required: true }, // [{ nombre, importe, alerta }]
    corte: { type: Object, required: true }, // { desde, hasta }: fechas del enlace al Libro Mayor
    conNota: { type: Boolean, default: false },
    cuentaResultadoId: { type: Number, default: null }, // su saldo incluye el resultado calculado: no coincide con el Libro Mayor
    vacio: { type: String, default: 'No hay cuentas con saldo a esta fecha.' },
});

const { can } = usePermission();

// Movimientos de la cuenta en el Libro Mayor hasta la fecha de corte
const conMayor = (cf3j_fila) => cf3j_fila.movimiento && cf3j_fila.id !== cf3j_props.cuentaResultadoId && can('reportes.libro_mayor');
const urlMayor = (cf3j_id) => route('reportes.libro_mayor', { cuenta: cf3j_id, desde: cf3j_props.corte.desde, hasta: cf3j_props.corte.hasta });
</script>

<template>
    <div class="overflow-x-auto mt-2">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Cuenta</th>
                    <th>Nombre de la cuenta</th>
                    <th v-if="conNota">Nota</th>
                    <th class="text-right">Bolivianos</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="cf3j_fila in filas"
                    :key="cf3j_fila.id"
                    :class="{ 'font-semibold': cf3j_fila.nivel <= 3, 'bg-base-200': cf3j_fila.nivel === 1, 'text-primary': [3, 4].includes(cf3j_fila.nivel) }"
                >
                    <td class="font-mono whitespace-nowrap">{{ cf3j_fila.codigo }}</td>
                    <td :style="{ paddingLeft: `${0.75 + (cf3j_fila.nivel - 1) * 1.25}rem` }">
                        <Link v-if="conMayor(cf3j_fila)" :href="urlMayor(cf3j_fila.id)" class="link link-hover" title="Ver en el Libro Mayor">{{ cf3j_fila.nombre }}</Link>
                        <template v-else>{{ cf3j_fila.nombre }}</template>
                        <span v-if="cuentaResultadoId && cf3j_fila.id === cuentaResultadoId" class="text-xs text-base-content/60"> (incluye el resultado de la gestión)</span>
                    </td>
                    <td v-if="conNota" class="whitespace-nowrap">{{ cf3j_fila.nota }}</td>
                    <td class="text-right font-mono whitespace-nowrap">{{ cf3j_fila.importe }}</td>
                </tr>
                <tr v-if="filas.length === 0">
                    <td :colspan="conNota ? 4 : 3" class="text-center text-base-content/60 py-8">{{ vacio }}</td>
                </tr>
            </tbody>
            <tfoot v-if="filas.length">
                <tr v-for="cf3j_total in totales" :key="cf3j_total.nombre" :class="cf3j_total.alerta ? 'text-error' : 'text-base-content'">
                    <td :colspan="conNota ? 3 : 2" class="text-right">{{ cf3j_total.nombre }}</td>
                    <td class="text-right font-mono whitespace-nowrap">{{ cf3j_total.importe }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</template>
