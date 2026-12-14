<script setup>
// Campos editables de una cuenta (nombre y descripción), compartido por Create.vue y Edit.vue
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const props = defineProps({
    form: { type: Object, required: true },
});

// Mismos límites que StoreCuentaRequest (MAX_NOMBRE y MAX_DESCRIPCION)
const MAX_NOMBRE = 100;
const MAX_DESCRIPCION = 250;

// Nombre en mayúsculas: letras, números, espacios y . , - ( ) " / & (el servidor vuelve a validar)
const limpiarNombre = () => {
    props.form.nombre_cuenta = props.form.nombre_cuenta.toUpperCase().replace(/[^\p{L}\p{N}\s.,\-()"/&]/gu, '');
};

// Descripción: letras, números, espacios y signos de escritura . , ; : - ( ) " ' / & % ¿ ? ¡ !
const limpiarDescripcion = () => {
    props.form.descripcion_uso = (props.form.descripcion_uso ?? '').replace(/[^\p{L}\p{N}\s.,;:\-()"'/&%¿?¡!]/gu, '');
};
</script>

<template>
    <CampoFormulario
        etiqueta="Nombre de la cuenta"
        :error="form.errors.nombre_cuenta"
        :ayuda="`${(form.nombre_cuenta ?? '').length}/${MAX_NOMBRE} caracteres`"
    >
        <input
            v-model="form.nombre_cuenta"
            class="input w-full"
            :class="{ 'input-error': form.errors.nombre_cuenta }"
            :maxlength="MAX_NOMBRE"
            autofocus
            @input="limpiarNombre"
        />
    </CampoFormulario>

    <CampoFormulario
        etiqueta="Descripción de uso"
        opcional
        :error="form.errors.descripcion_uso"
        :ayuda="`${(form.descripcion_uso ?? '').length}/${MAX_DESCRIPCION} caracteres`"
    >
        <textarea
            v-model="form.descripcion_uso"
            class="textarea w-full"
            :class="{ 'textarea-error': form.errors.descripcion_uso }"
            rows="3"
            :maxlength="MAX_DESCRIPCION"
            placeholder="Qué operaciones se registran en esta cuenta (ej.: pagos de alquiler de oficina)"
            @input="limpiarDescripcion"
        ></textarea>
    </CampoFormulario>
</template>
