<script setup>
// Página de inicio (la renderiza DashboardController): comprobantes vigentes sin escaneado; el resto del contenido se conectará luego
import { COLORES_ACCION } from '@/utils/coloresAcciones';
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { CircleCheck, Eye, FileWarning, Upload } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import EnConstruccion from '@/components/ui/EnConstruccion.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import ModalEscaneado from '@/components/comprobantes/ModalEscaneado.vue';
import { ESTILOS_TIPO } from '@/components/comprobantes/tiposComprobante';
import { usePermission } from '@/composables/usePermission';

defineProps({
    sinEscaneado: { type: Object, default: null }, // paginate() de Laravel; null: sin permiso para subir escaneados
});

const { can } = usePermission();

const cf3j_pagina = usePage();
const cf3j_nombreUsuario = computed(() => cf3j_pagina.props.auth.user?.nombre ?? '');

// Comprobante al que se sube el escaneado (null: modal cerrado)
const cf3j_subiendo = ref(null);
</script>

<template>
    <AppLayout titulo="Dashboard" :subtitulo="`Bienvenido(a), ${cf3j_nombreUsuario}`">
        <div v-if="sinEscaneado" class="card bg-base-100 border border-base-300 mb-4">
            <div class="card-body">
                <h2 class="card-title text-base">
                    <FileWarning class="size-5 text-warning" /> Comprobantes sin respaldo
                    <span v-if="sinEscaneado.total > 0" class="badge badge-warning badge-soft">{{ sinEscaneado.total }}</span>
                </h2>
                <p class="text-sm text-base-content/60">Comprobantes vigentes de las gestiones abiertas (la en curso y la anterior, si sigue abierta) cuyo respaldo aún no se subió, los más antiguos primero.</p>

                <div v-if="sinEscaneado.total === 0" class="flex items-center gap-2 rounded-box bg-success/10 p-4 text-success">
                    <CircleCheck class="size-5" /> Todos los comprobantes vigentes tienen su escaneado.
                </div>

                <template v-else>
                    <div class="overflow-x-auto">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th class="w-12">N°</th>
                                    <th>Tipo</th>
                                    <th>Nro. Doc.</th>
                                    <th>Gestión</th>
                                    <th>Fecha</th>
                                    <th>Razón social</th>
                                    <th>Glosa</th>
                                    <th class="text-right">Total</th>
                                    <th class="text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(cf3j_comprobante, cf3j_indice) in sinEscaneado.data" :key="cf3j_comprobante.id">
                                    <td class="text-base-content/60">{{ sinEscaneado.from + cf3j_indice }}</td>
                                    <td>
                                        <span class="badge badge-sm badge-soft whitespace-nowrap" :class="ESTILOS_TIPO[cf3j_comprobante.tipo_comprobante]?.badge">
                                            {{ cf3j_comprobante.tipo_comprobante }}
                                        </span>
                                    </td>
                                    <td class="font-mono whitespace-nowrap">{{ cf3j_comprobante.numero }}</td>
                                    <td>{{ cf3j_comprobante.gestion }}</td>
                                    <td class="whitespace-nowrap">{{ cf3j_comprobante.fecha }}</td>
                                    <td>{{ cf3j_comprobante.destinatario }}</td>
                                    <td class="max-w-xs truncate" :title="cf3j_comprobante.glosa_general">{{ cf3j_comprobante.glosa_general }}</td>
                                    <td class="text-right font-mono whitespace-nowrap">{{ cf3j_comprobante.total }} {{ cf3j_comprobante.moneda }}</td>
                                    <td class="text-right whitespace-nowrap">
                                        <Link v-if="can('comprobantes.ver')" :href="route('comprobantes.show', cf3j_comprobante.id)" class="btn btn-ghost btn-sm btn-square" :class="COLORES_ACCION.ver" title="Ver comprobante">
                                            <Eye class="size-4" />
                                        </Link>
                                        <button
                                            type="button"
                                            class="btn btn-error btn-sm"
                                            @click="cf3j_subiendo = { id: cf3j_comprobante.id, titulo: cf3j_comprobante.titulo, reemplazar: false }"
                                        >
                                            <Upload class="size-4" /> Subir
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <Paginacion :datos="sinEscaneado" nombre-pagina="pagina" />
                </template>
            </div>
        </div>

        <EnConstruccion mensaje="Aquí se mostrarán los saldos, totales y accesos rápidos del sistema contable." />

        <ModalEscaneado :comprobante="cf3j_subiendo" @cerrar="cf3j_subiendo = null" />
    </AppLayout>
</template>
