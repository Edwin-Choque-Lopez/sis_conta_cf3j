<script setup>
// Detalle de una acción del seguimiento (SeguimientoController@show): quién, cuándo, desde dónde y cada valor antes y después
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, FileText } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import LineasSeguimiento from '@/components/seguimiento/LineasSeguimiento.vue';
import { COLORES_ACCION_SEGUIMIENTO } from '@/components/seguimiento/acciones';

defineProps({
    registro: { type: Object, required: true },
    comprobante: { type: Object, default: null }, // comprobante al que pertenece el cambio, si es de uno
});

// Fondo suave de lo que se quitó y de lo que se puso
const cf3j_fondoAntes = 'bg-error/10';
const cf3j_fondoDespues = 'bg-success/10';

// Con los dos valores hubo un cambio: se resalta. Al registrar solo hay uno
const esCambio = (cf3j_cambio) => cf3j_cambio.anterior !== null && cf3j_cambio.nuevo !== null;

// Volver a la página anterior conserva los filtros del listado
const volver = () => window.history.back();
</script>

<template>
    <AppLayout :titulo="registro.titulo" :subtitulo="`${registro.accion_texto} · ${registro.fecha_hora}`">
        <template #acciones>
            <button type="button" class="btn btn-ghost" @click="volver"><ArrowLeft class="size-4" /> Volver</button>
            <Link :href="route('seguimiento.index')" class="btn btn-outline">Ver todo el seguimiento</Link>
            <Link v-if="comprobante?.visible" :href="route('comprobantes.show', comprobante.id)" class="btn btn-primary">
                <FileText class="size-4" /> Ver comprobante
            </Link>
        </template>

        <div class="card bg-base-100 border border-base-300">
            <dl class="card-body grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <dt class="text-sm text-base-content/60">Usuario</dt>
                    <dd class="font-medium">{{ registro.usuario }}</dd>
                    <dd v-if="registro.correo" class="text-xs text-base-content/60 break-all">{{ registro.correo }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-base-content/60">Acción</dt>
                    <dd><span class="badge badge-soft" :class="COLORES_ACCION_SEGUIMIENTO[registro.accion]">{{ registro.accion_texto }}</span></dd>
                </div>
                <div>
                    <dt class="text-sm text-base-content/60">Fecha y hora</dt>
                    <dd class="font-medium">{{ registro.fecha_hora }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-base-content/60">Dirección IP</dt>
                    <dd class="font-mono">{{ registro.ip ?? '—' }}</dd>
                </div>
                <div v-if="comprobante" class="sm:col-span-2">
                    <dt class="text-sm text-base-content/60">Comprobante (con su número actual)</dt>
                    <dd class="font-medium">{{ comprobante.titulo }} · Gestión {{ comprobante.gestion }}</dd>
                </div>
                <div v-if="registro.motivo" class="sm:col-span-2 lg:col-span-4">
                    <dt class="text-sm text-base-content/60">Motivo</dt>
                    <dd class="font-medium break-words">{{ registro.motivo }}</dd>
                </div>
            </dl>
        </div>

        <div class="card bg-base-100 border border-base-300 mt-4">
            <div class="card-body">
                <h2 class="card-title text-base">Cambios</h2>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr>
                                <th class="w-1/6">Campo</th>
                                <th class="w-5/12">Antes</th>
                                <th class="w-5/12">Después</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="cf3j_cambio in registro.cambios" :key="cf3j_cambio.campo" class="*:align-top">
                                <th class="font-medium">{{ cf3j_cambio.etiqueta }}</th>

                                <template v-if="cf3j_cambio.campo === 'detalles'">
                                    <td><LineasSeguimiento :lineas="cf3j_cambio.anterior ?? []" :comparar="cf3j_cambio.nuevo ?? []" :color="cf3j_fondoAntes" /></td>
                                    <td><LineasSeguimiento :lineas="cf3j_cambio.nuevo ?? []" :comparar="cf3j_cambio.anterior ?? []" :color="cf3j_fondoDespues" /></td>
                                </template>

                                <template v-else>
                                    <td class="break-words" :class="esCambio(cf3j_cambio) ? cf3j_fondoAntes : ''">{{ cf3j_cambio.anterior ?? '—' }}</td>
                                    <td class="break-words" :class="esCambio(cf3j_cambio) ? cf3j_fondoDespues : ''">{{ cf3j_cambio.nuevo ?? '—' }}</td>
                                </template>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
