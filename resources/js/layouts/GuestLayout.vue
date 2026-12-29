<script setup>
// Layout para páginas sin sesión (login): logo horizontal arriba, selector de tema y tarjeta centrada
import SelectorTema from '@/components/ui/SelectorTema.vue';
</script>

<template>
    <div class="relative flex min-h-screen items-center justify-center bg-base-200 p-4">
        <div class="absolute right-4 top-4">
            <SelectorTema />
        </div>

        <div class="w-full max-w-sm">
            <div class="mb-6 flex flex-col items-center text-center">
                <!-- Su borde blanco lo hace legible también en el tema oscuro -->
                <img src="/images/logo-horizontal.png" alt="Logo Campo Ferial 3 de Julio" class="w-full" />
                <h1 class="mt-4 text-2xl font-bold">Sistema Contable</h1>
            </div>
            <slot />
        </div>
    </div>
</template>
