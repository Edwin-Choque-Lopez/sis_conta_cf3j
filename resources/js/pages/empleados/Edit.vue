<script setup>
// Editar los datos de un empleado (EmpleadoController@edit / @update)
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import EmpleadoForm from '@/components/empleados/EmpleadoForm.vue';

const cf3j_props = defineProps({
    empleado: { type: Object, required: true },
});

const cf3j_form = useForm({
    ci: cf3j_props.empleado.ci,
    nombres: cf3j_props.empleado.nombres,
    apellidos: cf3j_props.empleado.apellidos,
    cargo: cf3j_props.empleado.cargo,
});

const guardar = () => cf3j_form.put(route('empleados.update', cf3j_props.empleado.id));
</script>

<template>
    <AppLayout :titulo="`Editar empleado: ${empleado.nombres} ${empleado.apellidos}`">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <div v-if="!empleado.estado" role="alert" class="alert alert-warning alert-soft">
                    Este empleado está desactivado: su usuario no puede iniciar sesión.
                </div>

                <EmpleadoForm :form="cf3j_form" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('empleados.index')" class="btn btn-ghost">Cancelar</Link>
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
