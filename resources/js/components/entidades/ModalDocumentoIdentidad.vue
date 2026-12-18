<script setup>
// Modal para subir un documento de identidad (CI o NIT) de una entidad o reemplazar su PDF; el servidor vuelve a validar
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { FileUp } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    entidadId: { type: Number, required: true },
    documento: { type: Object, default: null }, // { id, tipo } al reemplazar, { nuevo: true } al subir; null: cerrado
    tipos: { type: Object, required: true }, // { CI: 'Cédula de identidad', NIT: 'NIT' }
    maxMb: { type: Number, default: 10 },
});

const cf3j_emitir = defineEmits(['cerrar']);

const cf3j_form = useForm({ tipo: '', archivo: null });
const cf3j_entrada = ref(null);
const cf3j_errorLocal = ref('');
const cf3j_reemplazar = computed(() => Boolean(cf3j_props.documento?.id));

// Cada vez que se abre, el formulario empieza vacío
watch(
    () => cf3j_props.documento,
    () => {
        cf3j_form.reset();
        cf3j_form.clearErrors();
        cf3j_errorLocal.value = '';
        if (cf3j_entrada.value) {
            cf3j_entrada.value.value = '';
        }
    },
);

// Revisa el archivo elegido antes de enviarlo (solo ayuda)
const elegirArchivo = (cf3j_evento) => {
    const cf3j_archivo = cf3j_evento.target.files[0] ?? null;
    cf3j_form.clearErrors('archivo');
    cf3j_errorLocal.value = '';

    if (cf3j_archivo && !cf3j_archivo.name.toLowerCase().endsWith('.pdf')) {
        cf3j_errorLocal.value = 'El documento debe ser un archivo PDF.';
    } else if (cf3j_archivo && cf3j_archivo.size > cf3j_props.maxMb * 1024 * 1024) {
        cf3j_errorLocal.value = `El PDF no puede pesar más de ${cf3j_props.maxMb} MB.`;
    }

    cf3j_form.archivo = cf3j_errorLocal.value ? null : cf3j_archivo;
};

const cf3j_error = computed(() => cf3j_errorLocal.value || cf3j_form.errors.archivo);

const enviar = () => {
    const cf3j_url = cf3j_reemplazar.value
        ? route('entidades.documentos.reemplazar', { entidad: cf3j_props.entidadId, documento: cf3j_props.documento.id })
        : route('entidades.documentos.subir', cf3j_props.entidadId);

    cf3j_form.post(cf3j_url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => cf3j_emitir('cerrar'),
    });
};
</script>

<template>
    <dialog class="modal" :class="{ 'modal-open': documento }">
        <form v-if="documento" class="modal-box" @submit.prevent="enviar">
            <h3 class="flex items-center gap-2 text-lg font-semibold">
                <FileUp class="size-5" /> {{ cf3j_reemplazar ? `Reemplazar ${documento.tipo}` : 'Subir documento de identidad' }}
            </h3>
            <p v-if="cf3j_reemplazar" class="text-sm mt-3">El archivo actual se borrará y quedará el nuevo.</p>

            <CampoFormulario v-else etiqueta="Tipo de documento" :error="cf3j_form.errors.tipo">
                <select v-model="cf3j_form.tipo" class="select w-full" :class="{ 'select-error': cf3j_form.errors.tipo }" required>
                    <option value="" disabled>Elija CI o NIT</option>
                    <option v-for="(cf3j_etiqueta, cf3j_codigo) in tipos" :key="cf3j_codigo" :value="cf3j_codigo">{{ cf3j_etiqueta }}</option>
                </select>
            </CampoFormulario>

            <CampoFormulario etiqueta="Documento escaneado" :error="cf3j_error" :ayuda="`Solo PDF, hasta ${maxMb} MB`">
                <input
                    ref="cf3j_entrada"
                    type="file"
                    accept="application/pdf,.pdf"
                    class="file-input w-full"
                    :class="{ 'file-input-error': cf3j_error }"
                    required
                    @change="elegirArchivo"
                />
            </CampoFormulario>

            <progress v-if="cf3j_form.progress" class="progress progress-primary w-full mt-2" :value="cf3j_form.progress.percentage" max="100"></progress>

            <div class="modal-action">
                <button type="button" class="btn btn-ghost" @click="cf3j_emitir('cerrar')">Cancelar</button>
                <button class="btn btn-primary" :disabled="cf3j_form.processing || !cf3j_form.archivo || (!cf3j_reemplazar && !cf3j_form.tipo)">
                    <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                    {{ cf3j_reemplazar ? 'Reemplazar' : 'Subir' }}
                </button>
            </div>
        </form>
        <div class="modal-backdrop" @click="cf3j_emitir('cerrar')"></div>
    </dialog>
</template>
