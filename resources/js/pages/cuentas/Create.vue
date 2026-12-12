<!-- [EJEMPLO] Formulario para crear una cuenta (CuentaController@create / @store) -->
<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import CuentaForm from '@/components/cuentas/CuentaForm.vue';

defineProps({
    padres: { type: Array, default: () => [] },
});

const form = useForm({
    codigo: '',
    nombre: '',
    tipo: '',
    nivel: 1,
    cuenta_padre_id: null,
    es_de_movimiento: false,
});

const guardar = () => form.post(route('cuentas.store'));
</script>

<template>
    <AppLayout titulo="Nueva cuenta">
        <form class="card bg-base-100 shadow max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <CuentaForm :form="form" :padres="padres" />
                <div class="card-actions justify-end mt-4">
                    <Link :href="route('cuentas.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="form.processing">Guardar</button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
