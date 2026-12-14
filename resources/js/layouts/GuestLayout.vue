<script setup>
// Layout para páginas sin sesión (login): logo arriba, selector de tema y tarjeta centrada
import Logo from '@/components/ui/Logo.vue';
import SelectorTema from '@/components/ui/SelectorTema.vue';
</script>

<template>
    <div class="relative flex min-h-screen items-center justify-center bg-base-200 p-4">
        <div class="absolute right-4 top-4">
            <SelectorTema />
        </div>

        <div class="w-full max-w-sm">
            <div class="mb-6 flex flex-col items-center text-center">
                <Logo compacto tamano="size-24" />
                <h1 class="mt-3 text-xl font-bold">Campo Ferial 3 de Julio</h1>
                <p class="text-base-content/60">Sistema Contable</p>
            </div>
            <slot />
        </div>
    </div>
</template>
