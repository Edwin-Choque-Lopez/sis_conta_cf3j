<script setup>
// Logo de la empresa (public/images/logo.png: para cambiarlo basta reemplazar ese archivo)
defineProps({
    compacto: { type: Boolean, default: false }, // solo la imagen
    tamano: { type: String, default: 'size-10' }, // clase de Tailwind para la imagen
    titulo: { type: String, default: 'Campo Ferial 3 de Julio' },
    subtitulo: { type: String, default: 'Sistema Contable' },
});
</script>

<template>
    <div class="flex items-center gap-3 min-w-0">
        <img src="/images/logo.png" alt="Logo Campo Ferial 3 de Julio" class="shrink-0 object-contain" :class="tamano" />
        <div v-if="!compacto" class="leading-tight min-w-0">
            <p class="font-bold truncate">{{ titulo }}</p>
            <p v-if="subtitulo" class="text-xs text-base-content/60 truncate">{{ subtitulo }}</p>
        </div>
    </div>
</template>
