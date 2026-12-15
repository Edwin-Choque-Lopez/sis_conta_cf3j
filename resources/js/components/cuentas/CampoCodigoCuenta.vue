<script setup>
// Código de la cuenta: prefijo del padre fijo + correlativo sugerido que el usuario puede cambiar (lo valida el servidor)
import { computed } from 'vue';
import { RotateCcw } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const props = defineProps({
    form: { type: Object, required: true }, // usa form.correlativo y form.errors.correlativo
    prefijo: { type: String, required: true }, // código de la cuenta padre
    digitos: { type: Number, required: true }, // dígitos del correlativo según el nivel (2 o 3)
    sugerido: { type: String, required: true }, // correlativo propuesto (o el actual, al editar)
    ocupados: { type: Array, default: () => [] }, // [{ correlativo, codigo, nombre, estado }] de las cuentas hermanas
    editando: { type: Boolean, default: false }, // true: "sugerido" es el correlativo actual de la cuenta
});

// Solo dígitos, como máximo los del nivel
const limpiar = () => {
    props.form.correlativo = props.form.correlativo.replace(/\D/g, '').slice(0, props.digitos);
};

// Aviso inmediato con el mismo texto del servidor (Cuenta::errorCodigoOcupado y ValidaCorrelativo)
const aviso = computed(() => {
    const valor = props.form.correlativo ?? '';
    if (valor === '') return '';
    if (valor.length !== props.digitos || Number(valor) === 0) {
        return `El correlativo debe tener exactamente ${props.digitos} dígitos (por ejemplo, ${'1'.padStart(props.digitos, '0')}) y no puede ser cero.`;
    }
    const ocupada = props.ocupados.find((c) => c.correlativo === valor);
    if (!ocupada) return '';
    return ocupada.estado
        ? `El código ${ocupada.codigo} ya lo usa la cuenta ${ocupada.nombre}.`
        : `El código ${ocupada.codigo} pertenece a la cuenta desactivada ${ocupada.nombre}; puede reactivarla en lugar de crear otra.`;
});

const ayuda = computed(() => {
    if (props.form.correlativo === '') {
        return props.editando ? 'Vacío: el código no cambia.' : `Vacío: se usará el sugerido (${props.prefijo}${props.sugerido}).`;
    }
    return `${props.editando ? 'Actual' : 'Sugerido'}: ${props.sugerido}. Puede cambiar los ${props.digitos} últimos dígitos.`;
});

</script>

<template>
    <CampoFormulario etiqueta="Código" :error="form.errors?.correlativo || aviso" :ayuda="ayuda">
        <div class="join">
            <span class="join-item flex items-center px-3 border border-base-300 bg-base-200 font-mono" title="Código de la cuenta padre (fijo)">
                {{ prefijo }}
            </span>
            <input
                v-model="form.correlativo"
                class="input join-item font-mono w-24"
                :class="{ 'input-error': form.errors?.correlativo || aviso }"
                :maxlength="digitos"
                inputmode="numeric"
                :placeholder="sugerido"
                aria-label="Correlativo"
                @input="limpiar"
            />
            <button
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
