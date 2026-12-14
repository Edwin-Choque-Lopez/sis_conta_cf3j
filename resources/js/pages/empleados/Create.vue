<script setup>
// Registrar un empleado (EmpleadoController@create / @store)
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import EmpleadoForm from '@/components/empleados/EmpleadoForm.vue';

const form = useForm({
    ci: '',
    nombres: '',
    apellidos: '',
    cargo: '',
});

const guardar = () => form.post(route('empleados.store'));
</script>

<template>
    <AppLayout titulo="Nuevo empleado" subtitulo="Todos los campos son obligatorios">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <EmpleadoForm :form="form" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('empleados.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="form.processing">
                        <span v-if="form.processing" class="loading loading-spinner loading-sm"></span>
                        <Save v-else class="size-4" />
                        Guardar
                    </button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
