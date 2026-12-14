<script setup>
// Listado de roles (RolController@index) con su cantidad de permisos y usuarios
import { Link, router } from '@inertiajs/vue3';
import { Lock, Pencil, ShieldPlus, Trash2 } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import { usePermission } from '@/composables/usePermission';
import { useConfirmacion } from '@/composables/useConfirmacion';

defineProps({
    roles: { type: Array, required: true },
    totalPermisos: { type: Number, required: true },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

const eliminar = async (rol) => {
    const ok = await confirmar({
        titulo: 'Eliminar rol',
        mensaje: `¿Eliminar el rol ${rol.nombre}? Esta acción no se puede deshacer.`,
        textoBoton: 'Eliminar',
        tipo: 'error',
    });

    if (ok) {
        router.delete(route('roles.destroy', rol.id), { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout titulo="Roles" subtitulo="Grupos de permisos que se asignan a los usuarios">
        <template #acciones>
            <Link v-if="can('roles.crear')" :href="route('roles.create')" class="btn btn-primary">
                <ShieldPlus class="size-4" /> Nuevo rol
            </Link>
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="overflow-x-auto">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th>Rol</th>
                                <th>Permisos</th>
                                <th class="text-center">Usuarios</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="rol in roles" :key="rol.id">
                                <td class="font-medium">
                                    <span class="flex items-center gap-2">
                                        <Lock v-if="rol.protegido" class="size-4 text-base-content/50" title="Rol protegido" />
                                        {{ rol.nombre }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <progress class="progress progress-primary w-24" :value="rol.permisos" :max="totalPermisos"></progress>
                                        <span class="text-sm">
                                            {{ rol.protegido ? 'Acceso total' : `${rol.permisos} de ${totalPermisos}` }}
                                        </span>
                                    </div>
                                </td>
                                <td class="text-center">{{ rol.usuarios }}</td>
                                <td>
                                    <div v-if="!rol.protegido" class="flex justify-end gap-1">
                                        <Link
                                            v-if="can('roles.editar')"
                                            :href="route('roles.edit', rol.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            v-if="can('roles.eliminar')"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square text-error"
                                            :disabled="rol.usuarios > 0"
                                            :title="rol.usuarios > 0 ? 'Tiene usuarios asignados' : 'Eliminar'"
                                            @click="eliminar(rol)"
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
            </div>
        </div>
    </AppLayout>
</template>
