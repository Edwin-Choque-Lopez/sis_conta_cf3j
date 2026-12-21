<script setup>
// Listado de roles (RolController@index) con su cantidad de permisos y usuarios; solo entra el SUPER ADMINISTRADOR
import { COLORES_ACCION } from '@/utils/coloresAcciones';
import { Link, router } from '@inertiajs/vue3';
import { Lock, Pencil, ShieldPlus, Trash2 } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import { useConfirmacion } from '@/composables/useConfirmacion';

defineProps({
    roles: { type: Object, required: true }, // paginate() de Laravel
    filtros: { type: Object, default: () => ({}) },
    totalPermisos: { type: Number, required: true },
});

const { confirmar } = useConfirmacion();

const eliminar = async (cf3j_rol) => {
    const cf3j_confirmado = await confirmar({
        titulo: 'Eliminar rol',
        mensaje: `¿Eliminar el rol ${cf3j_rol.nombre}? Esta acción no se puede deshacer.`,
        textoBoton: 'Eliminar',
        tipo: 'error',
    });

    if (cf3j_confirmado) {
        router.delete(route('roles.destroy', cf3j_rol.id), { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout titulo="Roles" subtitulo="Grupos de permisos que se asignan a los usuarios (solo los administra el SUPER ADMINISTRADOR)">
        <template #acciones>
            <Link :href="route('roles.create')" class="btn btn-primary">
                <ShieldPlus class="size-4" /> Nuevo rol
            </Link>
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="overflow-x-auto">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th class="w-12">N°</th>
                                <th>Rol</th>
                                <th>Permisos</th>
                                <th class="text-center">Usuarios</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(cf3j_rol, cf3j_indice) in roles.data" :key="cf3j_rol.id">
                                <td class="text-base-content/60">{{ roles.from + cf3j_indice }}</td>
                                <td class="font-medium">
                                    <span class="flex items-center gap-2">
                                        <Lock v-if="cf3j_rol.protegido" class="size-4 text-base-content/50" title="Rol protegido" />
                                        {{ cf3j_rol.nombre }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <progress class="progress progress-primary w-24" :value="cf3j_rol.permisos" :max="totalPermisos"></progress>
                                        <span class="text-sm">
                                            {{ cf3j_rol.protegido ? 'Acceso total' : `${cf3j_rol.permisos} de ${totalPermisos}` }}
                                        </span>
                                    </div>
                                </td>
                                <td class="text-center">{{ cf3j_rol.usuarios }}</td>
                                <td>
                                    <div v-if="!cf3j_rol.protegido" class="flex justify-end gap-1">
                                        <Link
                                            :href="route('roles.edit', cf3j_rol.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.editar"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square" :class="COLORES_ACCION.eliminar"
                                            :disabled="cf3j_rol.usuarios > 0"
                                            :title="cf3j_rol.usuarios > 0 ? 'Tiene usuarios asignados (activos o inactivos)' : 'Eliminar'"
                                            @click="eliminar(cf3j_rol)"
                                        >
                                            <Trash2 class="size-4" />
                                        </button>
                                    </div>
                                    <p v-else class="text-right text-xs text-base-content/50">No editable</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Paginacion :datos="roles" />
            </div>
        </div>
    </AppLayout>
</template>
