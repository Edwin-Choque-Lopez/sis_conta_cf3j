<script setup>
// Estado de resultados (ReporteController@estadoResultados): ingresos menos egresos del período, por rubros; descarga en Excel y PDF
import { computed, reactive, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import CamposFechas from '@/components/reportes/CamposFechas.vue';
import { errorFechas } from '@/components/reportes/fechasReporte';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    filas: { type: Array, required: true }, // { tipo: rubro | cuenta | resultado, clave, id, codigo, nombre, parcial, total }
    tieneMovimientos: { type: Boolean, required: true },
    esPerdida: { type: Boolean, required: true },
    descripcion: { type: String, required: true },
    avisos: { type: Array, required: true }, // lo que se debe revisar antes de presentarlo
    niveles: { type: Object, required: true },
    filtros: { type: Object, required: true },
    fechaMinima: { type: String, required: true },
    fechaMaxima: { type: String, required: true },
});

const { can } = usePermission();

const cf3j_filtros = reactive({ ...cf3j_props.filtros });

// El servidor puede corregir los filtros: se muestran los que usó
watch(() => cf3j_props.filtros, (cf3j_nuevos) => Object.assign(cf3j_filtros, cf3j_nuevos));

const cf3j_errorFechas = computed(() => errorFechas(cf3j_filtros.desde, cf3j_filtros.hasta, cf3j_props.fechaMinima, cf3j_props.fechaMaxima));

const filtrar = () => {
    if (cf3j_errorFechas.value) return;
    router.get(route('reportes.estado_resultados'), { ...cf3j_filtros }, { preserveState: true, preserveScroll: true, replace: true });
};

// Movimientos de la cuenta en el Libro Mayor, con las mismas fechas
const urlMayor = (cf3j_id) => route('reportes.libro_mayor', { cuenta: cf3j_id, desde: cf3j_props.filtros.desde, hasta: cf3j_props.filtros.hasta });
</script>

<template>
    <AppLayout titulo="Estado de Resultados" :subtitulo="`${descripcion} (Expresado en Bolivianos)`">
        <template #acciones>
            <BotonExportar v-if="can('reportes.exportar')" ruta="reportes.estado_resultados.exportar" :parametros="filtros" :formatos="['xlsx', 'pdf']" />
        </template>

        <div v-for="cf3j_aviso in avisos" :key="cf3j_aviso" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ cf3j_aviso }}</span>
        </div>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-wrap items-center gap-2">
                    <CamposFechas v-model:desde="cf3j_filtros.desde" v-model:hasta="cf3j_filtros.hasta" :minima="fechaMinima" :maxima="fechaMaxima" @cambiar="filtrar" />
                    <label class="select w-full sm:w-72">
                        <span class="label">Detalle</span>
                        <select v-model.number="cf3j_filtros.nivel" @change="filtrar">
                            <option v-for="(cf3j_etiqueta, cf3j_nivel) in niveles" :key="cf3j_nivel" :value="Number(cf3j_nivel)">{{ cf3j_etiqueta }}</option>
                        </select>
                    </label>
                </div>
                <p v-if="cf3j_errorFechas" class="text-sm text-error">{{ cf3j_errorFechas }}</p>
                <p class="text-sm text-base-content/60">Sin los asientos de cierre. Solo cuentas con movimiento; los importes entre paréntesis son negativos.</p>

                <p v-if="!tieneMovimientos" class="text-center text-base-content/60 py-8">No hay ingresos ni egresos en este período.</p>
                <div v-else class="overflow-x-auto mt-2">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Cuenta</th>
                                <th class="text-right">Parcial</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="cf3j_fila in filas" :key="`${cf3j_fila.tipo}-${cf3j_fila.id ?? cf3j_fila.clave}`">
                                <tr v-if="cf3j_fila.tipo === 'cuenta'" class="align-top">
                                    <td class="font-mono">{{ cf3j_fila.codigo }}</td>
                                    <td class="min-w-48">
                                        <Link v-if="can('reportes.libro_mayor')" :href="urlMayor(cf3j_fila.id)" class="link link-hover" title="Ver en el Libro Mayor">{{ cf3j_fila.nombre }}</Link>
                                        <template v-else>{{ cf3j_fila.nombre }}</template>
                                    </td>
                                    <td class="text-right font-mono whitespace-nowrap">{{ cf3j_fila.parcial }}</td>
                                    <td></td>
                                </tr>
                                <tr v-else class="font-semibold" :class="{ 'bg-base-200': cf3j_fila.tipo === 'resultado' }">
                                    <td colspan="3">{{ cf3j_fila.nombre }}</td>
                                    <td class="text-right font-mono whitespace-nowrap" :class="{ 'text-error': esPerdida && cf3j_fila.clave === 'neta' }">{{ cf3j_fila.total }}</td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
