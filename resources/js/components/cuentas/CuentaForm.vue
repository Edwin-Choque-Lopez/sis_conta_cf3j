<script setup>
// Campos editables de una cuenta (nombre, descripción y clasificación del flujo de efectivo), compartido por Create, Edit y Show (bloqueado con soloLectura)
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
    flujos: { type: Object, default: null }, // { valor: etiqueta }; null si la cuenta no se clasifica (o no se edita)
    soloLectura: { type: Boolean, default: false }, // Show.vue: campos bloqueados, sin contadores
});

// Mismos límites que StoreCuentaRequest (MAX_NOMBRE y MAX_DESCRIPCION)
const MAX_NOMBRE = 100;
const MAX_DESCRIPCION = 250;

// Nombre en mayúsculas: letras, números, espacios y . , - ( ) " / & (el servidor vuelve a validar)
const limpiarNombre = () => {
    cf3j_props.form.nombre_cuenta = cf3j_props.form.nombre_cuenta.toUpperCase().replace(/[^\p{L}\p{N}\s.,\-()"/&]/gu, '');
};

// Descripción: letras, números, espacios y signos de escritura . , ; : - ( ) " ' / & % ¡ ! (sin ¿ ?)
const limpiarDescripcion = () => {
    cf3j_props.form.descripcion_uso = (cf3j_props.form.descripcion_uso ?? '').replace(/[^\p{L}\p{N}\s.,;:\-()"'/&%¡!°]/gu, '');
};
</script>

<template>
    <CampoFormulario
        etiqueta="Nombre de la cuenta"
        :error="form.errors?.nombre_cuenta"
        :ayuda="soloLectura ? '' : `${(form.nombre_cuenta ?? '').length}/${MAX_NOMBRE} caracteres`"
    >
        <!-- Con teclas muertas (´ + a) se filtra al terminar de componer la letra, no a mitad -->
        <input
            v-model="form.nombre_cuenta"
            class="input w-full"
            :class="{ 'input-error': form.errors?.nombre_cuenta, 'bg-base-200 cursor-default': soloLectura }"
            :maxlength="MAX_NOMBRE"
            :readonly="soloLectura"
            :autofocus="!soloLectura"
            @input="!$event.isComposing && limpiarNombre()"
        />
    </CampoFormulario>

    <CampoFormulario
        etiqueta="Descripción de uso"
        :opcional="!soloLectura"
        :error="form.errors?.descripcion_uso"
        :ayuda="soloLectura ? '' : `${(form.descripcion_uso ?? '').length}/${MAX_DESCRIPCION} caracteres`"
    >
        <!-- Con teclas muertas (´ + a) se filtra al terminar de componer la letra, no a mitad -->
        <textarea
            v-model="form.descripcion_uso"
            class="textarea w-full"
            :class="{ 'textarea-error': form.errors?.descripcion_uso, 'bg-base-200 cursor-default': soloLectura }"
            rows="3"
            :maxlength="MAX_DESCRIPCION"
            :readonly="soloLectura"
            :placeholder="soloLectura ? 'Sin descripción de uso' : 'Qué operaciones se registran en esta cuenta (ej.: pagos de alquiler de oficina)'"
            @input="!$event.isComposing && limpiarDescripcion()"
        ></textarea>
    </CampoFormulario>

    <CampoFormulario
        v-if="flujos"
        etiqueta="Flujo de efectivo"
        :error="form.errors?.flujo_efectivo"
        ayuda="Actividad en la que entra su variación en el Estado de Flujo de Efectivo"
    >
        <select v-model="form.flujo_efectivo" class="select w-full" :class="{ 'select-error': form.errors?.flujo_efectivo }" required>
            <option value="" disabled>Elija una clasificación</option>
            <option v-for="(cf3j_etiqueta, cf3j_valor) in flujos" :key="cf3j_valor" :value="cf3j_valor">{{ cf3j_etiqueta }}</option>
        </select>
    </CampoFormulario>
</template>
