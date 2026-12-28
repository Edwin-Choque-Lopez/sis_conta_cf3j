<script setup>
// Código de la cuenta: prefijo del padre fijo + correlativo sugerido que el usuario puede cambiar (lo valida el servidor)
import { computed } from 'vue';
import { RotateCcw } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    form: { type: Object, required: true }, // usa form.correlativo y form.errors.correlativo
    prefijo: { type: String, required: true }, // parte fija del código (padre; en el nivel 6, su cuenta de nivel 4)
    digitos: { type: Number, required: true }, // dígitos del correlativo según el nivel (2 o 3)
    sugerido: { type: String, required: true }, // correlativo propuesto (o el actual, al editar); vacío si no quedan de 001 a 099
    avisoSinSugerencia: { type: String, default: '' }, // qué hacer cuando no hay sugerencia
    permitidos: { type: Array, default: () => [] }, // correlativos válidos para el nivel (001–099 y 100…900 en el 5; el bloque en el 6)
    reglaCorrelativo: { type: String, default: '' }, // mensaje si el correlativo no es válido
    ocupados: { type: Array, default: () => [] }, // [{ correlativo, codigo, nombre, estado }] de las cuentas hermanas
    editando: { type: Boolean, default: false }, // true: "sugerido" es el correlativo actual de la cuenta
});

// Solo dígitos, como máximo los del nivel
const limpiar = () => {
    cf3j_props.form.correlativo = cf3j_props.form.correlativo.replace(/\D/g, '').slice(0, cf3j_props.digitos);
};

// Aviso inmediato con el mismo texto del servidor (Cuenta::errorCodigoOcupado y ValidaCorrelativo)
const cf3j_aviso = computed(() => {
    const cf3j_valor = cf3j_props.form.correlativo ?? '';
    if (cf3j_valor === '') return '';
    if (cf3j_valor.length !== cf3j_props.digitos || Number(cf3j_valor) === 0) {
        return `El correlativo debe tener exactamente ${cf3j_props.digitos} dígitos (por ejemplo, ${'1'.padStart(cf3j_props.digitos, '0')}) y no puede ser cero.`;
    }
    if (cf3j_props.permitidos.length && !cf3j_props.permitidos.includes(cf3j_valor)) return cf3j_props.reglaCorrelativo;
    const cf3j_ocupada = cf3j_props.ocupados.find((cf3j_cuentaHermana) => cf3j_cuentaHermana.correlativo === cf3j_valor);
    if (!cf3j_ocupada) return '';
    return cf3j_ocupada.estado
        ? `El código ${cf3j_ocupada.codigo} ya lo usa la cuenta ${cf3j_ocupada.nombre}.`
        : `El código ${cf3j_ocupada.codigo} pertenece a la cuenta desactivada ${cf3j_ocupada.nombre}; puede reactivarla en lugar de crear otra.`;
});

const cf3j_ayuda = computed(() => {
    if (cf3j_props.sugerido === '') return cf3j_props.avisoSinSugerencia;
    if (cf3j_props.form.correlativo === '') {
        return cf3j_props.editando ? 'Vacío: el código no cambia.' : `Vacío: se usará el sugerido (${cf3j_props.prefijo}${cf3j_props.sugerido}).`;
    }
    return `${cf3j_props.editando ? 'Actual' : 'Sugerido'}: ${cf3j_props.sugerido}. Puede cambiar los ${cf3j_props.digitos} últimos dígitos.`;
});

</script>

<template>
    <CampoFormulario etiqueta="Código" :error="form.errors?.correlativo || cf3j_aviso" :ayuda="cf3j_ayuda">
        <div class="join">
            <span class="join-item flex items-center px-3 border border-base-300 bg-base-200 font-mono" title="Código de la cuenta padre (fijo)">
                {{ prefijo }}
            </span>
            <input
                v-model="form.correlativo"
                class="input join-item font-mono w-24"
                :class="{ 'input-error': form.errors?.correlativo || cf3j_aviso }"
                :maxlength="digitos"
                inputmode="numeric"
                :placeholder="sugerido"
                aria-label="Correlativo"
                @input="limpiar"
            />
            <button
                v-if="sugerido"
                type="button"
                class="btn join-item"
                :disabled="form.correlativo === sugerido"
                :title="editando ? 'Volver al código actual' : 'Volver al código sugerido'"
                @click="form.correlativo = sugerido"
            >
                <RotateCcw class="size-4" /> {{ editando ? 'Actual' : 'Sugerido' }}
            </button>
        </div>
    </CampoFormulario>
</template>
