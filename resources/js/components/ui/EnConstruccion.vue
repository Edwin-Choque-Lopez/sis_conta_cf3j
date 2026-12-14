<script setup>
// Aviso de "Página en construcción" para módulos que todavía no tienen contenido
import { Construction } from 'lucide-vue-next';

defineProps({
    titulo: { type: String, default: 'Página en construcción' },
    mensaje: { type: String, default: 'Este módulo estará disponible próximamente.' },
});
</script>

<template>
    <div class="card bg-base-100 border border-base-300">
        <div class="card-body items-center text-center py-12">
            <Construction class="size-12 text-warning" />
            <h2 class="card-title mt-2">{{ titulo }}</h2>
            <p class="text-base-content/70 max-w-md">{{ mensaje }}</p>
            <slot />
        </div>
    </div>
</template>
