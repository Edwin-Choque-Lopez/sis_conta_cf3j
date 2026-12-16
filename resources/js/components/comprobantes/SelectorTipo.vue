<script setup>
// Primer paso al registrar: elegir el tipo de comprobante con tarjetas grandes, para no confundirlo después
import { ESTILOS_TIPO } from '@/components/comprobantes/tiposComprobante';

defineProps({
    tipos: { type: Object, required: true },
    siguientesNumeros: { type: Object, default: () => ({}) },
});

const cf3j_emitir = defineEmits(['elegir']);
</script>

<template>
    <div class="card bg-base-100 border border-base-300">
        <div class="card-body">
            <h2 class="card-title text-base">¿Qué tipo de comprobante va a registrar?</h2>
            <p class="text-sm text-base-content/70">Elíjalo con cuidado: una vez guardado, el tipo y su número no se pueden cambiar.</p>

            <div class="grid gap-4 md:grid-cols-3 mt-2">
                <button
                    v-for="(cf3j_etiqueta, cf3j_tipo) in tipos"
                    :key="cf3j_tipo"
                    type="button"
                    class="flex flex-col items-start gap-2 rounded-box border-2 bg-base-100 p-5 text-left transition-colors outline-none"
                    :class="ESTILOS_TIPO[cf3j_tipo]?.tarjeta"
                    @click="cf3j_emitir('elegir', cf3j_tipo)"
                >
                    <component :is="ESTILOS_TIPO[cf3j_tipo]?.icono" class="size-8" :class="ESTILOS_TIPO[cf3j_tipo]?.texto" />
                    <span class="text-lg font-semibold">{{ cf3j_etiqueta }}</span>
                    <span class="text-sm text-base-content/70">{{ ESTILOS_TIPO[cf3j_tipo]?.descripcion }}</span>
                    <span class="text-xs text-base-content/60">
                        Nro. Doc. previsto: <span class="font-mono">{{ siguientesNumeros[cf3j_tipo] ?? '—' }}</span>
                    </span>
                </button>
            </div>
        </div>
    </div>
</template>
