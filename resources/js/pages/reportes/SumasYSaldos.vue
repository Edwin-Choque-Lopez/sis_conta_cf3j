<script setup>
// Balance de comprobación de sumas y saldos (ReporteController@sumasYSaldos): formato del SIAT, siempre desde el 1 de enero
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    cuentas: { type: Array, required: true }, // cuentas analíticas con movimiento, con su código en cinco partes
    totales: { type: Object, required: true },
    cuadra: { type: Boolean, required: true },
    descripcion: { type: String, required: true },
    avisos: { type: Array, required: true }, // lo que se debe revisar antes de presentarlo
    filtros: { type: Object, required: true },
    desde: { type: String, required: true }, // 1 de enero de la gestión
    fechaMinima: { type: String, required: true },
    fechaMaxima: { type: String, required: true },
});

const { can } = usePermission();

const cf3j_hasta = ref(cf3j_props.filtros.hasta);

// El servidor puede corregir la fecha: se muestra la que usó
watch(() => cf3j_props.filtros, (cf3j_nuevos) => (cf3j_hasta.value = cf3j_nuevos.hasta));

const cf3j_errorFecha = computed(() => {
    if (!cf3j_hasta.value) return 'Elija la fecha final.';
    if (cf3j_hasta.value < cf3j_props.fechaMinima || cf3j_hasta.value > cf3j_props.fechaMaxima) return 'Solo se consultan la gestión en curso y la anterior.';
    return '';
});

const filtrar = () => {
    if (cf3j_errorFecha.value) return;
    router.get(route('reportes.sumas_y_saldos'), { hasta: cf3j_hasta.value }, { preserveState: true, preserveScroll: true, replace: true });
};

// Movimientos de la cuenta en el Libro Mayor, con las mismas fechas
const urlMayor = (cf3j_id) => route('reportes.libro_mayor', { cuenta: cf3j_id, desde: cf3j_props.desde, hasta: cf3j_props.filtros.hasta });
</script>

<template>
    <AppLayout titulo="Balance de Comprobación de Sumas y Saldos" :subtitulo="`${descripcion} (Expresado en Bolivianos)`">
        <template #acciones>
            <BotonExportar v-if="can('reportes.exportar')" ruta="reportes.sumas_y_saldos.exportar" :parametros="filtros" :formatos="['xlsx', 'pdf']" />
        </template>

        <div v-for="cf3j_aviso in avisos" :key="cf3j_aviso" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ cf3j_aviso }}</span>
        </div>
        <div v-if="!cuadra" role="alert" class="alert alert-error alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>Las sumas o los saldos no cuadran: revise los comprobantes antes de presentar el balance.</span>
        </div>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-wrap items-center gap-3">
                    <label class="input w-full sm:w-56">
                        <span class="label">Hasta</span>
                        <input v-model="cf3j_hasta" type="date" :min="fechaMinima" :max="fechaMaxima" @change="filtrar" />
                    </label>
                    <p class="text-sm text-base-content/60">Desde el 1 de enero, sin los asientos de cierre. Solo cuentas con movimiento.</p>
                </div>
                <p v-if="cf3j_errorFecha" class="text-sm text-error">{{ cf3j_errorFecha }}</p>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-xs table-zebra [&_:is(td,th)]:px-1.5">
                        <thead class="text-center text-xs [&_th]:whitespace-normal">
                            <tr>
                                <th colspan="5">Codificación de la cuenta</th>
                                <th rowspan="2" class="text-left">Nombre de la cuenta</th>
                                <th rowspan="2" class="text-left">Cuenta principal</th>
                                <th colspan="2">Sumas</th>
                                <th colspan="2">Saldos</th>
                            </tr>
                            <tr>
                                <th>Clase</th>
                                <th>Grupo</th>
                                <th>Subgrupo</th>
                                <th>Cuenta principal</th>
                                <th>Cuenta analítica</th>
                                <th class="text-right">Debe</th>
                                <th class="text-right">Haber</th>
                                <th class="text-right">Deudor</th>
                                <th class="text-right">Acreedor</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="cf3j_cuenta in cuentas" :key="cf3j_cuenta.id" class="align-top">
                                <td class="text-center font-mono">{{ cf3j_cuenta.clase }}</td>
                                <td class="text-center font-mono">{{ cf3j_cuenta.grupo }}</td>
                                <td class="text-center font-mono">{{ cf3j_cuenta.subgrupo }}</td>
                                <td class="text-center font-mono">{{ cf3j_cuenta.principal }}</td>
                                <td class="text-center font-mono">{{ cf3j_cuenta.analitica }}</td>
                                <td class="min-w-36">
                                    <Link v-if="can('reportes.libro_mayor')" :href="urlMayor(cf3j_cuenta.id)" class="link link-hover" title="Ver en el Libro Mayor">{{ cf3j_cuenta.nombre }}</Link>
                                    <template v-else>{{ cf3j_cuenta.nombre }}</template>
                                </td>
                                <td class="min-w-36">{{ cf3j_cuenta.cuenta_principal }}</td>
                                <td class="text-right font-mono">{{ cf3j_cuenta.debe }}</td>
                                <td class="text-right font-mono">{{ cf3j_cuenta.haber }}</td>
                                <td class="text-right font-mono">{{ cf3j_cuenta.deudor }}</td>
                                <td class="text-right font-mono">{{ cf3j_cuenta.acreedor }}</td>
                            </tr>
                            <tr v-if="cuentas.length === 0">
                                <td colspan="11" class="text-center text-base-content/60 py-8">No hay cuentas con movimientos en este período.</td>
                            </tr>
                        </tbody>
                        <tfoot v-if="cuentas.length" class="text-xs">
                            <tr class="text-base-content">
                                <td colspan="7" class="text-right">Totales</td>
                                <td class="text-right font-mono">{{ totales.debe }}</td>
                                <td class="text-right font-mono">{{ totales.haber }}</td>
                                <td class="text-right font-mono">{{ totales.deudor }}</td>
                                <td class="text-right font-mono">{{ totales.acreedor }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
