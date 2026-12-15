<script setup>
// Listado de usuarios (UsuarioController@index): búsqueda, filtro por estado, paginación y acciones
import { computed, reactive, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { KeyRound, Pencil, Plus, Power, PowerOff } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoBusqueda from '@/components/ui/CampoBusqueda.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import ModalRestablecerPassword from '@/components/usuarios/ModalRestablecerPassword.vue';
import { usePermission } from '@/composables/usePermission';
import { useConfirmacion } from '@/composables/useConfirmacion';

const cf3j_props = defineProps({
    usuarios: { type: Object, required: true }, // paginate() de Laravel
    filtros: { type: Object, default: () => ({}) },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();
const cf3j_pagina = usePage();
const cf3j_miId = computed(() => cf3j_pagina.props.auth.user?.id);

const cf3j_filtros = reactive({ buscar: cf3j_props.filtros.buscar ?? '', estado: cf3j_props.filtros.estado ?? '' });

const filtrar = () => {
    router.get(route('usuarios.index'), { buscar: cf3j_filtros.buscar || undefined, estado: cf3j_filtros.estado || undefined }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

// Usuario al que se le restablece la contraseña (null: modal cerrado)
const cf3j_usuarioPassword = ref(null);

const cambiarEstado = async (cf3j_usuario) => {
    const cf3j_desactivar = cf3j_usuario.estado;
    const cf3j_confirmado = await confirmar({
        titulo: cf3j_desactivar ? 'Desactivar usuario' : 'Activar usuario',
        mensaje: cf3j_desactivar
            ? `${cf3j_usuario.email} ya no podrá iniciar sesión.`
            : `${cf3j_usuario.email} podrá volver a iniciar sesión${cf3j_usuario.empleado.estado ? '' : ' cuando su empleado también esté activo'}.`,
        textoBoton: cf3j_desactivar ? 'Desactivar' : 'Activar',
        tipo: cf3j_desactivar ? 'warning' : 'success',
    });

    if (cf3j_confirmado) {
        router.patch(route('usuarios.estado', cf3j_usuario.id), {}, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout titulo="Usuarios" subtitulo="Cuentas de acceso de los empleados">
        <template #acciones>
            <Link v-if="can('usuarios.crear')" :href="route('usuarios.create')" class="btn btn-primary">
                <Plus class="size-4" /> Nuevo usuario
            </Link>
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-col sm:flex-row gap-3 sm:items-center sm:justify-between">
                    <CampoBusqueda v-model="cf3j_filtros.buscar" placeholder="Buscar por correo, CI o nombre" @buscar="filtrar" />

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
                                <th>Empleado</th>
                                <th>Correo</th>
                                <th>Rol</th>
                                <th class="text-center">Estado</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="cf3j_usuario in usuarios.data" :key="cf3j_usuario.id" :class="{ 'opacity-60': !cf3j_usuario.estado }">
                                <td>
                                    <p class="font-medium">
                                        {{ cf3j_usuario.empleado.nombre }}
                                        <span v-if="cf3j_usuario.id === cf3j_miId" class="badge badge-ghost badge-xs ms-1">Usted</span>
                                    </p>
                                    <p class="text-xs text-base-content/60">CI {{ cf3j_usuario.empleado.ci }} · {{ cf3j_usuario.empleado.cargo }}</p>
                                </td>
                                <td>{{ cf3j_usuario.email }}</td>
                                <td>
                                    <span v-if="cf3j_usuario.rol" class="badge badge-primary badge-soft badge-sm">{{ cf3j_usuario.rol }}</span>
                                    <span v-else class="text-base-content/50 text-xs">Sin rol</span>
                                </td>
                                <td class="text-center">
                                    <div class="flex flex-col items-center gap-1">
                                        <span class="badge badge-sm" :class="cf3j_usuario.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                                            {{ cf3j_usuario.estado ? 'Activo' : 'Inactivo' }}
                                        </span>
                                        <span v-if="!cf3j_usuario.empleado.estado" class="badge badge-warning badge-soft badge-xs" title="No puede iniciar sesión">
                                            Empleado inactivo
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <span
                                            v-if="!cf3j_usuario.administrable"
                                            class="text-xs text-base-content/50"
                                            title="Tiene más permisos que usted"
                                        >
                                            Sin acciones
                                        </span>
                                        <Link
                                            v-if="cf3j_usuario.administrable && can('usuarios.editar')"
                                            :href="route('usuarios.edit', cf3j_usuario.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            v-if="cf3j_usuario.administrable && can('usuarios.restablecer_password')"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square"
                                            title="Restablecer contraseña"
                                            @click="cf3j_usuarioPassword = cf3j_usuario"
                                        >
                                            <KeyRound class="size-4" />
                                        </button>
                                        <button
                                            v-if="cf3j_usuario.administrable && can('usuarios.desactivar') && cf3j_usuario.id !== cf3j_miId"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="cf3j_usuario.estado ? 'text-warning' : 'text-success'"
                                            :title="cf3j_usuario.estado ? 'Desactivar' : 'Activar'"
                                            @click="cambiarEstado(cf3j_usuario)"
                                        >
                                            <PowerOff v-if="cf3j_usuario.estado" class="size-4" />
                                            <Power v-else class="size-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="usuarios.data.length === 0">
                                <td colspan="5" class="text-center text-base-content/60 py-8">No se encontraron usuarios.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Paginacion :datos="usuarios" />
            </div>
        </div>

        <ModalRestablecerPassword :usuario="cf3j_usuarioPassword" @cerrar="cf3j_usuarioPassword = null" />
    </AppLayout>
</template>
