<script setup>
// Crear un rol y asignarle permisos (RolController@create / @store)
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import RolForm from '@/components/roles/RolForm.vue';

defineProps({
    modulos: { type: Array, required: true },
});

const form = useForm({
    name: '',
    permisos: [],
});

const guardar = () => form.post(route('roles.store'));
</script>

<template>
    <AppLayout titulo="Nuevo rol" subtitulo="Marque los permisos que tendrán los usuarios con este rol">
        <form class="card bg-base-100 border border-base-300" @submit.prevent="guardar">
            <div class="card-body">
                <RolForm :form="form" :modulos="modulos" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('roles.index')" class="btn btn-ghost">Cancelar</Link>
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
