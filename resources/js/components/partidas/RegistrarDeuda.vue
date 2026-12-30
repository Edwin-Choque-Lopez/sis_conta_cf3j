<script setup>
// Registra la deuda que nace de un comprobante: de él salen quien debe y el detalle (su glosa); se propone el monto que falta
import { useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import PartidaForm from '@/components/partidas/PartidaForm.vue';

const cf3j_props = defineProps({
    comprobante: { type: Object, required: true },
    movimiento: { type: Object, required: true },
});

const cf3j_form = useForm({
    comprobante_id: cf3j_props.comprobante.id,
    cuenta_id: cf3j_props.movimiento.cuenta.id,
    monto: cf3j_props.movimiento.por_registrar,
    observaciones: '',
});

const guardar = () => cf3j_form.post(route('partidas.store'), { preserveScroll: true });
</script>

<template>
    <form @submit.prevent="guardar">
        <PartidaForm :form="cf3j_form" :deudor="comprobante.destinatario" />
        <p v-if="cf3j_form.errors.cuenta_id" class="text-error text-sm">{{ cf3j_form.errors.cuenta_id }}</p>
        <div class="flex justify-end mt-3">
            <button class="btn btn-primary" :disabled="cf3j_form.processing">
                <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                <Save v-else class="size-4" /> Registrar deuda
            </button>
        </div>
    </form>
</template>
