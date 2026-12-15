<script setup>
// Editar el nombre y los permisos de un rol (RolController@edit / @update)
import { Link, useForm } from '@inertiajs/vue3';
import { Save, Users } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import RolForm from '@/components/roles/RolForm.vue';

const cf3j_props = defineProps({
    rol: { type: Object, required: true },
    modulos: { type: Array, required: true },
});

const cf3j_form = useForm({
    name: cf3j_props.rol.name,
    permisos: [...cf3j_props.rol.permisos],
});

const guardar = () => cf3j_form.put(route('roles.update', cf3j_props.rol.id));
</script>

<template>
    <AppLayout :titulo="`Editar rol: ${rol.name}`">
        <form class="card bg-base-100 border border-base-300" @submit.prevent="guardar">
            <div class="card-body">
                <div v-if="rol.usuarios > 0" role="alert" class="alert alert-info alert-soft">
                    <Users class="size-4" />
                    <span>Los cambios afectarán de inmediato a {{ rol.usuarios }} usuario(s) con este rol.</span>
                </div>

                <RolForm :form="cf3j_form" :modulos="modulos" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('roles.index')" class="btn btn-ghost">Cancelar</Link>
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
