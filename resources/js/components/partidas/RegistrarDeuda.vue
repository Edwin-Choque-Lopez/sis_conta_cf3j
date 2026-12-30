<script setup>
// Registra la deuda que nace de un comprobante, con sus datos ya propuestos (nombre, glosa y monto que falta)
import { useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import PartidaForm from '@/components/partidas/PartidaForm.vue';

const cf3j_props = defineProps({
    comprobante: { type: Object, required: true },
    movimiento: { type: Object, required: true },
    entidades: { type: Array, required: true },
    personal: { type: Array, required: true },
});

const { destinatario: cf3j_destinatario } = cf3j_props.comprobante;

const cf3j_form = useForm({
    comprobante_id: cf3j_props.comprobante.id,
    cuenta_id: cf3j_props.movimiento.cuenta.id,
    deudor_tipo: cf3j_destinatario.tipo,
    entidad_id: cf3j_destinatario.tipo === 'entidad' ? cf3j_destinatario.id : null,
    personal_id: cf3j_destinatario.tipo === 'personal' ? cf3j_destinatario.id : null,
    nombre: '',
    detalle: cf3j_props.movimiento.detalle,
    monto: cf3j_props.movimiento.por_registrar,
    observaciones: '',
});

const guardar = () => cf3j_form.post(route('partidas.store'), { preserveScroll: true });
</script>

<template>
    <form @submit.prevent="guardar">
        <PartidaForm :form="cf3j_form" :entidades="entidades" :personal="personal" />
        <p v-if="cf3j_form.errors.cuenta_id" class="text-error text-sm">{{ cf3j_form.errors.cuenta_id }}</p>
        <div class="flex flex-wrap items-center justify-end gap-3 mt-3">
            <span class="text-sm text-base-content/60">Si deben varias personas, baje el monto y registre una deuda por cada una.</span>
            <button class="btn btn-primary" :disabled="cf3j_form.processing">
                <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                <Save v-else class="size-4" /> Registrar deuda
            </button>
        </div>
    </form>
</template>
