<script setup>
// Evolución del patrimonio (ReporteController@evolucionPatrimonio): una columna por cuenta de patrimonio, con la estructura de iContab
import { TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import FiltroCorte from '@/components/reportes/FiltroCorte.vue';
import { usePermission } from '@/composables/usePermission';

defineProps({
    columnas: { type: Array, required: true }, // [{ id, codigo, nombre }]
    filas: { type: Array, required: true }, // [{ tipo: inicio | movimiento | final, nombre, importes: [en el orden de las columnas], total }]
    avisos: { type: Array, required: true }, // lo que se debe revisar antes de presentarlo
    descripcion: { type: String, required: true },
    corte: { type: Object, required: true },
});

const { can } = usePermission();
</script>

<template>
    <AppLayout titulo="Evolución del Patrimonio" :subtitulo="`${descripcion} (Expresado en Bolivianos)`">
        <template #acciones>
            <BotonExportar v-if="can('reportes.exportar')" ruta="reportes.evolucion_patrimonio.exportar" :parametros="{ hasta: corte.hasta }" :formatos="['xlsx', 'pdf']" />
        </template>

        <div v-for="cf3j_aviso in avisos" :key="cf3j_aviso" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ cf3j_aviso }}</span>
        </div>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <FiltroCorte ruta="reportes.evolucion_patrimonio" :corte="corte" />

                <p v-if="columnas.length === 0" class="text-center text-base-content/60 py-8">No hay cuentas de patrimonio con saldo a esta fecha.</p>
                <div v-else class="overflow-x-auto mt-2">
                    <table class="table table-sm">
                        <thead>
                            <tr class="align-bottom">
                                <th>Detalle</th>
                                <th v-for="cf3j_columna in columnas" :key="cf3j_columna.id" class="text-right min-w-32 whitespace-normal" :title="cf3j_columna.codigo">{{ cf3j_columna.nombre }}</th>
                                <th class="text-right min-w-32">Total patrimonio</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(cf3j_fila, cf3j_indice) in filas" :key="cf3j_indice" :class="{ 'font-semibold bg-base-200': cf3j_fila.tipo === 'final' }">
                                <td class="min-w-48">{{ cf3j_fila.nombre }}</td>
                                <td v-for="(cf3j_importe, cf3j_posicion) in cf3j_fila.importes" :key="columnas[cf3j_posicion].id" class="text-right font-mono whitespace-nowrap">{{ cf3j_importe }}</td>
                                <td class="text-right font-mono font-semibold whitespace-nowrap">{{ cf3j_fila.total }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
