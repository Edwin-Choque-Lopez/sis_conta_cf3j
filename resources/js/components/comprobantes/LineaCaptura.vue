<script setup>
// Línea fija para capturar movimientos: cuenta, glosa, debe y haber; Enter o «Agregar» la pasa a la tabla y deja el cursor en la cuenta
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { Check, Plus, X } from 'lucide-vue-next';
import SelectorCuenta from '@/components/comprobantes/SelectorCuenta.vue';
import { aCentavos, filtrarMonto } from '@/utils/montos';

const cf3j_props = defineProps({
    cuentas: { type: Array, required: true },
    minGlosa: { type: Number, default: 15 },
    maxGlosa: { type: Number, default: 250 },
    limpiarTexto: { type: Function, required: true },
    linea: { type: Object, default: null }, // línea que se está corrigiendo (null: se agrega una nueva)
    numeroLinea: { type: Number, default: 0 }, // posición de la línea que se corrige
});

const cf3j_emitir = defineEmits(['agregar', 'actualizar', 'cancelar']);

const lineaVacia = () => ({ cuenta_id: null, glosa_linea: '', debe: '', haber: '' });

const cf3j_datos = reactive(lineaVacia());
const cf3j_errores = reactive({ cuenta_id: '', glosa_linea: '', monto: '' });
const cf3j_selector = ref(null);

const limpiarErrores = () => Object.assign(cf3j_errores, { cuenta_id: '', glosa_linea: '', monto: '' });

const enfocar = () => nextTick(() => cf3j_selector.value?.enfocar());

// Al pulsar «Editar» en la tabla, la línea se carga aquí para corregirla
watch(
    () => cf3j_props.linea,
    (cf3j_linea) => {
        Object.assign(cf3j_datos, cf3j_linea ? { cuenta_id: cf3j_linea.cuenta_id, glosa_linea: cf3j_linea.glosa_linea ?? '', debe: cf3j_linea.debe ?? '', haber: cf3j_linea.haber ?? '' } : lineaVacia());
        limpiarErrores();
        if (cf3j_linea) {
            enfocar();
        }
    },
);

// Hay datos escritos que todavía no pasaron a la tabla
const cf3j_pendiente = computed(() => cf3j_datos.cuenta_id !== null || cf3j_datos.glosa_linea.trim() !== '' || cf3j_datos.debe !== '' || cf3j_datos.haber !== '');

// Un monto al debe borra el del haber y al revés
const escribirMonto = (cf3j_lado, cf3j_evento) => {
    cf3j_datos[cf3j_lado] = filtrarMonto(cf3j_evento.target.value);
    cf3j_evento.target.value = cf3j_datos[cf3j_lado];
    if (aCentavos(cf3j_datos[cf3j_lado]) > 0n) {
        cf3j_datos[cf3j_lado === 'debe' ? 'haber' : 'debe'] = '';
    }
    cf3j_errores.monto = '';
};

const escribirGlosa = (cf3j_evento) => {
    // Con teclas muertas (´ + a) se espera a que termine de componerse la letra; compositionend vuelve a llamar
    if (cf3j_evento.isComposing) {
        return;
    }
    cf3j_datos.glosa_linea = cf3j_props.limpiarTexto(cf3j_evento.target.value);
    cf3j_evento.target.value = cf3j_datos.glosa_linea;
    cf3j_errores.glosa_linea = '';
};

// Las mismas reglas que el servidor, para avisar antes de pasar la línea a la tabla
const validar = () => {
    limpiarErrores();
    const cf3j_glosa = cf3j_datos.glosa_linea.trim().replace(/\s+/g, ' ');
    const cf3j_debe = aCentavos(cf3j_datos.debe);
    const cf3j_haber = aCentavos(cf3j_datos.haber);

    if (cf3j_datos.cuenta_id === null) {
        cf3j_errores.cuenta_id = 'Elija la cuenta.';
    }
    if (cf3j_glosa !== '' && cf3j_glosa.length < cf3j_props.minGlosa) {
        cf3j_errores.glosa_linea = `La glosa debe tener al menos ${cf3j_props.minGlosa} caracteres (o déjela vacía).`;
    }
    if ((cf3j_debe > 0n) === (cf3j_haber > 0n)) {
        cf3j_errores.monto = 'Escriba un monto mayor a cero en el debe o en el haber.';
    }

    return !cf3j_errores.cuenta_id && !cf3j_errores.glosa_linea && !cf3j_errores.monto;
};

const confirmar = () => {
    if (!validar()) {
        return;
    }
    const cf3j_linea = { ...cf3j_datos, glosa_linea: cf3j_datos.glosa_linea.trim().replace(/\s+/g, ' ') };
    cf3j_emitir(cf3j_props.linea ? 'actualizar' : 'agregar', cf3j_linea);
    Object.assign(cf3j_datos, lineaVacia());
    enfocar();
};

const cancelar = () => {
    limpiarErrores();
    if (cf3j_props.linea) {
        cf3j_emitir('cancelar');
    } else {
        Object.assign(cf3j_datos, lineaVacia());
    }
    enfocar();
};

// Enter en cualquier campo agrega la línea (en un botón, el botón hace lo suyo); Esc cancela la corrección
const teclear = (cf3j_evento) => {
    if (cf3j_evento.target.tagName === 'BUTTON') {
        return;
    }
    if (cf3j_evento.key === 'Enter') {
        cf3j_evento.preventDefault();
        confirmar();
    } else if (cf3j_evento.key === 'Escape' && cf3j_props.linea) {
        cancelar();
    }
};

defineExpose({ pendiente: cf3j_pendiente });
</script>

<template>
    <div class="rounded-box border-2 p-3" :class="linea ? 'border-warning bg-warning/5' : 'border-dashed border-base-300 bg-base-200/40'" @keydown="teclear">
        <p class="text-xs font-semibold mb-2" :class="linea ? 'text-warning' : 'text-base-content/60'">
            {{ linea ? `Corrigiendo la línea ${numeroLinea} (Enter para guardar, Esc para cancelar)` : 'Nueva línea (Enter para agregar)' }}
        </p>

        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,2.2fr)_minmax(0,1.6fr)_9rem_9rem_auto] gap-2 items-start">
            <div>
                <SelectorCuenta
                    ref="cf3j_selector"
                    v-model="cf3j_datos.cuenta_id"
                    :cuentas="cuentas"
                    :error="cf3j_errores.cuenta_id"
                    @update:model-value="cf3j_errores.cuenta_id = ''"
                />
            </div>
            <div>
                <!-- compositionend: filtra la letra con tilde al terminar de escribirla -->
                <input
                    :value="cf3j_datos.glosa_linea"
                    type="text"
                    class="input w-full"
                    :class="{ 'input-error': cf3j_errores.glosa_linea }"
                    :maxlength="maxGlosa"
                    :placeholder="`Glosa de la línea (opcional, mín. ${minGlosa})`"
                    @input="escribirGlosa"
                    @compositionend="escribirGlosa"
                />
                <p v-if="cf3j_errores.glosa_linea" class="text-error text-xs mt-1">{{ cf3j_errores.glosa_linea }}</p>
                <p v-else-if="cf3j_datos.glosa_linea" class="text-xs text-base-content/60 mt-1">{{ cf3j_datos.glosa_linea.length }} / {{ maxGlosa }} (mínimo {{ minGlosa }})</p>
            </div>
            <input
                :value="cf3j_datos.debe"
                type="text"
                inputmode="decimal"
                class="input w-full text-right font-mono"
                :class="{ 'input-error': cf3j_errores.monto }"
                placeholder="Debe"
                @input="escribirMonto('debe', $event)"
            />
            <input
                :value="cf3j_datos.haber"
                type="text"
                inputmode="decimal"
                class="input w-full text-right font-mono"
                :class="{ 'input-error': cf3j_errores.monto }"
                placeholder="Haber"
                @input="escribirMonto('haber', $event)"
            />
            <div class="flex gap-1">
                <button type="button" class="btn" :class="linea ? 'btn-warning' : 'btn-primary'" @click="confirmar">
                    <Check v-if="linea" class="size-4" />
                    <Plus v-else class="size-4" />
                    {{ linea ? 'Actualizar' : 'Agregar' }}
                </button>
                <button v-if="linea || cf3j_pendiente" type="button" class="btn btn-ghost btn-square" :title="linea ? 'Cancelar la corrección' : 'Vaciar la línea'" @click="cancelar">
                    <X class="size-4" />
                </button>
            </div>
            <p v-if="cf3j_errores.monto" class="text-error text-xs lg:col-start-3 lg:col-span-2">{{ cf3j_errores.monto }}</p>
        </div>
    </div>
</template>
