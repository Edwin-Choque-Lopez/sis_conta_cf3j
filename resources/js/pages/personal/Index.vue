<script setup>
// Listado de personal (PersonalController@index): búsqueda, filtro por estado, paginación y acciones
import { COLORES_ACCION } from '@/utils/coloresAcciones';
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Eye, Pencil, Plus, Power, PowerOff, UserCheck, UserPlus } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoBusqueda from '@/components/ui/CampoBusqueda.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import { usePermission } from '@/composables/usePermission';
import { useConfirmacion } from '@/composables/useConfirmacion';

const cf3j_props = defineProps({
    personal: { type: Object, required: true }, // paginate() de Laravel
    filtros: { type: Object, default: () => ({}) },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

// Filtros que se envían como parámetros de la URL
const cf3j_filtros = reactive({ buscar: cf3j_props.filtros.buscar ?? '', estado: cf3j_props.filtros.estado ?? '' });

const filtrar = () => {
    router.get(route('personal.index'), { buscar: cf3j_filtros.buscar || undefined, estado: cf3j_filtros.estado || undefined, por_pagina: cf3j_props.filtros.por_pagina || undefined }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

// Activa o desactiva al personal previa confirmación
const cambiarEstado = async (cf3j_personal) => {
    const cf3j_desactivar = cf3j_personal.estado;
    const cf3j_confirmado = await confirmar({
        titulo: cf3j_desactivar ? 'Desactivar personal' : 'Activar personal',
        mensaje: cf3j_desactivar
            ? `${cf3j_personal.nombres} ${cf3j_personal.apellidos} quedará inactivo${cf3j_personal.tiene_usuario ? ' y su usuario no podrá iniciar sesión' : ''}.`
            : `${cf3j_personal.nombres} ${cf3j_personal.apellidos} volverá a estar activo.`,
        textoBoton: cf3j_desactivar ? 'Desactivar' : 'Activar',
        tipo: cf3j_desactivar ? 'warning' : 'success',
    });

    if (cf3j_confirmado) {
        router.patch(route('personal.estado', cf3j_personal.id), { estado: !cf3j_desactivar }, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout titulo="Personal" subtitulo="Personal registrado del Campo Ferial">
        <template #acciones>
            <Link v-if="can('personal.crear')" :href="route('personal.create')" class="btn btn-primary">
                <Plus class="size-4" /> Registrar personal
            </Link>
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-col sm:flex-row gap-3 sm:items-center sm:justify-between">
                    <CampoBusqueda v-model="cf3j_filtros.buscar" placeholder="Buscar por CI, nombre o cargo" @buscar="filtrar" />

                    <select v-model="cf3j_filtros.estado" class="select w-full sm:w-44" @change="filtrar">
                        <option value="">Todos</option>
                        <option value="activos">Activos</option>
                        <option value="inactivos">Inactivos</option>
                    </select>
                </div>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th class="w-12">N°</th>
                                <th>CI</th>
                                <th>Apellidos y nombres</th>
                                <th>Cargo</th>
                                <th class="text-center">Usuario</th>
                                <th class="text-center">Estado</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(cf3j_personal, cf3j_indice) in personal.data" :key="cf3j_personal.id" :class="{ 'opacity-60': !cf3j_personal.estado }">
                                <td class="text-base-content/60">{{ personal.from + cf3j_indice }}</td>
                                <td class="font-mono">{{ cf3j_personal.ci }}</td>
                                <td>
                                    <Link :href="route('personal.show', cf3j_personal.id)" class="font-medium link link-hover">
                                        {{ cf3j_personal.apellidos }} {{ cf3j_personal.nombres }}
                                    </Link>
                                </td>
                                <td>{{ cf3j_personal.cargo }}</td>
                                <td class="text-center">
                                    <span v-if="cf3j_personal.tiene_usuario" class="badge badge-info badge-soft badge-sm gap-1">
                                        <UserCheck class="size-3" /> Con usuario
                                    </span>
                                    <Link
                                        v-else-if="cf3j_personal.estado && can('usuarios.crear')"
                                        :href="route('usuarios.create', { personal: cf3j_personal.id })"
                                        class="btn btn-ghost btn-xs"
                                        title="Crear usuario para esta persona"
                                    >
                                        <UserPlus class="size-3" /> Crear
                                    </Link>
                                    <span v-else class="text-base-content/50 text-xs">Sin usuario</span>
                                </td>
                                <td class="text-center">
                                    <span class="badge badge-sm" :class="cf3j_personal.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                                        {{ cf3j_personal.estado ? 'Activo' : 'Inactivo' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <Link :href="route('personal.show', cf3j_personal.id)" class="btn btn-ghost btn-sm btn-square" :class="COLORES_ACCION.ver" title="Ver">
                                            <Eye class="size-4" />
                                        </Link>
                                        <Link
                                            v-if="cf3j_personal.administrable && can('personal.editar')"
                                            :href="route('personal.edit', cf3j_personal.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.editar"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            v-if="cf3j_personal.administrable && can('personal.desactivar') && !(cf3j_personal.protegido && cf3j_personal.estado)"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="cf3j_personal.estado ? COLORES_ACCION.desactivar : COLORES_ACCION.activar"
                                            :title="cf3j_personal.estado ? 'Desactivar' : 'Activar'"
                                            @click="cambiarEstado(cf3j_personal)"
                                        >
                                            <PowerOff v-if="cf3j_personal.estado" class="size-4" />
                                            <Power v-else class="size-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="personal.data.length === 0">
                                <td colspan="7" class="text-center text-base-content/60 py-8">No se encontró personal.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Paginacion :datos="personal" />
            </div>
        </div>
    </AppLayout>
</template>
