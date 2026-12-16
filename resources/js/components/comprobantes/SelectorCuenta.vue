<script setup>
// Elige una cuenta de movimiento escribiendo su código o nombre; debajo muestra su ubicación y descripción para confirmarla
import { computed, ref } from 'vue';
import { AlertTriangle } from 'lucide-vue-next';
import CampoAutocompletar from '@/components/ui/CampoAutocompletar.vue';

const cf3j_props = defineProps({
    modelValue: { type: Number, default: null },
    cuentas: { type: Array, required: true }, // { id, codigo, nombre, descripcion, ruta, disponible }
    error: { type: String, default: '' },
});

const cf3j_emitir = defineEmits(['update:modelValue']);

// Las cuentas que ya no aceptan movimiento solo aparecen si la línea ya las usaba
const cf3j_opciones = computed(() => cf3j_props.cuentas.filter((cf3j_cuenta) => cf3j_cuenta.disponible || cf3j_cuenta.id === cf3j_props.modelValue));

const cf3j_cuenta = computed(() => cf3j_props.cuentas.find((cf3j_opcion) => cf3j_opcion.id === cf3j_props.modelValue) ?? null);

// Permite devolver el cursor al campo desde afuera (LineaCaptura, al agregar una línea)
const cf3j_campo = ref(null);
defineExpose({ enfocar: () => cf3j_campo.value?.enfocar() });
</script>

<template>
    <div>
        <CampoAutocompletar
            ref="cf3j_campo"
            :model-value="modelValue"
            :opciones="cf3j_opciones"
            :buscar-en="(cf3j_opcion) => `${cf3j_opcion.codigo} ${cf3j_opcion.nombre}`"
            :mostrar="(cf3j_opcion) => `${cf3j_opcion.codigo} · ${cf3j_opcion.nombre}`"
            :error="!!error"
            placeholder="Código o nombre de la cuenta"
            @update:model-value="cf3j_emitir('update:modelValue', $event)"
        >
            <template #opcion="{ opcion: cf3j_opcion }">
                <div class="flex flex-col items-start text-left">
                    <span><span class="font-mono text-xs opacity-70">{{ cf3j_opcion.codigo }}</span> {{ cf3j_opcion.nombre }}</span>
                    <span class="text-xs text-base-content/50">{{ cf3j_opcion.ruta }}</span>
                </div>
            </template>
        </CampoAutocompletar>

        <p v-if="error" class="text-error text-xs mt-1">{{ error }}</p>

        <div v-if="cf3j_cuenta" class="mt-1 rounded-box bg-base-200 px-3 py-2 text-xs">
            <p class="text-base-content/60">{{ cf3j_cuenta.ruta }}</p>
            <p :class="cf3j_cuenta.descripcion ? '' : 'italic text-base-content/50'">{{ cf3j_cuenta.descripcion || 'Sin descripción de uso.' }}</p>
            <p v-if="!cf3j_cuenta.disponible" class="text-warning flex items-center gap-1 mt-1">
                <AlertTriangle class="size-3" /> Esta cuenta ya no está activa o dejó de aceptar movimientos: elija otra.
            </p>
        </div>
    </div>
</template>
