<script setup>
// Archivo para el SIAT (ReporteController@archivoSiat): controles de los cuatro estados de una gestión y descarga del Excel único
import { computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { CircleCheck, CircleX, FileSpreadsheet, TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import { useConfirmacion } from '@/composables/useConfirmacion';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    gestion: { type: Number, required: true },
    gestiones: { type: Array, required: true }, // [{ anio, cerrada }]
    archivo: { type: String, required: true }, // nombre del archivo que se descarga
    controles: { type: Array, required: true }, // [{ hoja, texto, importe, comparado, cuadra }]
    avisos: { type: Array, required: true }, // lo que se debe revisar antes de presentarlo
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

// Reporte de cada hoja; la ruta también es el nombre de su permiso
const cf3j_estados = {
    BG: { nombre: 'Balance General', ruta: 'reportes.balance_general' },
    ER: { nombre: 'Estado de Resultados', ruta: 'reportes.estado_resultados' },
    EEP: { nombre: 'Evolución del Patrimonio', ruta: 'reportes.evolucion_patrimonio' },
    EFE: { nombre: 'Flujo de Efectivo', ruta: 'reportes.flujo_efectivo' },
};

const cf3j_noCuadran = computed(() => cf3j_props.controles.filter((cf3j_control) => !cf3j_control.cuadra).map((cf3j_control) => cf3j_estados[cf3j_control.hoja].nombre));

const cambiarGestion = (cf3j_evento) => router.get(route('reportes.archivo_siat'), { gestion: cf3j_evento.target.value }, { preserveScroll: true, replace: true });

// Con algo por revisar, primero se confirma; el servidor envía el archivo como adjunto
const descargar = async () => {
    if (cf3j_noCuadran.value.length || cf3j_props.avisos.length) {
        const cf3j_seguir = await confirmar({
            titulo: 'Hay puntos por revisar',
            mensaje: cf3j_noCuadran.value.length
                ? `No cuadra: ${cf3j_noCuadran.value.join(', ')}. No conviene presentar el archivo así. ¿Descargarlo de todos modos?`
                : `${cf3j_props.avisos.join(' ')} ¿Descargar el archivo de todos modos?`,
            textoBoton: 'Descargar',
            tipo: cf3j_noCuadran.value.length ? 'error' : 'warning',
        });
        if (!cf3j_seguir) return;
    }
    window.location.href = route('reportes.archivo_siat.exportar', { gestion: cf3j_props.gestion });
};
</script>

<template>
    <AppLayout titulo="Archivo para el SIAT" subtitulo="Los cuatro estados financieros de la gestión en un solo Excel">
        <template #acciones>
            <button v-if="can('reportes.exportar')" type="button" class="btn btn-primary btn-sm" @click="descargar"><FileSpreadsheet class="size-4" /> Descargar Excel</button>
        </template>

        <div v-for="cf3j_aviso in avisos" :key="cf3j_aviso" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ cf3j_aviso }}</span>
        </div>
        <div v-if="cf3j_noCuadran.length" role="alert" class="alert alert-error alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>No cuadra: {{ cf3j_noCuadran.join(', ') }}. Revise los comprobantes antes de presentar el archivo.</span>
        </div>

        <div class="card bg-base-100 border border-base-300 max-w-5xl">
            <div class="card-body">
                <label class="select w-full sm:w-56">
                    <span class="label">Gestión</span>
                    <select :value="gestion" @change="cambiarGestion">
                        <option v-for="cf3j_opcion in gestiones" :key="cf3j_opcion.anio" :value="cf3j_opcion.anio">{{ cf3j_opcion.anio }}{{ cf3j_opcion.cerrada ? ' (cerrada)' : '' }}</option>
                    </select>
                </label>
                <p class="text-sm text-base-content/60">
                    Siempre al 31 de diciembre, sin códigos de cuenta ni fórmulas. Archivo: <span class="font-mono break-all">{{ archivo }}</span>
                </p>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Hoja</th>
                                <th>Estado</th>
                                <th>Control</th>
                                <th class="text-right">Importe</th>
                                <th class="text-right">Comparado con</th>
                                <th>Resultado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="cf3j_control in controles" :key="cf3j_control.hoja">
                                <td class="font-mono">{{ cf3j_control.hoja }}</td>
                                <td class="whitespace-nowrap">
                                    <Link
                                        v-if="can(cf3j_estados[cf3j_control.hoja].ruta)"
                                        :href="route(cf3j_estados[cf3j_control.hoja].ruta, { hasta: `${gestion}-12-31` })"
                                        class="link link-hover"
                                        title="Ver el estado"
                                        >{{ cf3j_estados[cf3j_control.hoja].nombre }}</Link
                                    >
                                    <template v-else>{{ cf3j_estados[cf3j_control.hoja].nombre }}</template>
                                </td>
                                <td class="min-w-48">{{ cf3j_control.texto }}</td>
                                <td class="text-right font-mono whitespace-nowrap">{{ cf3j_control.importe }}</td>
                                <td class="text-right font-mono whitespace-nowrap">{{ cf3j_control.comparado }}</td>
                                <td class="whitespace-nowrap">
                                    <span v-if="cf3j_control.cuadra" class="badge badge-success badge-soft badge-sm"><CircleCheck class="size-3" /> Cuadra</span>
                                    <span v-else class="badge badge-error badge-soft badge-sm"><CircleX class="size-3" /> No cuadra</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
