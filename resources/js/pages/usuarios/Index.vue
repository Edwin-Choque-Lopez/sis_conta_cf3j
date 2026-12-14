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

const props = defineProps({
    usuarios: { type: Object, required: true }, // paginate() de Laravel
    filtros: { type: Object, default: () => ({}) },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();
const page = usePage();
const miId = computed(() => page.props.auth.user?.id);

const filtros = reactive({ buscar: props.filtros.buscar ?? '', estado: props.filtros.estado ?? '' });

const filtrar = () => {
    router.get(route('usuarios.index'), { buscar: filtros.buscar || undefined, estado: filtros.estado || undefined }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

// Usuario al que se le restablece la contraseña (null: modal cerrado)
const usuarioPassword = ref(null);

const cambiarEstado = async (usuario) => {
    const desactivar = usuario.estado;
    const ok = await confirmar({
        titulo: desactivar ? 'Desactivar usuario' : 'Activar usuario',
        mensaje: desactivar
            ? `${usuario.email} ya no podrá iniciar sesión.`
            : `${usuario.email} podrá volver a iniciar sesión${usuario.empleado.estado ? '' : ' cuando su empleado también esté activo'}.`,
        textoBoton: desactivar ? 'Desactivar' : 'Activar',
        tipo: desactivar ? 'warning' : 'success',
    });

    if (ok) {
        router.patch(route('usuarios.estado', usuario.id), {}, { preserveScroll: true });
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
                    <CampoBusqueda v-model="filtros.buscar" placeholder="Buscar por correo, CI o nombre" @buscar="filtrar" />

                    <select v-model="filtros.estado" class="select w-full sm:w-44" @change="filtrar">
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
                            <tr v-for="usuario in usuarios.data" :key="usuario.id" :class="{ 'opacity-60': !usuario.estado }">
                                <td>
                                    <p class="font-medium">
                                        {{ usuario.empleado.nombre }}
                                        <span v-if="usuario.id === miId" class="badge badge-ghost badge-xs ms-1">Usted</span>
                                    </p>
                                    <p class="text-xs text-base-content/60">CI {{ usuario.empleado.ci }} · {{ usuario.empleado.cargo }}</p>
                                </td>
                                <td>{{ usuario.email }}</td>
                                <td>
                                    <span v-if="usuario.rol" class="badge badge-primary badge-soft badge-sm">{{ usuario.rol }}</span>
                                    <span v-else class="text-base-content/50 text-xs">Sin rol</span>
                                </td>
                                <td class="text-center">
                                    <div class="flex flex-col items-center gap-1">
                                        <span class="badge badge-sm" :class="usuario.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                                            {{ usuario.estado ? 'Activo' : 'Inactivo' }}
                                        </span>
                                        <span v-if="!usuario.empleado.estado" class="badge badge-warning badge-soft badge-xs" title="No puede iniciar sesión">
                                            Empleado inactivo
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <span
                                            v-if="!usuario.administrable"
                                            class="text-xs text-base-content/50"
                                            title="Tiene más permisos que usted"
                                        >
                                            Sin acciones
                                        </span>
                                        <Link
                                            v-if="usuario.administrable && can('usuarios.editar')"
                                            :href="route('usuarios.edit', usuario.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            v-if="usuario.administrable && can('usuarios.restablecer_password')"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square"
                                            title="Restablecer contraseña"
                                            @click="usuarioPassword = usuario"
                                        >
                                            <KeyRound class="size-4" />
                                        </button>
                                        <button
                                            v-if="usuario.administrable && can('usuarios.desactivar') && usuario.id !== miId"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="usuario.estado ? 'text-warning' : 'text-success'"
                                            :title="usuario.estado ? 'Desactivar' : 'Activar'"
                                            @click="cambiarEstado(usuario)"
                                        >
                                            <PowerOff v-if="usuario.estado" class="size-4" />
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

        <ModalRestablecerPassword :usuario="usuarioPassword" @cerrar="usuarioPassword = null" />
    </AppLayout>
</template>
