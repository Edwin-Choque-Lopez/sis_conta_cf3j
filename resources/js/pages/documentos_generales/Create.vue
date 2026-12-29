<script setup>
// Subir un documento general (DocumentoGeneralController@create / @store)
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import DocumentoGeneralForm from '@/components/documentos_generales/DocumentoGeneralForm.vue';
import { useGuardado } from '@/composables/useGuardado';

defineProps({
    tipos: { type: Object, required: true },
    maxDatos: { type: Number, default: 10 },
    maxMb: { type: Number, default: 10 },
});

const cf3j_form = useForm({
    tipo: '',
    titulo: '',
    numero: '',
    fecha_documento: '',
    relacionado: '',
    descripcion: '',
    datos_adicionales: [],
    archivo: null,
});

// Si el número ya existe en ese tipo, el servidor pide confirmarlo
const { guardar: guardarFormulario } = useGuardado();
const guardar = () => guardarFormulario(cf3j_form, 'post', route('documentos_generales.store'));
</script>

<template>
    <AppLayout titulo="Subir documento" subtitulo="Contratos, solicitudes, reglamentos y otros">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <DocumentoGeneralForm :form="cf3j_form" :tipos="tipos" :max-datos="maxDatos" :max-mb="maxMb" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('documentos_generales.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="cf3j_form.processing || !cf3j_form.tipo">
                        <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                        <Save v-else class="size-4" />
                        Guardar
                    </button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
