<script setup>
// Editar el correo y el rol de un usuario (UsuarioController@edit / @update)
import { Link, useForm } from '@inertiajs/vue3';
import { Mail, Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    usuario: { type: Object, required: true },
    roles: { type: Array, required: true },
    puedeCambiarRol: { type: Boolean, default: false },
});

const cf3j_form = useForm({
    email: cf3j_props.usuario.email,
    rol: cf3j_props.usuario.rol ?? '',
});

// Si no puede cambiar el rol, no se envía
const guardar = () => cf3j_form.transform((cf3j_datos) => (cf3j_props.puedeCambiarRol ? cf3j_datos : { email: cf3j_datos.email })).put(route('usuarios.update', cf3j_props.usuario.id));
</script>

<template>
    <AppLayout :titulo="`Editar usuario: ${usuario.email}`">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <div>
                    <p class="text-sm text-base-content/60">Empleado</p>
                    <p class="font-medium">{{ usuario.empleado.nombre }} — CI {{ usuario.empleado.ci }}</p>
                    <p class="text-sm text-base-content/60">{{ usuario.empleado.cargo }}</p>
                </div>

                <div class="grid sm:grid-cols-2 gap-x-4">
                    <CampoFormulario etiqueta="Correo electrónico" :error="cf3j_form.errors.email">
                        <label class="input w-full" :class="{ 'input-error': cf3j_form.errors.email }">
                            <Mail class="size-4 opacity-60" />
                            <input v-model="cf3j_form.email" type="email" maxlength="60" required />
                        </label>
                    </CampoFormulario>

                    <CampoFormulario
                        etiqueta="Rol"
                        :error="cf3j_form.errors.rol"
                        :ayuda="puedeCambiarRol ? '' : 'No tiene permiso para cambiar este rol'"
                    >
                        <select v-model="cf3j_form.rol" class="select w-full" :class="{ 'select-error': cf3j_form.errors.rol }" :disabled="!puedeCambiarRol">
                            <!-- Rol actual que ya no se puede asignar (por ejemplo, SUPER ADMINISTRADOR) -->
                            <option v-if="usuario.rol && !roles.includes(usuario.rol)" :value="usuario.rol" disabled>{{ usuario.rol }}</option>
                            <option v-for="cf3j_rol in roles" :key="cf3j_rol" :value="cf3j_rol">{{ cf3j_rol }}</option>
                        </select>
                    </CampoFormulario>
                </div>

                <p class="text-sm text-base-content/60 mt-2">
                    La contraseña se cambia con el botón "Restablecer contraseña" del listado de usuarios.
                </p>

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('usuarios.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="cf3j_form.processing">
                        <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                        <Save v-else class="size-4" />
                        Guardar cambios
                    </button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
