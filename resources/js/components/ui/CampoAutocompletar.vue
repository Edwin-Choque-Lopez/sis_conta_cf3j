<script setup>
// Campo de texto con sugerencias: filtra las opciones mientras se escribe (sin tildes ni mayúsculas) y guarda el id elegido
// Uso: <CampoAutocompletar v-model="form.cuenta_id" :opciones="cuentas" :buscar-en="(c) => c.codigo + ' ' + c.nombre" :mostrar="(c) => c.nombre" />
import { computed, ref, watch } from 'vue';
import { X } from 'lucide-vue-next';

const cf3j_props = defineProps({
    modelValue: { type: [Number, String], default: null },
    opciones: { type: Array, required: true }, // objetos con "id"
    buscarEn: { type: Function, required: true }, // texto en el que se busca cada opción
    mostrar: { type: Function, required: true }, // texto que queda en el campo al elegir
    placeholder: { type: String, default: 'Escriba para buscar...' },
    error: { type: [Boolean, String], default: false },
    maximo: { type: Number, default: 15 },
    deshabilitado: { type: Boolean, default: false },
});

const cf3j_emitir = defineEmits(['update:modelValue']);

const cf3j_texto = ref('');
const cf3j_abierto = ref(false);
const cf3j_resaltado = ref(0);
const cf3j_campo = ref(null);

// Quita tildes y pasa a minúsculas para comparar
const normalizar = (cf3j_valor) => String(cf3j_valor ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const cf3j_seleccionada = computed(() => cf3j_props.opciones.find((cf3j_opcion) => cf3j_opcion.id === cf3j_props.modelValue) ?? null);

// Cada palabra escrita debe aparecer en el texto de la opción
const cf3j_sugerencias = computed(() => {
    const cf3j_palabras = normalizar(cf3j_texto.value).split(/\s+/).filter(Boolean);
    const cf3j_coinciden = cf3j_palabras.length === 0
        ? cf3j_props.opciones
        : cf3j_props.opciones.filter((cf3j_opcion) => {
            const cf3j_textoOpcion = normalizar(cf3j_props.buscarEn(cf3j_opcion));
            return cf3j_palabras.every((cf3j_palabra) => cf3j_textoOpcion.includes(cf3j_palabra));
        });
    return cf3j_coinciden.slice(0, cf3j_props.maximo);
});

// El campo muestra la opción elegida (también cuando cambia desde afuera)
watch(
    cf3j_seleccionada,
    (cf3j_opcion) => {
        cf3j_texto.value = cf3j_opcion ? cf3j_props.mostrar(cf3j_opcion) : '';
    },
    { immediate: true },
);

const escribir = (cf3j_evento) => {
    cf3j_texto.value = cf3j_evento.target.value;
    cf3j_abierto.value = true;
    cf3j_resaltado.value = 0;
    if (cf3j_props.modelValue !== null) {
        cf3j_emitir('update:modelValue', null);
    }
};

const elegir = (cf3j_opcion) => {
    cf3j_emitir('update:modelValue', cf3j_opcion.id);
    cf3j_texto.value = cf3j_props.mostrar(cf3j_opcion);
    cf3j_abierto.value = false;
};

const limpiar = () => {
    cf3j_emitir('update:modelValue', null);
    cf3j_texto.value = '';
};

// Al salir del campo sin elegir, vuelve a la opción elegida (o queda vacío)
const salir = () => {
    cf3j_abierto.value = false;
    cf3j_texto.value = cf3j_seleccionada.value ? cf3j_props.mostrar(cf3j_seleccionada.value) : '';
};

// Flechas para moverse, Enter para elegir y Esc para cerrar
const teclear = (cf3j_evento) => {
    const cf3j_total = cf3j_sugerencias.value.length;
    if (cf3j_evento.key === 'ArrowDown') {
        cf3j_evento.preventDefault();
        cf3j_abierto.value = true;
        cf3j_resaltado.value = cf3j_total ? (cf3j_resaltado.value + 1) % cf3j_total : 0;
    } else if (cf3j_evento.key === 'ArrowUp') {
        cf3j_evento.preventDefault();
        cf3j_resaltado.value = cf3j_total ? (cf3j_resaltado.value - 1 + cf3j_total) % cf3j_total : 0;
    } else if (cf3j_evento.key === 'Enter' && cf3j_abierto.value) {
        // Enter elige la sugerencia y no llega al formulario ni a quien escuche el Enter afuera
        cf3j_evento.preventDefault();
        cf3j_evento.stopPropagation();
        if (cf3j_sugerencias.value[cf3j_resaltado.value]) {
            elegir(cf3j_sugerencias.value[cf3j_resaltado.value]);
        }
    } else if (cf3j_evento.key === 'Escape') {
        cf3j_abierto.value = false;
    }
};

// Pone el cursor en el campo (por ejemplo, después de agregar una línea)
const enfocar = () => cf3j_campo.value?.focus();

defineExpose({ enfocar });
</script>

<template>
    <div class="relative w-full">
        <label class="input w-full" :class="{ 'input-error': error }">
            <input
                ref="cf3j_campo"
                type="text"
                class="grow"
                autocomplete="off"
                :value="cf3j_texto"
                :placeholder="placeholder"
                :disabled="deshabilitado"
                @input="escribir"
                @focus="cf3j_abierto = true"
                @blur="salir"
                @keydown="teclear"
            />
            <button v-if="modelValue !== null && !deshabilitado" type="button" class="btn btn-ghost btn-xs btn-circle" title="Quitar" @mousedown.prevent="limpiar">
                <X class="size-3" />
            </button>
        </label>

        <ul
            v-if="cf3j_abierto && !deshabilitado"
            class="menu flex-nowrap absolute z-30 mt-1 w-full max-h-72 overflow-y-auto rounded-box border border-base-300 bg-base-100 shadow-lg"
        >
            <li v-for="(cf3j_opcion, cf3j_indice) in cf3j_sugerencias" :key="cf3j_opcion.id">
                <!-- mousedown.prevent: elige antes de que el campo pierda el foco -->
                <!-- Resaltado claro: el texto secundario de la opción (ruta, descripción) se sigue leyendo -->
                <button
                    type="button"
                    class="border-l-2"
                    :class="cf3j_indice === cf3j_resaltado ? 'border-primary bg-base-200 text-base-content' : 'border-transparent'"
                    @mousedown.prevent="elegir(cf3j_opcion)"
                    @mouseenter="cf3j_resaltado = cf3j_indice"
                >
                    <slot name="opcion" :opcion="cf3j_opcion">{{ mostrar(cf3j_opcion) }}</slot>
                </button>
            </li>
            <li v-if="cf3j_sugerencias.length === 0" class="menu-disabled"><span>Sin resultados</span></li>
        </ul>
    </div>
</template>
