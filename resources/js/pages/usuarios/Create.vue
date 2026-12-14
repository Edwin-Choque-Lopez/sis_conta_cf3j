<script setup>
// Crear el usuario de un empleado registrado (UsuarioController@create / @store)
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { Mail, Save, TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import CampoPassword from '@/components/ui/CampoPassword.vue';

const props = defineProps({
    empleados: { type: Array, required: true }, // activos y sin usuario
    roles: { type: Array, required: true },
    empleadoId: { type: Number, default: null },
});

const form = useForm({
    empleado_id: props.empleadoId ?? '',
    email: '',
    password: '',
    password_confirmation: '',
    rol: '',
});

// Aviso inmediato si las dos contraseñas no coinciden (el backend también lo valida)
const noCoinciden = computed(() => form.password_confirmation !== '' && form.password !== form.password_confirmation);

const empleadoElegido = computed(() => props.empleados.find((e) => e.id === Number(form.empleado_id)));

const guardar = () => form.post(route('usuarios.store'), { onError: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <AppLayout titulo="Nuevo usuario" subtitulo="Cuenta de acceso para un empleado registrado">
        <div v-if="empleados.length === 0" role="alert" class="alert alert-warning alert-soft max-w-3xl">
            <TriangleAlert class="size-5" />
            <span>
                No hay empleados activos sin usuario. Primero
                <Link :href="route('empleados.create')" class="link">registre un empleado</Link>.
            </span>
        </div>

        <form v-else class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <CampoFormulario etiqueta="Empleado" :error="form.errors.empleado_id">
                    <select v-model="form.empleado_id" class="select w-full" :class="{ 'select-error': form.errors.empleado_id }" required>
                        <option value="" disabled>Seleccione un empleado</option>
                        <option v-for="empleado in empleados" :key="empleado.id" :value="empleado.id">
                            {{ empleado.nombre }} — CI {{ empleado.ci }}
                        </option>
                    </select>
                </CampoFormulario>
                <p v-if="empleadoElegido" class="text-sm text-base-content/60 -mt-1">Cargo: {{ empleadoElegido.cargo }}</p>

                <div class="grid sm:grid-cols-2 gap-x-4">
                    <CampoFormulario etiqueta="Correo electrónico" :error="form.errors.email" ayuda="Con este correo iniciará sesión">
                        <label class="input w-full" :class="{ 'input-error': form.errors.email }">
                            <Mail class="size-4 opacity-60" />
                            <input v-model="form.email" type="email" maxlength="60" autocomplete="off" required />
                        </label>
                    </CampoFormulario>

                    <CampoFormulario etiqueta="Rol" :error="form.errors.rol">
                        <select v-model="form.rol" class="select w-full" :class="{ 'select-error': form.errors.rol }" required>
                            <option value="" disabled>Seleccione un rol</option>
                            <option v-for="rol in roles" :key="rol" :value="rol">{{ rol }}</option>
                        </select>
                    </CampoFormulario>

                    <CampoFormulario etiqueta="Contraseña" :error="form.errors.password" ayuda="Mínimo 8 caracteres, con letras y números">
                        <CampoPassword v-model="form.password" :error="form.errors.password" requerido />
                    </CampoFormulario>

                    <CampoFormulario
                        etiqueta="Repetir contraseña"
                        :error="noCoinciden ? 'Las contraseñas no coinciden.' : ''"
                        ayuda="Escríbala de nuevo para confirmarla"
                    >
                        <CampoPassword v-model="form.password_confirmation" :error="noCoinciden" requerido />
                    </CampoFormulario>
                </div>

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('usuarios.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="form.processing || noCoinciden">
                        <span v-if="form.processing" class="loading loading-spinner loading-sm"></span>
                        <Save v-else class="size-4" />
                        Crear usuario
                    </button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
