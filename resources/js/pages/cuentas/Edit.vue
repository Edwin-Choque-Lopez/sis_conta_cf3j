<!-- [EJEMPLO] Formulario para editar una cuenta (CuentaController@edit / @update) -->
<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import CuentaForm from '@/components/cuentas/CuentaForm.vue';

const props = defineProps({
    cuenta: { type: Object, required: true },
    padres: { type: Array, default: () => [] },
});

const form = useForm({
    codigo: props.cuenta.codigo,
    nombre: props.cuenta.nombre,
    tipo: props.cuenta.tipo,
    nivel: props.cuenta.nivel,
    cuenta_padre_id: props.cuenta.cuenta_padre_id,
    es_de_movimiento: props.cuenta.es_de_movimiento,
});

const guardar = () => form.put(route('cuentas.update', props.cuenta.id));
</script>

<template>
    <AppLayout :titulo="`Editar cuenta ${cuenta.codigo}`">
        <form class="card bg-base-100 shadow max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <CuentaForm :form="form" :padres="padres" />
                <div class="card-actions justify-end mt-4">
                    <Link :href="route('cuentas.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="form.processing">Guardar cambios</button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
