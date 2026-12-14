<script setup>
// Registrar una entidad (EntidadController@create / @store)
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import EntidadForm from '@/components/entidades/EntidadForm.vue';

defineProps({
    tiposEntidad: { type: Object, required: true },
    tiposPersona: { type: Object, required: true },
});

const form = useForm({
    tipo_persona: 'JURIDICA',
    tipo_entidad: '',
    nit_ci: '',
    razon_social: '',
});

const guardar = () => form.post(route('entidades.store'));
</script>

<template>
    <AppLayout titulo="Nueva entidad" subtitulo="Persona o empresa con la que trabaja el Campo Ferial">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <EntidadForm :form="form" :tipos-entidad="tiposEntidad" :tipos-persona="tiposPersona" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('entidades.index')" class="btn btn-ghost">Cancelar</Link>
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
