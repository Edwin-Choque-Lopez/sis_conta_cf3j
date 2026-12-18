<script setup>
// Registrar una entidad (EntidadController@create / @store)
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import EntidadForm from '@/components/entidades/EntidadForm.vue';

defineProps({
    tiposEntidad: { type: Object, required: true },
    tiposDocumento: { type: Object, required: true },
});

const cf3j_form = useForm({
    tipo_entidad: '',
    tipo_documento: '',
    nit_ci: '',
    razon_social: '',
});

const guardar = () => cf3j_form.post(route('entidades.store'));
</script>

<template>
    <AppLayout titulo="Nueva entidad" subtitulo="Persona, empresa u otro con quien trabaja el Campo Ferial">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <EntidadForm :form="cf3j_form" :tipos-entidad="tiposEntidad" :tipos-documento="tiposDocumento" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('entidades.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="cf3j_form.processing">
                        <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                        <Save v-else class="size-4" />
                        Guardar
                    </button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
