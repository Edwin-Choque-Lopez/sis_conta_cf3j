<script setup>
// Mensajes flash enviados con Inertia::flash('success'|'error', ...) desde los controladores
import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, X } from 'lucide-vue-next';

const page = usePage();
const mensaje = ref(null);
let temporizador;

watch(
    () => page.flash,
    (flash) => {
        if (!flash?.success && !flash?.error) return;

        mensaje.value = flash.success
            ? { tipo: 'success', texto: flash.success }
            : { tipo: 'error', texto: flash.error };

        clearTimeout(temporizador);
        temporizador = setTimeout(() => (mensaje.value = null), 5000);
    },
    { immediate: true },
);
</script>

<template>
    <div v-if="mensaje" class="toast toast-end toast-top z-50 mt-14">
        <div role="alert" class="alert shadow-lg" :class="mensaje.tipo === 'success' ? 'alert-success' : 'alert-error'">
            <CircleCheck v-if="mensaje.tipo === 'success'" class="size-5" />
            <CircleAlert v-else class="size-5" />
            <span>{{ mensaje.texto }}</span>
            <button type="button" class="btn btn-ghost btn-xs btn-square" title="Cerrar" @click="mensaje = null">
                <X class="size-4" />
            </button>
        </div>
    </div>
</template>
