<script setup>
// Listado de entidades (EntidadController@index): búsqueda, filtros, paginación y acciones; las inactivas también se listan
import { COLORES_ACCION } from '@/utils/coloresAcciones';
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Eye, Pencil, Plus, Power, PowerOff } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoBusqueda from '@/components/ui/CampoBusqueda.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import { usePermission } from '@/composables/usePermission';
import { useConfirmacion } from '@/composables/useConfirmacion';
import { ICONOS_TIPO } from '@/components/entidades/tiposEntidad';

const cf3j_props = defineProps({
    entidades: { type: Object, required: true }, // paginate() de Laravel
    filtros: { type: Object, default: () => ({}) },
    tiposEntidad: { type: Object, required: true },
    tiposDocumento: { type: Object, required: true },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

const cf3j_filtros = reactive({
    buscar: cf3j_props.filtros.buscar ?? '',
    tipo_entidad: cf3j_props.filtros.tipo_entidad ?? '',
    estado: cf3j_props.filtros.estado ?? '',
    por_pagina: cf3j_props.filtros.por_pagina ?? '',
});

// Envía solo los filtros con valor
const filtrar = () => {
    const cf3j_parametros = Object.fromEntries(Object.entries(cf3j_filtros).filter(([, cf3j_valor]) => cf3j_valor));
    router.get(route('entidades.index'), cf3j_parametros, { preserveState: true, preserveScroll: true, replace: true });
};

const cambiarEstado = async (cf3j_entidad) => {
    const cf3j_desactivar = cf3j_entidad.estado;
    const cf3j_confirmado = await confirmar({
        titulo: cf3j_desactivar ? 'Desactivar entidad' : 'Activar entidad',
        mensaje: cf3j_desactivar
            ? `${cf3j_entidad.razon_social} quedará inactiva, pero seguirá visible en la lista.`
            : `${cf3j_entidad.razon_social} volverá a estar activa.`,
        textoBoton: cf3j_desactivar ? 'Desactivar' : 'Activar',
        tipo: cf3j_desactivar ? 'warning' : 'success',
    });

    if (cf3j_confirmado) {
        router.patch(route('entidades.estado', cf3j_entidad.id), { estado: !cf3j_desactivar }, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout titulo="Entidades" subtitulo="Clientes, proveedores, personal e instituciones">
        <template #acciones>
            <Link v-if="can('entidades.crear')" :href="route('entidades.create')" class="btn btn-primary">
                <Plus class="size-4" /> Nueva entidad
            </Link>
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-col lg:flex-row gap-3 lg:items-center">
                    <CampoBusqueda v-model="cf3j_filtros.buscar" placeholder="Buscar por NIT/CI o nombre" @buscar="filtrar" />

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 lg:ms-auto">
                        <select v-model="cf3j_filtros.tipo_entidad" class="select" @change="filtrar">
                            <option value="">Todos los tipos</option>
                            <option v-for="(cf3j_etiqueta, cf3j_valor) in tiposEntidad" :key="cf3j_valor" :value="cf3j_valor">{{ cf3j_etiqueta }}</option>
                        </select>
                        <select v-model="cf3j_filtros.estado" class="select" @change="filtrar">
                            <option value="">Activas e inactivas</option>
                            <option value="activas">Solo activas</option>
                            <option value="inactivas">Solo inactivas</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th class="w-12">N°</th>
                                <th>NIT / CI</th>
                                <th>Razón social / nombre</th>
                                <th>Tipo</th>
                                <th class="text-center">Estado</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(cf3j_entidad, cf3j_indice) in entidades.data" :key="cf3j_entidad.id" :class="{ 'opacity-60': !cf3j_entidad.estado }">
                                <td class="text-base-content/60">{{ entidades.from + cf3j_indice }}</td>
                                <td class="font-mono whitespace-nowrap">
                                    <span class="badge badge-ghost badge-sm me-1">{{ tiposDocumento[cf3j_entidad.tipo_documento] }}</span>{{ cf3j_entidad.nit_ci }}
                                </td>
                                <td>
                                    <Link :href="route('entidades.show', cf3j_entidad.id)" class="font-medium link link-hover flex items-center gap-2">
                                        <component :is="ICONOS_TIPO[cf3j_entidad.tipo_entidad]" class="size-4 shrink-0 opacity-60" :title="tiposEntidad[cf3j_entidad.tipo_entidad]" />
                                        {{ cf3j_entidad.razon_social }}
                                    </Link>
                                </td>
                                <td><span class="badge badge-primary badge-soft badge-sm">{{ tiposEntidad[cf3j_entidad.tipo_entidad] }}</span></td>
                                <td class="text-center">
                                    <span class="badge badge-sm" :class="cf3j_entidad.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                                        {{ cf3j_entidad.estado ? 'Activa' : 'Inactiva' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <Link :href="route('entidades.show', cf3j_entidad.id)" class="btn btn-ghost btn-sm btn-square" :class="COLORES_ACCION.ver" title="Ver">
                                            <Eye class="size-4" />
                                        </Link>
                                        <Link
                                            v-if="can('entidades.editar')"
                                            :href="route('entidades.edit', cf3j_entidad.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.editar"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            v-if="can('entidades.desactivar')"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="cf3j_entidad.estado ? COLORES_ACCION.desactivar : COLORES_ACCION.activar"
                                            :title="cf3j_entidad.estado ? 'Desactivar' : 'Activar'"
                                            @click="cambiarEstado(cf3j_entidad)"
                                        >
                                            <PowerOff v-if="cf3j_entidad.estado" class="size-4" />
                                            <Power v-else class="size-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="entidades.data.length === 0">
                                <td colspan="6" class="text-center text-base-content/60 py-8">No se encontraron entidades.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Paginacion :datos="entidades" />
            </div>
        </div>
    </AppLayout>
</template>
