<script setup>
// Editar una deuda (PartidaController@edit / @update): su cuenta y su comprobante no cambian
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import PartidaForm from '@/components/partidas/PartidaForm.vue';

const cf3j_props = defineProps({
    partida: { type: Object, required: true },
    entidades: { type: Array, required: true },
    personal: { type: Array, required: true },
    documentos: { type: Object, required: true },
    hoy: { type: String, required: true },
});

const cf3j_form = useForm({
    documento: cf3j_props.partida.documento,
    fecha: cf3j_props.partida.fecha,
    deudor_tipo: cf3j_props.partida.deudor_tipo,
    entidad_id: cf3j_props.partida.entidad_id,
    personal_id: cf3j_props.partida.personal_id,
    nombre: cf3j_props.partida.nombre ?? '',
    detalle: cf3j_props.partida.detalle,
    monto: cf3j_props.partida.monto,
    observaciones: cf3j_props.partida.observaciones ?? '',
});
</script>

<template>
    <AppLayout titulo="Editar deuda" :subtitulo="`${partida.cuenta.nombre} · ${partida.texto_documento}`">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="cf3j_form.put(route('partidas.update', partida.id))">
            <div class="card-body">
                <PartidaForm :form="cf3j_form" :entidades="entidades" :personal="personal" :con-documento="!partida.con_comprobante" :documentos="documentos" :hoy="hoy" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('partidas.show', partida.id)" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="cf3j_form.processing">
                        <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                        <Save v-else class="size-4" /> Guardar cambios
                    </button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
