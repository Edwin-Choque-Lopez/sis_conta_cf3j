<script setup>
// Modal para anular un comprobante con su motivo (obligatorio); el comprobante conserva su número
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Ban } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    comprobante: { type: Object, default: null }, // { id, titulo }; null: modal cerrado
    minMotivo: { type: Number, default: 15 },
    maxMotivo: { type: Number, default: 250 },
});

const cf3j_emitir = defineEmits(['cerrar']);

const cf3j_form = useForm({ motivo: '' });

// Cada vez que se abre, el formulario empieza vacío
watch(
    () => cf3j_props.comprobante,
    () => {
        cf3j_form.reset();
        cf3j_form.clearErrors();
    },
);

// Letras, números, espacios y signos de escritura, sin ¿ ? (igual que TEXTO_DESCRIPTIVO en PHP)
const limpiarMotivo = () => {
    cf3j_form.motivo = cf3j_form.motivo.replace(/[^\p{L}\p{N}\s.,;:\-()"'/&%¡!°]/gu, '');
};

// El motivo es obligatorio y con un mínimo de caracteres (sin contar espacios sobrantes)
const cf3j_largoMotivo = computed(() => cf3j_form.motivo.trim().replace(/\s+/g, ' ').length);
const cf3j_ayudaMotivo = computed(() => {
    const cf3j_faltan = cf3j_largoMotivo.value < cf3j_props.minMotivo ? ` · faltan ${cf3j_props.minMotivo - cf3j_largoMotivo.value}` : '';
    return `${cf3j_form.motivo.length} / ${cf3j_props.maxMotivo} caracteres (mínimo ${cf3j_props.minMotivo})${cf3j_faltan}`;
});

const anular = () => {
    cf3j_form.patch(route('comprobantes.anular', cf3j_props.comprobante.id), {
        preserveScroll: true,
        onSuccess: () => cf3j_emitir('cerrar'),
    });
};
</script>

<template>
    <dialog class="modal" :class="{ 'modal-open': comprobante }">
        <form v-if="comprobante" class="modal-box" @submit.prevent="anular">
            <h3 class="flex items-center gap-2 text-lg font-semibold text-error"><Ban class="size-5" /> Anular comprobante</h3>
            <p class="text-sm text-base-content/70 mt-1">{{ comprobante.titulo }}</p>
            <p class="text-sm mt-3">
                El comprobante no se borra: queda marcado como <strong>ANULADO</strong>, conserva su número y ya no se puede editar ni reactivar.
            </p>

            <CampoFormulario etiqueta="Motivo de la anulación" :error="cf3j_form.errors.motivo" :ayuda="cf3j_ayudaMotivo">
                <!-- Con teclas muertas (´ + a) se filtra al terminar de componer la letra, no a mitad -->
                <textarea
                    v-model="cf3j_form.motivo"
                    class="textarea w-full"
                    :class="{ 'textarea-error': cf3j_form.errors.motivo }"
                    rows="3"
                    :minlength="minMotivo"
                    :maxlength="maxMotivo"
                    placeholder="Explique por qué se anula el comprobante"
                    required
                    @input="!$event.isComposing && limpiarMotivo()"
                ></textarea>
            </CampoFormulario>

            <div class="modal-action">
                <button type="button" class="btn btn-ghost" @click="cf3j_emitir('cerrar')">Cancelar</button>
                <button class="btn btn-error" :disabled="cf3j_form.processing || cf3j_largoMotivo < minMotivo">
                    <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                    Anular
                </button>
            </div>
        </form>
        <div class="modal-backdrop" @click="cf3j_emitir('cerrar')"></div>
    </dialog>
</template>
