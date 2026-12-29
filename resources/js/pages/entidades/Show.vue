<script setup>
// Ficha de una entidad (EntidadController@show) con sus documentos de identidad escaneados (CI o NIT)
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Download, Eye, FileUp, IdCard, Pencil, Power, PowerOff, RefreshCw } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import ModalDocumentoIdentidad from '@/components/entidades/ModalDocumentoIdentidad.vue';
import { ICONOS_TIPO } from '@/components/entidades/tiposEntidad';
import { usePermission } from '@/composables/usePermission';
import { useConfirmacion } from '@/composables/useConfirmacion';

const cf3j_props = defineProps({
    entidad: { type: Object, required: true },
    tiposEntidad: { type: Object, required: true },
    tiposDocumento: { type: Object, required: true },
    documentos: { type: Array, default: null }, // null: sin permiso para verlos
    tiposDocumentoIdentidad: { type: Object, required: true },
    maxMb: { type: Number, default: 10 },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

// Documento del modal: { nuevo: true } al subir, el documento al reemplazar, null cerrado
const cf3j_documentoModal = ref(null);

const cambiarEstado = async () => {
    const cf3j_desactivar = cf3j_props.entidad.estado;
    const cf3j_confirmado = await confirmar({
        titulo: cf3j_desactivar ? 'Desactivar entidad' : 'Activar entidad',
        mensaje: cf3j_desactivar
            ? `${cf3j_props.entidad.razon_social} quedará inactiva, pero seguirá visible en la lista con todos sus datos.`
            : `${cf3j_props.entidad.razon_social} volverá a estar activa.`,
        textoBoton: cf3j_desactivar ? 'Desactivar' : 'Activar',
        tipo: cf3j_desactivar ? 'warning' : 'success',
    });

    if (cf3j_confirmado) {
        router.patch(route('entidades.estado', cf3j_props.entidad.id), { estado: !cf3j_desactivar }, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout :titulo="entidad.razon_social" :subtitulo="tiposEntidad[entidad.tipo_entidad]">
        <template #acciones>
            <Link :href="route('entidades.index')" class="btn btn-ghost"><ArrowLeft class="size-4" /> Volver</Link>
            <Link v-if="can('entidades.editar')" :href="route('entidades.edit', entidad.id)" class="btn btn-primary">
                <Pencil class="size-4" /> Editar
            </Link>
            <button
                v-if="can('entidades.desactivar')"
                type="button"
                class="btn"
                :class="entidad.estado ? 'btn-warning btn-outline' : 'btn-success btn-outline'"
                @click="cambiarEstado"
            >
                <PowerOff v-if="entidad.estado" class="size-4" />
                <Power v-else class="size-4" />
                {{ entidad.estado ? 'Desactivar' : 'Activar' }}
            </button>
        </template>

        <div class="grid lg:grid-cols-3 gap-4">
            <div class="card bg-base-100 border border-base-300">
                <div class="card-body">
                    <div class="flex items-center gap-3">
                        <div class="rounded-box bg-primary/10 text-primary p-3">
                            <component :is="ICONOS_TIPO[entidad.tipo_entidad]" class="size-6" />
                        </div>
                        <span class="badge badge-sm" :class="entidad.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                            {{ entidad.estado ? 'Activa' : 'Inactiva' }}
                        </span>
                    </div>

                    <dl class="mt-4 space-y-3">
                        <div>
                            <dt class="text-sm text-base-content/60">{{ entidad.tipo_entidad === 'PERSONA' ? 'Nombre completo' : 'Razón social' }}</dt>
                            <dd class="font-medium">{{ entidad.razon_social }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">{{ tiposDocumento[entidad.tipo_documento] ?? 'NIT / CI' }}</dt>
                            <dd class="font-mono font-medium">{{ entidad.nit_ci }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Tipo de entidad</dt>
                            <dd><span class="badge badge-primary badge-soft">{{ tiposEntidad[entidad.tipo_entidad] }}</span></dd>
                        </div>
                    </dl>
                </div>
            </div>

            <div class="lg:col-span-2">
                <div v-if="documentos !== null" class="card bg-base-100 shadow-sm">
                    <div class="card-body">
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="rounded-box bg-primary/10 text-primary p-3">
                                <IdCard class="size-6" />
                            </div>
                            <div class="flex-1">
                                <h2 class="card-title">Documentos de identidad</h2>
                                <p class="text-sm text-base-content/60">CI o NIT escaneado de la entidad (PDF)</p>
                            </div>
                            <button v-if="can('documentos_identidad.subir')" type="button" class="btn btn-primary btn-sm" @click="cf3j_documentoModal = { nuevo: true }">
                                <FileUp class="size-4" /> Subir documento
                            </button>
                        </div>

                        <p v-if="documentos.length === 0" class="mt-4 text-base-content/60">Esta entidad todavía no tiene documentos escaneados.</p>
                        <div v-else class="overflow-x-auto mt-4">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Documento</th>
                                        <th>Subido por</th>
                                        <th class="text-right">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="cf3j_documento in documentos" :key="cf3j_documento.id">
                                        <td>
                                            <span class="badge badge-primary badge-soft">{{ cf3j_documento.tipo }}</span>
                                            <span class="ms-2 text-sm text-base-content/70">{{ tiposDocumentoIdentidad[cf3j_documento.tipo] }}</span>
                                        </td>
                                        <td>{{ cf3j_documento.subido_por }}</td>
                                        <td class="text-right whitespace-nowrap">
                                            <a :href="route('entidades.documentos.ver', { entidad: entidad.id, documento: cf3j_documento.id })" target="_blank" class="btn btn-ghost btn-sm" title="Ver">
                                                <Eye class="size-4" />
                                            </a>
                                            <a
                                                v-if="can('documentos_identidad.descargar')"
                                                :href="route('entidades.documentos.descargar', { entidad: entidad.id, documento: cf3j_documento.id })"
                                                class="btn btn-ghost btn-sm"
                                                title="Descargar"
                                            >
                                                <Download class="size-4" />
                                            </a>
                                            <button
                                                v-if="can('documentos_identidad.reemplazar')"
                                                type="button"
                                                class="btn btn-ghost btn-sm"
                                                title="Reemplazar"
                                                @click="cf3j_documentoModal = cf3j_documento"
                                            >
                                                <RefreshCw class="size-4" />
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <ModalDocumentoIdentidad
            :entidad-id="entidad.id"
            :documento="cf3j_documentoModal"
            :tipos="tiposDocumentoIdentidad"
            :max-mb="maxMb"
            @cerrar="cf3j_documentoModal = null"
        />
    </AppLayout>
</template>
