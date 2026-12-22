<script setup>
// Modal para registrar a mano la cotización de un día o corregir una guardada (la fecha no se cambia al corregir)
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Coins } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import { filtrarCotizacion } from '@/utils/montos';

const cf3j_props = defineProps({
    abierto: { type: Boolean, default: false },
    cotizacion: { type: Object, default: null }, // null: registrar una nueva
    hoy: { type: String, required: true },
});

const cf3j_emitir = defineEmits(['cerrar']);

const cf3j_form = useForm({ fecha: '', valor_usd: '', valor_ufv: '' });

// Cada vez que se abre, toma los datos de la cotización o empieza vacío con la fecha de hoy
watch(
    () => cf3j_props.abierto,
    () => {
        cf3j_form.clearErrors();
        cf3j_form.fecha = cf3j_props.cotizacion?.fecha ?? cf3j_props.hoy;
        cf3j_form.valor_usd = cf3j_props.cotizacion?.valor_usd ?? '';
        cf3j_form.valor_ufv = cf3j_props.cotizacion?.valor_ufv ?? '';
    },
);

const guardar = () => {
    const cf3j_opciones = { preserveScroll: true, onSuccess: () => cf3j_emitir('cerrar') };
    if (cf3j_props.cotizacion) {
        cf3j_form.put(route('cotizaciones.update', cf3j_props.cotizacion.id), cf3j_opciones);
    } else {
        cf3j_form.post(route('cotizaciones.store'), cf3j_opciones);
    }
};
</script>

<template>
    <dialog class="modal" :class="{ 'modal-open': abierto }">
        <form v-if="abierto" class="modal-box" @submit.prevent="guardar">
            <h3 class="flex items-center gap-2 text-lg font-semibold">
                <Coins class="size-5" /> {{ cotizacion ? `Corregir la cotización del ${cotizacion.fecha_texto}` : 'Registrar cotización a mano' }}
            </h3>
            <p v-if="cotizacion" class="text-sm mt-3">Los comprobantes ya registrados conservan el tipo de cambio con el que se guardaron.</p>

            <CampoFormulario v-if="!cotizacion" etiqueta="Fecha" :error="cf3j_form.errors.fecha">
                <input v-model="cf3j_form.fecha" type="date" class="input w-full" :class="{ 'input-error': cf3j_form.errors.fecha }" :max="hoy" required />
            </CampoFormulario>

            <CampoFormulario etiqueta="Dólar (Bs por 1 $us)" :error="cf3j_form.errors.valor_usd" ayuda="Hasta 4 decimales">
                <input
                    v-model="cf3j_form.valor_usd"
                    type="text"
                    inputmode="decimal"
                    class="input w-full font-mono"
                    :class="{ 'input-error': cf3j_form.errors.valor_usd }"
                    placeholder="0.00"
                    required
                    @input="cf3j_form.valor_usd = filtrarCotizacion(cf3j_form.valor_usd, 4)"
                />
            </CampoFormulario>

            <CampoFormulario etiqueta="UFV (Bs por 1 UFV)" :error="cf3j_form.errors.valor_ufv" ayuda="Hasta 5 decimales">
                <input
                    v-model="cf3j_form.valor_ufv"
                    type="text"
                    inputmode="decimal"
                    class="input w-full font-mono"
                    :class="{ 'input-error': cf3j_form.errors.valor_ufv }"
                    placeholder="0.00000"
                    required
                    @input="cf3j_form.valor_ufv = filtrarCotizacion(cf3j_form.valor_ufv, 5)"
                />
            </CampoFormulario>

            <div class="modal-action">
                <button type="button" class="btn btn-ghost" @click="cf3j_emitir('cerrar')">Cancelar</button>
                <button class="btn btn-primary" :disabled="cf3j_form.processing">
                    <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                    Guardar
                </button>
            </div>
        </form>
        <div class="modal-backdrop" @click="cf3j_emitir('cerrar')"></div>
    </dialog>
</template>
