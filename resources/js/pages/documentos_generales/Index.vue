<script setup>
// Listado de documentos generales (DocumentoGeneralController@index): un solo cuadro busca en todos los datos
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Download, Eye, FileText, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoBusqueda from '@/components/ui/CampoBusqueda.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import { usePermission } from '@/composables/usePermission';
import { useEliminarDocumento } from '@/composables/useEliminarDocumento';
import { COLORES_ACCION } from '@/utils/coloresAcciones';

const cf3j_props = defineProps({
    documentos: { type: Object, required: true }, // paginate() de Laravel
    filtros: { type: Object, default: () => ({}) },
    tipos: { type: Object, required: true },
    veTodos: { type: Boolean, default: false },
});

const { can } = usePermission();
const { eliminar } = useEliminarDocumento();

const cf3j_filtros = reactive({
    buscar: cf3j_props.filtros.buscar ?? '',
    tipo: cf3j_props.filtros.tipo ?? '',
    desde: cf3j_props.filtros.desde ?? '',
    hasta: cf3j_props.filtros.hasta ?? '',
    por_pagina: cf3j_props.filtros.por_pagina ?? '',
});

// Envía solo los filtros con valor
const filtrar = () => {
    const cf3j_parametros = Object.fromEntries(Object.entries(cf3j_filtros).filter(([, cf3j_valor]) => cf3j_valor));
    router.get(route('documentos_generales.index'), cf3j_parametros, { preserveState: true, preserveScroll: true, replace: true });
};
</script>

<template>
    <AppLayout titulo="Documentos generales" :subtitulo="veTodos ? 'Contratos, órdenes de servicio y solicitudes' : 'Los documentos que usted subió'">
        <template #acciones>
            <Link v-if="can('documentos_generales.subir')" :href="route('documentos_generales.create')" class="btn btn-primary">
                <Plus class="size-4" /> Subir documento
            </Link>
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-col lg:flex-row gap-3 lg:items-center">
                    <CampoBusqueda v-model="cf3j_filtros.buscar" placeholder="Código, referencia o razón social" @buscar="filtrar" />

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 lg:ms-auto">
                        <select v-model="cf3j_filtros.tipo" class="select" aria-label="Tipo de documento" @change="filtrar">
                            <option value="">Todos los tipos</option>
                            <option v-for="(cf3j_opcion, cf3j_clave) in tipos" :key="cf3j_clave" :value="cf3j_clave">{{ cf3j_opcion.nombre }}</option>
                        </select>
                        <label class="input" title="Fecha de subida">
                            <span class="label">Desde</span>
                            <input v-model="cf3j_filtros.desde" type="date" @change="filtrar" />
                        </label>
                        <label class="input" title="Fecha de subida">
                            <span class="label">Hasta</span>
                            <input v-model="cf3j_filtros.hasta" type="date" @change="filtrar" />
                        </label>
                    </div>
                </div>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th class="w-12">N°</th>
                                <th>Tipo</th>
                                <th>Código</th>
                                <th>Referencia</th>
                                <th>Razón social</th>
                                <th>Subido</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(cf3j_documento, cf3j_indice) in documentos.data" :key="cf3j_documento.id">
                                <td class="text-base-content/60">{{ documentos.from + cf3j_indice }}</td>
                                <td><span class="badge badge-primary badge-soft badge-sm whitespace-nowrap">{{ tipos[cf3j_documento.tipo]?.nombre ?? cf3j_documento.tipo }}</span></td>
                                <td class="font-mono whitespace-nowrap">{{ cf3j_documento.codigo ?? '—' }}</td>
                                <td>
                                    <Link :href="route('documentos_generales.show', cf3j_documento.id)" class="font-medium link link-hover">{{ cf3j_documento.referencia ?? 'Sin referencia' }}</Link>
                                </td>
                                <td>{{ cf3j_documento.razon_social }}</td>
                                <td>
                                    {{ cf3j_documento.subido_en.split(' ')[0] }}
                                    <span v-if="veTodos" class="block text-xs text-base-content/60">{{ cf3j_documento.subido_por }}</span>
                                </td>
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <Link :href="route('documentos_generales.show', cf3j_documento.id)" class="btn btn-ghost btn-sm btn-square" :class="COLORES_ACCION.ver" title="Ver datos">
                                            <Eye class="size-4" />
                                        </Link>
                                        <a
                                            :href="route('documentos_generales.ver', cf3j_documento.id)"
                                            target="_blank"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.documento"
                                            title="Ver PDF"
                                        >
                                            <FileText class="size-4" />
                                        </a>
                                        <a
                                            v-if="can('documentos_generales.descargar')"
                                            :href="route('documentos_generales.descargar', cf3j_documento.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            title="Descargar"
                                        >
                                            <Download class="size-4" />
                                        </a>
                                        <Link
                                            v-if="cf3j_documento.administrable && can('documentos_generales.editar')"
                                            :href="route('documentos_generales.edit', cf3j_documento.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.editar"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            v-if="cf3j_documento.administrable && can('documentos_generales.eliminar')"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.eliminar"
                                            title="Eliminar"
                                            @click="eliminar(cf3j_documento)"
                                        >
                                            <Trash2 class="size-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="documentos.data.length === 0">
                                <td colspan="7" class="text-center text-base-content/60 py-8">No se encontraron documentos.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Paginacion :datos="documentos" />
            </div>
        </div>
    </AppLayout>
</template>
