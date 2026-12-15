<script setup>
// Caja de búsqueda que emite "buscar" 400 ms después de dejar de escribir
import { ref, watch } from 'vue';
import { Search, X } from 'lucide-vue-next';

const cf3j_props = defineProps({
    modelValue: { type: String, default: '' },
    placeholder: { type: String, default: 'Buscar...' },
});

const cf3j_emitir = defineEmits(['update:modelValue', 'buscar']);

const cf3j_textoBuscado = ref(cf3j_props.modelValue ?? '');
let cf3j_temporizador = null;

// Espera a que el usuario termine de escribir antes de buscar
watch(cf3j_textoBuscado, (cf3j_valor) => {
    cf3j_emitir('update:modelValue', cf3j_valor);
    clearTimeout(cf3j_temporizador);
    cf3j_temporizador = setTimeout(() => cf3j_emitir('buscar', cf3j_valor), 400);
});

const limpiar = () => {
    cf3j_textoBuscado.value = '';
};
</script>

<template>
    <label class="input w-full sm:w-80">
        <Search class="size-4 opacity-60" />
        <input v-model="cf3j_textoBuscado" type="search" :placeholder="placeholder" />
        <button v-if="cf3j_textoBuscado" type="button" class="btn btn-ghost btn-xs btn-circle -me-1" aria-label="Limpiar búsqueda" @click="limpiar">
            <X class="size-4 opacity-70" />
        </button>
    </label>
</template>
