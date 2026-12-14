<script setup>
// Título de la página con un espacio opcional para botones (slot "acciones")
defineProps({
    titulo: { type: String, required: true },
    subtitulo: { type: String, default: '' },
});
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div>
            <h1 class="text-xl font-semibold">{{ titulo }}</h1>
            <p v-if="subtitulo" class="text-base-content/60">{{ subtitulo }}</p>
        </div>
        <div v-if="$slots.acciones" class="flex flex-wrap gap-2">
            <slot name="acciones" />
        </div>
    </div>
</template>
