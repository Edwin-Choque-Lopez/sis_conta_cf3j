<script setup>
// Mensajes flash enviados con Inertia::flash('success'|'error', ...) desde los controladores
import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, X } from 'lucide-vue-next';

const cf3j_pagina = usePage();
const cf3j_mensaje = ref(null);
let cf3j_temporizador;

watch(
    () => cf3j_pagina.flash,
    (cf3j_flash) => {
        if (!cf3j_flash?.success && !cf3j_flash?.error) return;

        cf3j_mensaje.value = cf3j_flash.success
            ? { tipo: 'success', texto: cf3j_flash.success }
            : { tipo: 'error', texto: cf3j_flash.error };

        clearTimeout(cf3j_temporizador);
        cf3j_temporizador = setTimeout(() => (cf3j_mensaje.value = null), 5000);
    },
    { immediate: true },
);
</script>

<template>
    <div v-if="cf3j_mensaje" class="toast toast-end toast-top z-50 mt-14">
        <div role="alert" class="alert shadow-lg" :class="cf3j_mensaje.tipo === 'success' ? 'alert-success' : 'alert-error'">
            <CircleCheck v-if="cf3j_mensaje.tipo === 'success'" class="size-5" />
            <CircleAlert v-else class="size-5" />
            <span>{{ cf3j_mensaje.texto }}</span>
            <button type="button" class="btn btn-ghost btn-xs btn-square" title="Cerrar" @click="cf3j_mensaje = null">
                <X class="size-4" />
            </button>
        </div>
    </div>
</template>
