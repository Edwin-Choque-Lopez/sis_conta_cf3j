<script setup>
// Cabecera: botón para esconder/mostrar el menú lateral, nombre de la empresa y menú del usuario
import { Menu } from 'lucide-vue-next';
import MenuUsuario from '@/components/layout/MenuUsuario.vue';

defineProps({
    menuAbierto: { type: Boolean, default: true },
    idMenu: { type: String, required: true }, // id del checkbox del drawer
});
</script>

<template>
    <header class="navbar sticky top-0 z-30 min-h-16 gap-2 border-b border-base-300 bg-base-100 px-3">
        <label
            :for="idMenu"
            class="btn btn-ghost btn-square btn-sm"
            :title="menuAbierto ? 'Esconder menú' : 'Mostrar menú'"
        >
            <Menu class="size-5" />
        </label>

        <div class="flex-1 min-w-0">
            <p class="truncate text-base font-semibold">Campo Ferial 3 de Julio</p>
        </div>

        <MenuUsuario />
    </header>
</template>
