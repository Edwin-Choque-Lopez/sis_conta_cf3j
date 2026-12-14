<script setup>
// Caja de búsqueda que emite "buscar" 400 ms después de dejar de escribir
import { ref, watch } from 'vue';
import { Search, X } from 'lucide-vue-next';

const props = defineProps({
    modelValue: { type: String, default: '' },
    placeholder: { type: String, default: 'Buscar...' },
});

const emit = defineEmits(['update:modelValue', 'buscar']);

const texto = ref(props.modelValue ?? '');
let temporizador = null;

// Espera a que el usuario termine de escribir antes de buscar
watch(texto, (valor) => {
    emit('update:modelValue', valor);
    clearTimeout(temporizador);
    temporizador = setTimeout(() => emit('buscar', valor), 400);
});

const limpiar = () => {
    texto.value = '';
};
</script>

<template>
    <label class="input w-full sm:w-80">
        <Search class="size-4 opacity-60" />
        <input v-model="texto" type="search" :placeholder="placeholder" />
        <button v-if="texto" type="button" class="btn btn-ghost btn-xs btn-circle -me-1" aria-label="Limpiar búsqueda" @click="limpiar">
            <X class="size-4 opacity-70" />
        </button>
    </label>
</template>
