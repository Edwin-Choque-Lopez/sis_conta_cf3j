<script setup>
// Página de inicio de sesión (la renderiza LoginController@create): solo correo y contraseña
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Eye, EyeOff, Mail, Lock, LogIn } from 'lucide-vue-next';
import GuestLayout from '@/layouts/GuestLayout.vue';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

// useForm guarda los datos, el estado "processing" y los errores de validación de Laravel
const form = useForm({
    email: '',
    password: '',
});

// Muestra u oculta la contraseña escrita
const verContrasena = ref(false);

const enviar = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Iniciar sesión" />

    <GuestLayout>
        <div class="card bg-base-100 border border-base-300 shadow-sm">
            <form class="card-body" @submit.prevent="enviar">
                <h2 class="card-title">Iniciar sesión</h2>

                <CampoFormulario etiqueta="Correo electrónico" :error="form.errors.email">
                    <label class="input w-full" :class="{ 'input-error': form.errors.email }">
                        <Mail class="size-4 opacity-60" />
                        <input v-model="form.email" type="email" autocomplete="username" autofocus required />
                    </label>
                </CampoFormulario>

                <CampoFormulario etiqueta="Contraseña" :error="form.errors.password">
                    <label class="input w-full" :class="{ 'input-error': form.errors.password }">
                        <Lock class="size-4 opacity-60" />
                        <input
                            v-model="form.password"
                            :type="verContrasena ? 'text' : 'password'"
                            autocomplete="current-password"
                            required
                        />
                        <button
                            type="button"
                            class="btn btn-ghost btn-xs btn-circle -me-1"
                            :title="verContrasena ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                            :aria-label="verContrasena ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                            @click="verContrasena = !verContrasena"
                        >
                            <EyeOff v-if="verContrasena" class="size-4 opacity-70" />
                            <Eye v-else class="size-4 opacity-70" />
                        </button>
                    </label>
                </CampoFormulario>

                <button class="btn btn-primary mt-4" :disabled="form.processing">
                    <span v-if="form.processing" class="loading loading-spinner loading-sm"></span>
                    <LogIn v-else class="size-4" />
                    Ingresar
                </button>
            </form>
        </div>
    </GuestLayout>
</template>
