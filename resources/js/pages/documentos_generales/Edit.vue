<script setup>
// Editar un documento general y, si hace falta, cambiar su PDF (DocumentoGeneralController@edit / @update)
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import DocumentoGeneralForm from '@/components/documentos_generales/DocumentoGeneralForm.vue';
import { useGuardado } from '@/composables/useGuardado';

const cf3j_props = defineProps({
    documento: { type: Object, required: true },
    tipos: { type: Object, required: true },
    maxDatos: { type: Number, default: 10 },
    maxMb: { type: Number, default: 10 },
});

const cf3j_form = useForm({
    tipo: cf3j_props.documento.tipo,
    titulo: cf3j_props.documento.titulo,
    numero: cf3j_props.documento.numero ?? '',
    fecha_documento: cf3j_props.documento.fecha_documento ?? '',
    relacionado: cf3j_props.documento.relacionado ?? '',
    descripcion: cf3j_props.documento.descripcion ?? '',
    datos_adicionales: cf3j_props.documento.datos_adicionales.map((cf3j_fila) => ({ ...cf3j_fila })),
    archivo: null,
});

// Va por POST porque puede llevar un archivo
const { guardar: guardarFormulario } = useGuardado();
const guardar = () => guardarFormulario(cf3j_form, 'post', route('documentos_generales.update', cf3j_props.documento.id));
</script>

<template>
    <AppLayout titulo="Editar documento" :subtitulo="documento.titulo">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <DocumentoGeneralForm :form="cf3j_form" :tipos="tipos" :max-datos="maxDatos" :max-mb="maxMb" editando />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('documentos_generales.show', documento.id)" class="btn btn-ghost">Cancelar</Link>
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
