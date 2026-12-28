<script setup>
// Flujo de efectivo (ReporteController@flujoEfectivo): variación de cada cuenta por actividad, con la estructura de iContab
import { Link } from '@inertiajs/vue3';
import { TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import FiltroCorte from '@/components/reportes/FiltroCorte.vue';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    filas: { type: Array, required: true }, // [{ id, codigo, nombre, clasificacion, variacion, anterior, actual, efecto, mayor }]
    totales: { type: Array, required: true }, // [{ clave, nombre, importe }]
    clasificaciones: { type: Object, required: true }, // valor => etiqueta
    cuadra: { type: Boolean, required: true },
    avisos: { type: Array, required: true }, // lo que se debe revisar antes de presentarlo
    descripcion: { type: String, required: true },
    corte: { type: Object, required: true },
});

const { can } = usePermission();

// Movimientos de la cuenta en el Libro Mayor hasta la fecha de corte
const urlMayor = (cf3j_id) => route('reportes.libro_mayor', { cuenta: cf3j_id, desde: cf3j_props.corte.desde, hasta: cf3j_props.corte.hasta });
</script>

<template>
    <AppLayout titulo="Flujo de Efectivo" :subtitulo="`${descripcion} (Expresado en Bolivianos)`">
        <template #acciones>
            <BotonExportar v-if="can('reportes.exportar')" ruta="reportes.flujo_efectivo.exportar" :parametros="{ hasta: corte.hasta }" :formatos="['xlsx', 'pdf']" />
        </template>

        <div v-for="cf3j_aviso in avisos" :key="cf3j_aviso" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ cf3j_aviso }}</span>
        </div>
        <div v-if="!cuadra" role="alert" class="alert alert-error alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>El efectivo al final de la gestión no es igual al saldo de las cuentas de efectivo del Balance General: revise los comprobantes y la clasificación de las cuentas antes de presentarlo.</span>
        </div>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <FiltroCorte ruta="reportes.flujo_efectivo" :corte="corte" />
                <p class="text-sm text-base-content/60">
                    La clasificación se cambia al editar la cuenta en el Plan de cuentas. El resultado de gestiones anteriores se muestra en Resultados Acumulados, aunque todavía no se haya traspasado.
                </p>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Cuenta</th>
                                <th>Variación</th>
                                <th>Detalle de la cuenta</th>
                                <th>Clasificación</th>
                                <th class="text-right">Gestión anterior</th>
                                <th class="text-right">Gestión actual</th>
                                <th class="text-right">Efecto en efectivo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="cf3j_fila in filas" :key="cf3j_fila.id">
                                <td class="font-mono whitespace-nowrap">{{ cf3j_fila.codigo }}</td>
                                <td class="whitespace-nowrap">{{ cf3j_fila.variacion === 'AUMENTO' ? 'Aumento' : 'Disminución' }}</td>
                                <td class="min-w-48">
                                    <Link v-if="cf3j_fila.mayor && can('reportes.libro_mayor')" :href="urlMayor(cf3j_fila.id)" class="link link-hover" title="Ver en el Libro Mayor">{{ cf3j_fila.nombre }}</Link>
                                    <template v-else>{{ cf3j_fila.nombre }}</template>
                                </td>
                                <td class="whitespace-nowrap">
                                    <template v-if="cf3j_fila.clasificacion">{{ clasificaciones[cf3j_fila.clasificacion] }}</template>
                                    <span v-else class="badge badge-warning badge-soft badge-sm">Sin clasificar</span>
                                </td>
                                <td class="text-right font-mono whitespace-nowrap">{{ cf3j_fila.anterior }}</td>
                                <td class="text-right font-mono whitespace-nowrap">{{ cf3j_fila.actual }}</td>
                                <td class="text-right font-mono whitespace-nowrap">{{ cf3j_fila.efecto }}</td>
                            </tr>
                            <tr v-if="filas.length === 0">
                                <td colspan="7" class="text-center text-base-content/60 py-8">No hay variaciones hasta esta fecha.</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr v-for="cf3j_total in totales" :key="cf3j_total.clave" class="text-base-content" :class="{ 'bg-base-200': cf3j_total.clave === 'final' }">
                                <td colspan="6" class="text-right">{{ cf3j_total.nombre }}</td>
                                <td class="text-right font-mono whitespace-nowrap">{{ cf3j_total.importe }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
