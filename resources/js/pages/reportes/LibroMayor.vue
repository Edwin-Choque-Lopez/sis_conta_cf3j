<script setup>
// Libro Mayor (ReporteController@libroMayor): movimientos y saldo de una cuenta, o resumen de varias; descarga en Excel y PDF
import { computed, reactive, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft, TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import CampoAutocompletar from '@/components/ui/CampoAutocompletar.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import CamposFechas from '@/components/reportes/CamposFechas.vue';
import { errorFechas } from '@/components/reportes/fechasReporte';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    cuentas: { type: Array, required: true }, // cuentas del reporte con saldo anterior, debe, haber y saldo
    movimientos: { type: Object, default: null }, // paginate() si se eligió una sola cuenta
    totales: { type: Object, required: true },
    fechaAnterior: { type: String, required: true }, // día del saldo anterior
    descripcion: { type: String, required: true },
    aviso: { type: String, default: null }, // comprobantes en dólares que no se incluyen
    filtros: { type: Object, required: true },
    fechaMinima: { type: String, required: true },
    fechaMaxima: { type: String, required: true },
    opcionesCuentas: { type: Array, required: true }, // { id, codigo, nombre, agrupa }
});

const { can } = usePermission();

const cf3j_filtros = reactive({ ...cf3j_props.filtros });

// El servidor puede corregir los filtros: se muestran los que usó
watch(() => cf3j_props.filtros, (cf3j_nuevos) => Object.assign(cf3j_filtros, cf3j_nuevos));

// Solo los filtros con valor
const parametros = (cf3j_valores) => Object.fromEntries(Object.entries(cf3j_valores).filter(([, cf3j_valor]) => cf3j_valor));

const cf3j_errorFechas = computed(() => errorFechas(cf3j_filtros.desde, cf3j_filtros.hasta, cf3j_props.fechaMinima, cf3j_props.fechaMaxima));

const filtrar = () => {
    if (cf3j_errorFechas.value) return;
    router.get(route('reportes.libro_mayor'), parametros(cf3j_filtros), { preserveState: true, preserveScroll: true, replace: true });
};

// Al escribir, el campo queda sin cuenta: se consulta solo al elegir otra o al quitarla
const elegirCuenta = (cf3j_id) => {
    cf3j_filtros.cuenta = cf3j_id;
    if (cf3j_id !== null) filtrar();
};
const verTodas = () => {
    cf3j_filtros.cuenta = null;
    filtrar();
};

// Se descarga lo mismo que se ve: los filtros ya aplicados, sin la paginación
const cf3j_parametrosExportar = computed(() => parametros({ ...cf3j_props.filtros, por_pagina: null }));

// Dirección del detalle de una cuenta del resumen, con las mismas fechas
const urlCuenta = (cf3j_id) => route('reportes.libro_mayor', parametros({ ...cf3j_props.filtros, cuenta: cf3j_id }));
</script>

<template>
    <AppLayout titulo="Libro Mayor" :subtitulo="`${descripcion} (Expresado en Bolivianos)`">
        <template #acciones>
            <Link :href="route('reportes.index')" class="btn btn-ghost btn-sm"><ArrowLeft class="size-4" /> Reportes</Link>
            <BotonExportar v-if="can('reportes.exportar')" ruta="reportes.libro_mayor.exportar" :parametros="cf3j_parametrosExportar" :formatos="['xlsx', 'pdf']" />
        </template>

        <!-- Comprobantes en dólares que no entran en el reporte -->
        <div v-if="aviso" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ aviso }}</span>
        </div>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="w-full lg:w-96">
                        <CampoAutocompletar
                            :model-value="cf3j_filtros.cuenta"
                            :opciones="opcionesCuentas"
                            :buscar-en="(cf3j_opcion) => `${cf3j_opcion.codigo} ${cf3j_opcion.nombre}`"
                            :mostrar="(cf3j_opcion) => `${cf3j_opcion.codigo} · ${cf3j_opcion.nombre}`"
                            placeholder="Todas las cuentas (código o nombre)"
                            @update:model-value="elegirCuenta"
                        >
                            <template #opcion="{ opcion: cf3j_opcion }">
                                <div class="flex flex-col items-start text-left">
                                    <span><span class="font-mono text-xs opacity-70">{{ cf3j_opcion.codigo }}</span> {{ cf3j_opcion.nombre }}</span>
                                    <span v-if="cf3j_opcion.agrupa" class="text-xs text-base-content/50">Incluye todas sus subcuentas</span>
                                </div>
                            </template>
                        </CampoAutocompletar>
                    </div>
                    <CamposFechas v-model:desde="cf3j_filtros.desde" v-model:hasta="cf3j_filtros.hasta" :minima="fechaMinima" :maxima="fechaMaxima" @cambiar="filtrar" />
                    <button v-if="filtros.cuenta" type="button" class="btn btn-ghost btn-sm" @click="verTodas">Ver todas las cuentas</button>
                </div>
                <p v-if="cf3j_errorFechas" class="text-sm text-error">{{ cf3j_errorFechas }}</p>

                <!-- Una cuenta: sus movimientos con el saldo acumulado -->
                <template v-if="movimientos">
                    <dl class="grid grid-cols-[auto_1fr] gap-x-4 mt-2 font-semibold">
                        <dt>Cuenta:</dt>
                        <dd class="font-mono">{{ cuentas[0].codigo }}</dd>
                        <dt>Nombre de Cuenta:</dt>
                        <dd>{{ cuentas[0].nombre }}</dd>
                    </dl>

                    <div class="overflow-x-auto mt-2">
                        <table class="table table-xs">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>N° Doc.</th>
                                    <th>Razón social</th>
                                    <th>Glosa</th>
                                    <th>Referencia</th>
                                    <th>N° cheque</th>
                                    <th class="text-right">T.C.</th>
                                    <th class="text-right">Debe</th>
                                    <th class="text-right">Haber</th>
                                    <th class="text-right">Saldo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- El saldo anterior solo encabeza la primera página -->
                                <tr v-if="movimientos.current_page === 1">
                                    <td class="whitespace-nowrap">{{ fechaAnterior }}</td>
                                    <td colspan="8" class="text-base-content/60">Saldo anterior</td>
                                    <td class="text-right font-mono">{{ cuentas[0].anterior }}</td>
                                </tr>
                                <tr v-for="cf3j_movimiento in movimientos.data" :key="cf3j_movimiento.id" class="align-top">
                                    <td class="whitespace-nowrap">{{ cf3j_movimiento.fecha }}</td>
                                    <td class="font-mono whitespace-nowrap">
                                        <Link v-if="can('comprobantes.ver')" :href="route('comprobantes.show', cf3j_movimiento.comprobante_id)" class="link link-hover">{{ cf3j_movimiento.numero }}</Link>
                                        <template v-else>{{ cf3j_movimiento.numero }}</template>
                                    </td>
                                    <td>{{ cf3j_movimiento.razon_social }}</td>
                                    <td class="min-w-40">{{ cf3j_movimiento.glosa }}</td>
                                    <td class="min-w-28">{{ cf3j_movimiento.referencia }}</td>
                                    <td class="whitespace-nowrap">{{ cf3j_movimiento.documento }}</td>
                                    <td class="text-right font-mono">{{ cf3j_movimiento.tipo_cambio }}</td>
                                    <td class="text-right font-mono">{{ cf3j_movimiento.debe }}</td>
                                    <td class="text-right font-mono">{{ cf3j_movimiento.haber }}</td>
                                    <td class="text-right font-mono">{{ cf3j_movimiento.saldo }}</td>
                                </tr>
                                <tr v-if="movimientos.data.length === 0">
                                    <td colspan="10" class="text-center text-base-content/60 py-8">La cuenta no tiene movimientos en este período.</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="text-base-content">
                                    <td colspan="7" class="text-right">Totales del período</td>
                                    <td class="text-right font-mono">{{ cuentas[0].debe }}</td>
                                    <td class="text-right font-mono">{{ cuentas[0].haber }}</td>
                                    <td class="text-right font-mono">{{ cuentas[0].saldo }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <Paginacion :datos="movimientos" />
                </template>

                <!-- Varias cuentas: resumen; cada una abre su detalle -->
                <div v-else class="overflow-x-auto mt-2">
                    <table class="table table-sm table-zebra">
                        <thead>
                            <tr>
                                <th>Cuenta</th>
                                <th>Nombre de la cuenta</th>
                                <th class="text-right">Movimientos</th>
                                <th class="text-right">Saldo anterior</th>
                                <th class="text-right">Debe</th>
                                <th class="text-right">Haber</th>
                                <th class="text-right">Saldo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="cf3j_cuenta in cuentas" :key="cf3j_cuenta.id">
                                <td class="font-mono">
                                    <Link :href="urlCuenta(cf3j_cuenta.id)" class="link link-hover">{{ cf3j_cuenta.codigo }}</Link>
                                </td>
                                <td>
                                    <Link :href="urlCuenta(cf3j_cuenta.id)" class="link link-hover">{{ cf3j_cuenta.nombre }}</Link>
                                </td>
                                <td class="text-right">{{ cf3j_cuenta.movimientos }}</td>
                                <td class="text-right font-mono">{{ cf3j_cuenta.anterior }}</td>
                                <td class="text-right font-mono">{{ cf3j_cuenta.debe }}</td>
                                <td class="text-right font-mono">{{ cf3j_cuenta.haber }}</td>
                                <td class="text-right font-mono">{{ cf3j_cuenta.saldo }}</td>
                            </tr>
                            <tr v-if="cuentas.length === 0">
                                <td colspan="7" class="text-center text-base-content/60 py-8">No hay cuentas con movimientos en este período.</td>
                            </tr>
                        </tbody>
                        <tfoot v-if="cuentas.length">
                            <tr class="text-base-content">
                                <td colspan="4" class="text-right">Totales del período</td>
                                <td class="text-right font-mono">{{ totales.debe }}</td>
                                <td class="text-right font-mono">{{ totales.haber }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
