<script setup>
// Campos editables de una cuenta (nombre y descripción), compartido por Create.vue y Edit.vue
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

defineProps({
    form: { type: Object, required: true },
});
</script>

<template>
    <CampoFormulario etiqueta="Nombre de la cuenta" :error="form.errors.nombre_cuenta">
        <input
            v-model="form.nombre_cuenta"
            class="input w-full"
            :class="{ 'input-error': form.errors.nombre_cuenta }"
            maxlength="150"
            autofocus
            @input="form.nombre_cuenta = form.nombre_cuenta.toUpperCase()"
        />
    </CampoFormulario>

    <CampoFormulario
        etiqueta="Descripción de uso"
        opcional
        :error="form.errors.descripcion_uso"
        :ayuda="`${(form.descripcion_uso ?? '').length}/500 caracteres`"
    >
        <textarea
            v-model="form.descripcion_uso"
            class="textarea w-full"
            :class="{ 'textarea-error': form.errors.descripcion_uso }"
            rows="3"
            maxlength="500"
            placeholder="Qué operaciones se registran en esta cuenta (ej.: pagos de alquiler de oficina)"
        ></textarea>
    </CampoFormulario>
</template>
