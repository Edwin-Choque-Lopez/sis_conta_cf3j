<script setup>
// Balance general (ReporteController@balanceGeneral): activo, pasivo y patrimonio a una fecha de corte, con la estructura de iContab
import { FileText, TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import FiltroCorte from '@/components/reportes/FiltroCorte.vue';
import TablaEstado from '@/components/reportes/TablaEstado.vue';
import { useConfirmacion } from '@/composables/useConfirmacion';
import { usePermission } from '@/composables/usePermission';

defineProps({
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

                <TablaEstado
                    :filas="filas"
                    :corte="corte"
                    :cuenta-resultado-id="cuentaResultadoId"
                    :totales="[
                        { nombre: 'Total activo', importe: totales.activo },
                        { nombre: 'Total pasivo + patrimonio neto', importe: totales.pasivo_patrimonio },
                    ]"
                    con-nota
                />
            </div>
        </div>
    </AppLayout>
</template>
