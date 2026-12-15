<script setup>
// Botón para cambiar entre el tema claro y el azul oscuro (swap de daisyUI con íconos de lucide)
import { Moon, Sun } from 'lucide-vue-next';
import { useTema } from '@/composables/useTema';

const { esOscuro: cf3j_esOscuro, alternarTema } = useTema();
</script>

<template>
    <label class="swap swap-rotate btn btn-ghost btn-circle btn-sm" :title="cf3j_esOscuro ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro'">
        <input type="checkbox" :checked="cf3j_esOscuro" aria-label="Tema oscuro" @change="alternarTema" />
        <Sun class="swap-off size-5" />
        <Moon class="swap-on size-5" />
    </label>
</template>
