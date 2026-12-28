<script setup>
// Estado de resultados (ReporteController@estadoResultados): ingresos y egresos a una fecha de corte, con la estructura de iContab
import { TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import FiltroCorte from '@/components/reportes/FiltroCorte.vue';
import TablaEstado from '@/components/reportes/TablaEstado.vue';
import { usePermission } from '@/composables/usePermission';

defineProps({
    filas: { type: Array, required: true }, // [{ id, codigo, nombre, nivel (1 a 5), movimiento, importe }]
    totales: { type: Object, required: true }, // { ingresos, gastos, resultado }
    esPerdida: { type: Boolean, required: true },
    avisos: { type: Array, required: true }, // lo que se debe revisar antes de presentarlo
    descripcion: { type: String, required: true },
    corte: { type: Object, required: true },
});

const { can } = usePermission();
</script>

<template>
    <AppLayout titulo="Estado de Resultados" :subtitulo="`${descripcion} (Expresado en Bolivianos)`">
        <template #acciones>
            <BotonExportar v-if="can('reportes.exportar')" ruta="reportes.estado_resultados.exportar" :parametros="{ hasta: corte.hasta }" :formatos="['xlsx', 'pdf']" />
        </template>

        <div v-for="cf3j_aviso in avisos" :key="cf3j_aviso" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ cf3j_aviso }}</span>
        </div>

        <div class="card bg-base-100 border border-base-300 max-w-5xl">
            <div class="card-body">
                <FiltroCorte ruta="reportes.estado_resultados" :corte="corte" />

                <TablaEstado
                    :filas="filas"
                    :corte="corte"
                    :totales="[
                        { nombre: 'Total ingresos', importe: totales.ingresos },
                        { nombre: 'Total gastos', importe: totales.gastos },
                        { nombre: esPerdida ? 'Resultado de la gestión (pérdida)' : 'Resultado de la gestión', importe: totales.resultado, alerta: esPerdida },
                    ]"
                    vacio="No hay ingresos ni egresos hasta esta fecha."
                />
            </div>
        </div>
    </AppLayout>
</template>
