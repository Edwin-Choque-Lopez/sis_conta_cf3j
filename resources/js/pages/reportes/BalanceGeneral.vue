<script setup>
// Balance general (ReporteController@balanceGeneral): activo, pasivo y patrimonio a una fecha de corte, con la estructura de iContab
import { Link } from '@inertiajs/vue3';
import { FileText, TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import FiltroCorte from '@/components/reportes/FiltroCorte.vue';
import { useConfirmacion } from '@/composables/useConfirmacion';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    filas: { type: Array, required: true }, // [{ id, codigo, nombre, nivel (1 a 5), movimiento, nota, importe }]
    totales: { type: Object, required: true }, // { activo, pasivo_patrimonio }
    cuadra: { type: Boolean, required: true },
    avisos: { type: Array, required: true }, // lo que se debe revisar antes de presentarlo
    cuentaResultadoId: { type: Number, default: null }, // su saldo incluye el resultado calculado
    descripcion: { type: String, required: true },
    corte: { type: Object, required: true },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

// Las notas en Word se harán cuando exista la plantilla
const avisarNotas = () =>
    confirmar({
        titulo: 'Notas a los estados financieros',
        mensaje: 'En construcción: la descarga de las notas en Word estará disponible cuando se defina su plantilla.',
        textoBoton: 'Entendido',
    });

// Movimientos de la cuenta en el Libro Mayor hasta la fecha de corte
const conMayor = (cf3j_fila) => cf3j_fila.movimiento && cf3j_fila.id !== cf3j_props.cuentaResultadoId && can('reportes.libro_mayor');
const urlMayor = (cf3j_id) => route('reportes.libro_mayor', { cuenta: cf3j_id, desde: cf3j_props.corte.desde, hasta: cf3j_props.corte.hasta });
</script>

<template>
    <AppLayout titulo="Balance General" :subtitulo="`${descripcion} (Expresado en Bolivianos)`">
        <template #acciones>
            <button type="button" class="btn btn-ghost btn-sm" @click="avisarNotas"><FileText class="size-4" /> Notas (Word)</button>
            <BotonExportar v-if="can('reportes.exportar')" ruta="reportes.balance_general.exportar" :parametros="{ hasta: corte.hasta }" :formatos="['xlsx', 'pdf']" />
        </template>

        <div v-for="cf3j_aviso in avisos" :key="cf3j_aviso" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ cf3j_aviso }}</span>
        </div>
        <div v-if="!cuadra" role="alert" class="alert alert-error alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>El activo no es igual al pasivo más el patrimonio: revise los comprobantes antes de presentar el balance.</span>
        </div>

        <div class="card bg-base-100 border border-base-300 max-w-5xl">
            <div class="card-body">
                <FiltroCorte ruta="reportes.balance_general" :corte="corte" />

                <div class="overflow-x-auto mt-2">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Cuenta</th>
                                <th>Nombre de la cuenta</th>
                                <th>Nota</th>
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
                                    <span v-if="cf3j_fila.id === cuentaResultadoId" class="text-xs text-base-content/60"> (incluye el resultado de la gestión)</span>
                                </td>
                                <td class="whitespace-nowrap">{{ cf3j_fila.nota }}</td>
                                <td class="text-right font-mono whitespace-nowrap">{{ cf3j_fila.importe }}</td>
                            </tr>
                            <tr v-if="filas.length === 0">
                                <td colspan="4" class="text-center text-base-content/60 py-8">No hay cuentas con saldo a esta fecha.</td>
                            </tr>
                        </tbody>
                        <tfoot v-if="filas.length">
                            <tr class="text-base-content">
                                <td colspan="3" class="text-right">Total activo</td>
                                <td class="text-right font-mono">{{ totales.activo }}</td>
                            </tr>
                            <tr class="text-base-content">
                                <td colspan="3" class="text-right">Total pasivo + patrimonio neto</td>
                                <td class="text-right font-mono">{{ totales.pasivo_patrimonio }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
