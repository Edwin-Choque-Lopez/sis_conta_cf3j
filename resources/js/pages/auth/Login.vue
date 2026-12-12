<!-- [CONFIG] Página de inicio de sesión (la renderiza LoginController@create) -->
<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { Mail, Lock, LogIn } from 'lucide-vue-next';
import GuestLayout from '@/layouts/GuestLayout.vue';

// useForm guarda los datos, el estado "processing" y los errores de validación de Laravel
const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const enviar = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Iniciar sesión" />

    <GuestLayout>
        <div class="card bg-base-100 shadow-xl">
            <form class="card-body" @submit.prevent="enviar">
                <h2 class="card-title">Iniciar sesión</h2>

                <fieldset class="fieldset">
                    <legend class="fieldset-legend">Correo electrónico</legend>
                    <label class="input w-full" :class="{ 'input-error': form.errors.email }">
                        <Mail class="size-4 opacity-60" />
                        <input v-model="form.email" type="email" autocomplete="username" autofocus required />
                    </label>
                    <p v-if="form.errors.email" class="label text-error">{{ form.errors.email }}</p>
                </fieldset>

                <fieldset class="fieldset">
                    <legend class="fieldset-legend">Contraseña</legend>
                    <label class="input w-full" :class="{ 'input-error': form.errors.password }">
                        <Lock class="size-4 opacity-60" />
                        <input v-model="form.password" type="password" autocomplete="current-password" required />
                    </label>
                    <p v-if="form.errors.password" class="label text-error">{{ form.errors.password }}</p>
                </fieldset>

                <label class="label cursor-pointer gap-2 mt-2">
                    <input v-model="form.remember" type="checkbox" class="checkbox checkbox-sm checkbox-primary" />
                    Recordarme
                </label>

                <button class="btn btn-primary mt-4" :disabled="form.processing">
                    <span v-if="form.processing" class="loading loading-spinner loading-sm"></span>
                    <LogIn v-else class="size-4" />
                    Ingresar
                </button>
            </form>
        </div>
    </GuestLayout>
</template>
