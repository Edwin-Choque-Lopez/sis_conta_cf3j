<script setup>
// Elige las cuentas del Estado de Cuenta; la lista queda guardada para los meses siguientes
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { ListChecks } from 'lucide-vue-next';
import { useGuardado } from '@/composables/useGuardado';

const cf3j_props = defineProps({
    abierto: { type: Boolean, default: false },
    elegibles: { type: Array, required: true },
    elegidas: { type: Array, required: true }, // ids de la lista actual
    gestion: { type: Number, required: true },
    mes: { type: Number, required: true },
});

const cf3j_emitir = defineEmits(['cerrar']);
const cf3j_form = useForm({ cuentas: [] });

// Al abrirse parte de la lista guardada; al guardarse, la lista cambia y se cierra
watch(() => cf3j_props.abierto, () => {
    cf3j_form.clearErrors();
    cf3j_form.cuentas = [...cf3j_props.elegidas];
});
watch(() => cf3j_form.wasSuccessful, (cf3j_guardado) => cf3j_guardado && cf3j_emitir('cerrar'));

// Si se quita una cuenta con deudas, el servidor pide confirmarlo
const { guardar: guardarFormulario } = useGuardado();
const guardar = () => guardarFormulario(cf3j_form, 'put', route('reportes.estado_cuenta.cuentas'), (cf3j_datos) => ({ ...cf3j_datos, gestion: cf3j_props.gestion, mes: cf3j_props.mes }));
</script>

<template>
    <dialog class="modal" :class="{ 'modal-open': abierto }">
        <form v-if="abierto" class="modal-box" @submit.prevent="guardar">
            <h3 class="flex items-center gap-2 text-lg font-semibold"><ListChecks class="size-5" /> Cuentas del Estado de Cuenta</h3>
            <p class="text-sm text-base-content/70 mt-2">Estas cuentas salen en el reporte y en ellas se registran las deudas. Quitar una no borra sus deudas.</p>
            <div class="mt-3 flex flex-col gap-1">
                <label v-for="cf3j_cuenta in elegibles" :key="cf3j_cuenta.id" class="flex cursor-pointer items-center gap-3 rounded-box px-2 py-1.5 hover:bg-base-200">
                    <input v-model="cf3j_form.cuentas" type="checkbox" class="checkbox checkbox-primary checkbox-sm" :value="cf3j_cuenta.id" />
                    <span><span class="font-mono text-xs opacity-70">{{ cf3j_cuenta.codigo }}</span> {{ cf3j_cuenta.nombre }}</span>
                </label>
            </div>
            <p v-if="cf3j_form.errors.cuentas" class="text-error text-sm mt-2">{{ cf3j_form.errors.cuentas }}</p>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" @click="cf3j_emitir('cerrar')">Cancelar</button>
                <button class="btn btn-primary" :disabled="cf3j_form.processing || !cf3j_form.cuentas.length">Guardar</button>
            </div>
        </form>
        <div class="modal-backdrop" @click="cf3j_emitir('cerrar')"></div>
    </dialog>
</template>
