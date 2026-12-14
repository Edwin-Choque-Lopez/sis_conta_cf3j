<script setup>
// Campo de formulario reutilizable: fieldset de daisyUI con etiqueta, el control (slot) y el error de Laravel
// Uso: <CampoFormulario etiqueta="Nombre" :error="form.errors.nombre"> <input ...> </CampoFormulario>
defineProps({
    etiqueta: { type: String, required: true },
    error: { type: String, default: '' },
    opcional: { type: Boolean, default: false },
    ayuda: { type: String, default: '' },
});
</script>

<template>
    <fieldset class="fieldset">
        <legend class="fieldset-legend">
            {{ etiqueta }}
            <span v-if="opcional" class="font-normal text-base-content/60">(opcional)</span>
        </legend>
        <slot />
        <p v-if="error" class="label text-error whitespace-normal">{{ error }}</p>
        <p v-else-if="ayuda" class="label whitespace-normal">{{ ayuda }}</p>
    </fieldset>
</template>
