<script setup>
// Página de inicio de sesión (la renderiza LoginController@create): solo correo y contraseña
import { Head, useForm } from '@inertiajs/vue3';
import { Mail, LogIn } from 'lucide-vue-next';
import GuestLayout from '@/layouts/GuestLayout.vue';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import CampoPassword from '@/components/ui/CampoPassword.vue';
import MensajesFlash from '@/components/ui/MensajesFlash.vue';

// useForm guarda los datos, el estado "processing" y los errores de validación de Laravel
const cf3j_form = useForm({
    email: '',
    password: '',
});

const enviar = () => {
    cf3j_form.post(route('login'), {
        onFinish: () => cf3j_form.reset('password'),
    });
};
</script>

<template>
    <Head title="Iniciar sesión" />

    <GuestLayout>
        <!-- Avisos como "Su cuenta fue desactivada" -->
        <MensajesFlash />

        <div class="card bg-base-100 border border-base-300 shadow-sm">
            <form class="card-body" @submit.prevent="enviar">
                <h2 class="card-title">Iniciar sesión</h2>

                <CampoFormulario etiqueta="Correo electrónico" :error="cf3j_form.errors.email">
                    <label class="input w-full" :class="{ 'input-error': cf3j_form.errors.email }">
                        <Mail class="size-4 opacity-60" />
                        <input v-model="cf3j_form.email" type="email" autocomplete="username" autofocus required />
                    </label>
                </CampoFormulario>

                <CampoFormulario etiqueta="Contraseña" :error="cf3j_form.errors.password">
                    <CampoPassword
                        v-model="cf3j_form.password"
                        :error="cf3j_form.errors.password"
                        autocomplete="current-password"
                        maxlength="255"
                        requerido
                    />
                </CampoFormulario>

                <button class="btn btn-primary mt-4" :disabled="cf3j_form.processing">
                    <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                    <LogIn v-else class="size-4" />
                    Ingresar
                </button>
            </form>
        </div>
    </GuestLayout>
</template>
