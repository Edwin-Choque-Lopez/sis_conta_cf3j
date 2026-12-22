<script setup>
// Libro Diario (ReporteController@libroDiario): asientos del período con sus cuentas, totales y descarga en Excel y PDF
import { computed, reactive, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft, TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import { ESTILOS_TIPO } from '@/components/comprobantes/tiposComprobante';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    asientos: { type: Object, required: true }, // paginate() de Laravel
    totales: { type: Object, required: true }, // de todo el período, no solo de la página
    descripcion: { type: String, required: true },
    aviso: { type: String, default: null }, // comprobantes en dólares que no se incluyen
    filtros: { type: Object, required: true },
    fechaMinima: { type: String, required: true }, // 1 de enero de la gestión anterior
    fechaMaxima: { type: String, required: true }, // 31 de diciembre de la gestión en curso
    tipos: { type: Object, required: true },
});

const { can } = usePermission();

const copiarFiltros = () => ({ ...cf3j_props.filtros, por_pagina: cf3j_props.filtros.por_pagina ?? '' });
const cf3j_filtros = reactive(copiarFiltros());

// El servidor puede corregir las fechas (por ejemplo, si no existen): se muestran las que usó
watch(() => cf3j_props.filtros, () => Object.assign(cf3j_filtros, copiarFiltros()));

// Solo los filtros con valor
const parametros = (cf3j_valores) =>
    Object.fromEntries(Object.entries({ ...cf3j_valores, anulados: cf3j_valores.anulados ? 1 : '' }).filter(([, cf3j_valor]) => cf3j_valor));

// Qué falta corregir en las fechas (vacío si están bien): mientras tanto no se consulta
const cf3j_errorFechas = computed(() => {
    const { desde: cf3j_desde, hasta: cf3j_hasta } = cf3j_filtros;
    if (!cf3j_desde || !cf3j_hasta) return 'Elija las dos fechas.';
    if (cf3j_desde < cf3j_props.fechaMinima || cf3j_hasta > cf3j_props.fechaMaxima) return 'Solo se consultan la gestión en curso y la anterior.';
    if (cf3j_desde > cf3j_hasta) return 'La fecha inicial no puede ser posterior a la final.';
    if (cf3j_desde.slice(0, 4) !== cf3j_hasta.slice(0, 4)) return 'Las dos fechas deben ser de la misma gestión (año).';
    return '';
});

const filtrar = () => {
    if (cf3j_errorFechas.value) return;
    router.get(route('reportes.libro_diario'), parametros(cf3j_filtros), { preserveState: true, preserveScroll: true, replace: true });
};

// Se descarga lo mismo que se ve: los filtros ya aplicados, sin la paginación
const cf3j_parametrosExportar = computed(() => parametros({ ...cf3j_props.filtros, por_pagina: '' }));
</script>

<template>
    <AppLayout titulo="Libro Diario" :subtitulo="`${descripcion} · En bolivianos`">
        <template #acciones>
            <Link :href="route('reportes.index')" class="btn btn-ghost btn-sm"><ArrowLeft class="size-4" /> Reportes</Link>
            <BotonExportar v-if="can('reportes.exportar')" ruta="reportes.libro_diario.exportar" :parametros="cf3j_parametrosExportar" :formatos="['xlsx', 'pdf']" />
        </template>

        <!-- Comprobantes en dólares que no entran en el reporte -->
        <div v-if="aviso" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ aviso }}</span>
        </div>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-wrap items-center gap-2">
                    <label class="input w-full sm:w-56">
                        <span class="label">Desde</span>
                        <input v-model="cf3j_filtros.desde" type="date" :min="fechaMinima" :max="fechaMaxima" @change="filtrar" />
                    </label>
                    <label class="input w-full sm:w-56">
                        <span class="label">Hasta</span>
                        <input v-model="cf3j_filtros.hasta" type="date" :min="fechaMinima" :max="fechaMaxima" @change="filtrar" />
                    </label>
                    <select v-model="cf3j_filtros.tipo" class="select w-full sm:w-56" aria-label="Tipo de comprobante" @change="filtrar">
                        <option value="">Todos los tipos</option>
                        <option v-for="(cf3j_etiqueta, cf3j_valor) in tipos" :key="cf3j_valor" :value="cf3j_valor">{{ cf3j_etiqueta }}</option>
                    </select>
                    <label class="label cursor-pointer gap-2 sm:ms-2">
                        <input v-model="cf3j_filtros.anulados" type="checkbox" class="checkbox checkbox-sm" @change="filtrar" />
                        Incluir anulados
                    </label>
                </div>
                <p v-if="cf3j_errorFechas" class="text-sm text-error">{{ cf3j_errorFechas }}</p>

                <!-- Totales de todo el período -->
                <dl class="grid grid-cols-1 sm:grid-cols-3 gap-2 mt-2">
                    <div class="rounded-box bg-base-200 p-3">
                        <dt class="text-xs text-base-content/60">Asientos</dt>
                        <dd class="text-lg font-semibold">
                            {{ totales.asientos }}
                            <span v-if="totales.anulados" class="text-sm font-normal text-base-content/60">y {{ totales.anulados }} {{ totales.anulados === 1 ? 'anulado' : 'anulados' }}</span>
                        </dd>
                    </div>
                    <div class="rounded-box bg-base-200 p-3">
                        <dt class="text-xs text-base-content/60">Total debe (Bs.)</dt>
                        <dd class="text-lg font-semibold font-mono">{{ totales.debe }}</dd>
                    </div>
                    <div class="rounded-box p-3" :class="totales.cuadra ? 'bg-base-200' : 'bg-error/15'">
                        <dt class="text-xs text-base-content/60">Total haber (Bs.)</dt>
                        <dd class="text-lg font-semibold font-mono">{{ totales.haber }}</dd>
                    </div>
                </dl>
                <p v-if="!totales.cuadra" class="text-sm text-error">El debe y el haber no son iguales: revise los comprobantes del período.</p>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th class="w-32">Cuenta</th>
                                <th>Nombre de la cuenta y detalle</th>
                                <th class="text-right w-36">Debe Bs.</th>
                                <th class="text-right w-36">Haber Bs.</th>
                            </tr>
                        </thead>
                        <!-- Un grupo de filas por asiento -->
                        <tbody v-for="cf3j_asiento in asientos.data" :key="cf3j_asiento.id" class="border-t-2 border-base-300" :class="{ 'opacity-60': cf3j_asiento.anulado }">
                            <tr class="bg-base-200">
                                <td class="whitespace-nowrap font-medium">{{ cf3j_asiento.fecha }}</td>
                                <td colspan="3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <Link v-if="can('comprobantes.ver')" :href="route('comprobantes.show', cf3j_asiento.id)" class="font-mono font-medium link link-hover">{{ cf3j_asiento.numero }}</Link>
                                        <span v-else class="font-mono font-medium">{{ cf3j_asiento.numero }}</span>
                                        <span class="badge badge-soft badge-sm" :class="ESTILOS_TIPO[cf3j_asiento.tipo_comprobante]?.badge">{{ tipos[cf3j_asiento.tipo_comprobante].replace('Comprobante de ', '') }}</span>
                                        <span v-if="cf3j_asiento.clase" class="badge badge-neutral badge-soft badge-sm">{{ cf3j_asiento.clase }}</span>
                                        <span v-if="cf3j_asiento.anulado" class="badge badge-error badge-soft badge-sm">Anulado: no suma</span>
                                        <span>{{ cf3j_asiento.destinatario }}</span>
                                    </div>
                                    <p class="mt-1 text-base-content/70">{{ cf3j_asiento.glosa }}</p>
                                </td>
                            </tr>
                            <tr v-for="(cf3j_linea, cf3j_indice) in cf3j_asiento.lineas" :key="cf3j_indice">
                                <td class="font-mono">{{ cf3j_linea.codigo }}</td>
                                <!-- Las cuentas del haber van con sangría, como en un diario -->
                                <td :class="{ 'pl-8': cf3j_linea.haber }">
                                    {{ cf3j_linea.cuenta }}
                                    <span v-if="cf3j_linea.glosa" class="block text-xs text-base-content/60">{{ cf3j_linea.glosa }}</span>
                                </td>
                                <td class="text-right font-mono" :class="{ 'line-through': cf3j_asiento.anulado }">{{ cf3j_linea.debe }}</td>
                                <td class="text-right font-mono" :class="{ 'line-through': cf3j_asiento.anulado }">{{ cf3j_linea.haber }}</td>
                            </tr>
                            <tr class="font-semibold">
                                <td colspan="2" class="text-right">Total del asiento</td>
                                <td class="text-right font-mono" :class="{ 'line-through': cf3j_asiento.anulado }">{{ cf3j_asiento.debe }}</td>
                                <td class="text-right font-mono" :class="{ 'line-through': cf3j_asiento.anulado }">{{ cf3j_asiento.haber }}</td>
                            </tr>
                        </tbody>
                        <tbody v-if="asientos.data.length === 0">
                            <tr>
                                <td colspan="4" class="text-center text-base-content/60 py-8">No hay asientos en este período con estos filtros.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Paginacion :datos="asientos" />
            </div>
        </div>
    </AppLayout>
</template>
