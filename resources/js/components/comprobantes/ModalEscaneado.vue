<script setup>
// Modal para subir o reemplazar el comprobante escaneado y firmado (un PDF de hasta 10 MB); el servidor vuelve a validar
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { FileUp } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    comprobante: { type: Object, default: null }, // { id, titulo, reemplazar }; null: modal cerrado
    maxMb: { type: Number, default: 10 },
});

const cf3j_emitir = defineEmits(['cerrar']);

const cf3j_form = useForm({ archivo: null });
const cf3j_entrada = ref(null);
const cf3j_errorLocal = ref('');

// Cada vez que se abre, el formulario empieza vacío
watch(
    () => cf3j_props.comprobante,
    () => {
        cf3j_form.reset();
        cf3j_form.clearErrors();
        cf3j_errorLocal.value = '';
        if (cf3j_entrada.value) {
            cf3j_entrada.value.value = '';
        }
    },
);

// Revisa el archivo elegido antes de enviarlo (solo ayuda: el servidor valida de nuevo)
const elegirArchivo = (cf3j_evento) => {
    const cf3j_archivo = cf3j_evento.target.files[0] ?? null;
    cf3j_form.clearErrors();
    cf3j_errorLocal.value = '';

    if (cf3j_archivo && !cf3j_archivo.name.toLowerCase().endsWith('.pdf')) {
        cf3j_errorLocal.value = 'El escaneado debe ser un archivo PDF.';
    } else if (cf3j_archivo && cf3j_archivo.size > cf3j_props.maxMb * 1024 * 1024) {
        cf3j_errorLocal.value = `El PDF no puede pesar más de ${cf3j_props.maxMb} MB.`;
    }

    cf3j_form.archivo = cf3j_errorLocal.value ? null : cf3j_archivo;
};

const cf3j_error = computed(() => cf3j_errorLocal.value || cf3j_form.errors.archivo);

const enviar = () => {
    const cf3j_ruta = cf3j_props.comprobante.reemplazar ? 'comprobantes.escaneado.reemplazar' : 'comprobantes.escaneado.subir';
    cf3j_form.post(route(cf3j_ruta, cf3j_props.comprobante.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => cf3j_emitir('cerrar'),
    });
};
</script>

<template>
    <dialog class="modal" :class="{ 'modal-open': comprobante }">
        <form v-if="comprobante" class="modal-box" @submit.prevent="enviar">
            <h3 class="flex items-center gap-2 text-lg font-semibold">
                <FileUp class="size-5" /> {{ comprobante.reemplazar ? 'Reemplazar escaneado' : 'Subir escaneado' }}
            </h3>
            <p class="text-sm text-base-content/70 mt-1">{{ comprobante.titulo }}</p>
            <p v-if="comprobante.reemplazar" class="text-sm mt-3">El escaneado actual se borrará y quedará el nuevo archivo.</p>

            <CampoFormulario etiqueta="Comprobante firmado y escaneado" :error="cf3j_error" :ayuda="`Solo PDF, hasta ${maxMb} MB`">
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
                <button class="btn btn-primary" :disabled="cf3j_form.processing || !cf3j_form.archivo">
                    <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                    {{ comprobante.reemplazar ? 'Reemplazar' : 'Subir' }}
                </button>
            </div>
        </form>
        <div class="modal-backdrop" @click="cf3j_emitir('cerrar')"></div>
    </dialog>
</template>
