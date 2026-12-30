<script setup>
// Campos de una deuda por cobrar, compartidos por Edit y Enlazar; el backend vuelve a validar todo
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import { filtrarMonto } from '@/utils/montos';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
    deudor: { type: Object, required: true }, // { tipo: 'entidad' | 'personal', nombre }: sale del comprobante y no se edita
});

// Solo letras, espacios y signos de puntuación (igual que OBSERVACIONES en StorePartidaRequest)
const limpiarObservaciones = () => {
    cf3j_props.form.observaciones = cf3j_props.form.observaciones.replace(/[^\p{L}\s.,;:\-()"'/¡!¿?]/gu, '');
};
</script>

<template>
    <CampoFormulario :etiqueta="deudor.tipo === 'personal' ? 'Personal' : 'Entidad'" ayuda="Es la razón social del comprobante: no se puede cambiar">
        <input :value="deudor.nombre" type="text" class="input w-full" disabled />
    </CampoFormulario>

    <div class="grid sm:grid-cols-3 gap-x-4">
        <CampoFormulario etiqueta="Monto (Bs)" :error="form.errors.monto || form.errors.comprobante_id">
            <input
                v-model="form.monto"
                type="text"
                inputmode="decimal"
                class="input w-full font-mono text-right"
                :class="{ 'input-error': form.errors.monto }"
                placeholder="0.00"
                required
                @input="form.monto = filtrarMonto(form.monto)"
            />
        </CampoFormulario>
        <CampoFormulario
            class="sm:col-span-2"
            etiqueta="Observaciones"
            opcional
            :error="form.errors.observaciones"
            :ayuda="`${form.observaciones.length} / 250 caracteres. Solo letras y signos de puntuación`"
        >
            <textarea v-model="form.observaciones" class="textarea w-full" :class="{ 'textarea-error': form.errors.observaciones }" rows="2" maxlength="250" @input="limpiarObservaciones"></textarea>
        </CampoFormulario>
    </div>
</template>
