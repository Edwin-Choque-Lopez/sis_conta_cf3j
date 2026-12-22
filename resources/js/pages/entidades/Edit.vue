<script setup>
// Editar una entidad (EntidadController@edit / @update)
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import EntidadForm from '@/components/entidades/EntidadForm.vue';
import { useGuardado } from '@/composables/useGuardado';

const cf3j_props = defineProps({
    entidad: { type: Object, required: true },
    tiposEntidad: { type: Object, required: true },
    tiposDocumento: { type: Object, required: true },
});

const cf3j_form = useForm({
    tipo_entidad: cf3j_props.entidad.tipo_entidad,
    tipo_documento: cf3j_props.entidad.tipo_documento,
    nit_ci: cf3j_props.entidad.nit_ci,
    razon_social: cf3j_props.entidad.razon_social,
});

// Si el nombre ya sale en comprobantes, el servidor pide confirmarlo
const { guardar: guardarFormulario } = useGuardado();
const guardar = () => guardarFormulario(cf3j_form, 'put', route('entidades.update', cf3j_props.entidad.id));
</script>

<template>
    <AppLayout :titulo="`Editar entidad: ${entidad.razon_social}`">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <div v-if="!entidad.estado" role="alert" class="alert alert-warning alert-soft">
                    Esta entidad está desactivada.
                </div>

                <EntidadForm :form="cf3j_form" :tipos-entidad="tiposEntidad" :tipos-documento="tiposDocumento" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('entidades.show', entidad.id)" class="btn btn-ghost">Cancelar</Link>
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
