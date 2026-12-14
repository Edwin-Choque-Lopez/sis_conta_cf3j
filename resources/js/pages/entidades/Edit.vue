<script setup>
// Editar una entidad (EntidadController@edit / @update)
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import EntidadForm from '@/components/entidades/EntidadForm.vue';

const props = defineProps({
    entidad: { type: Object, required: true },
    tiposEntidad: { type: Object, required: true },
    tiposPersona: { type: Object, required: true },
});

const form = useForm({
    tipo_persona: props.entidad.tipo_persona,
    tipo_entidad: props.entidad.tipo_entidad,
    nit_ci: props.entidad.nit_ci,
    razon_social: props.entidad.razon_social,
});

const guardar = () => form.put(route('entidades.update', props.entidad.id));
</script>

<template>
    <AppLayout :titulo="`Editar entidad: ${entidad.razon_social}`">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <div v-if="!entidad.estado" role="alert" class="alert alert-warning alert-soft">
                    Esta entidad está desactivada.
                </div>

                <EntidadForm :form="form" :tipos-entidad="tiposEntidad" :tipos-persona="tiposPersona" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('entidades.show', entidad.id)" class="btn btn-ghost">Cancelar</Link>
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
