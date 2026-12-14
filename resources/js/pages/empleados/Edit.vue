<script setup>
// Editar los datos de un empleado (EmpleadoController@edit / @update)
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import EmpleadoForm from '@/components/empleados/EmpleadoForm.vue';

const props = defineProps({
    empleado: { type: Object, required: true },
});

const form = useForm({
    ci: props.empleado.ci,
    nombres: props.empleado.nombres,
    apellidos: props.empleado.apellidos,
    cargo: props.empleado.cargo,
});

const guardar = () => form.put(route('empleados.update', props.empleado.id));
</script>

<template>
    <AppLayout :titulo="`Editar empleado: ${empleado.nombres} ${empleado.apellidos}`">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <div v-if="!empleado.estado" role="alert" class="alert alert-warning alert-soft">
                    Este empleado está desactivado: su usuario no puede iniciar sesión.
                </div>

                <EmpleadoForm :form="form" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('empleados.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="form.processing">
                        <span v-if="form.processing" class="loading loading-spinner loading-sm"></span>
                        <Save v-else class="size-4" />
                        Guardar cambios
                    </button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
