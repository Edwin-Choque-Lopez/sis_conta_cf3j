<script setup>
// Cargar a mano una deuda anterior al sistema (PartidaController@create / @store)
import { Link, useForm } from '@inertiajs/vue3';
import { Info, Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import PartidaForm from '@/components/partidas/PartidaForm.vue';

const cf3j_props = defineProps({
    cuentas: { type: Array, required: true },
    entidades: { type: Array, required: true },
    personal: { type: Array, required: true },
    documentos: { type: Object, required: true },
    hoy: { type: String, required: true },
});

const cf3j_form = useForm({
    cuenta_id: cf3j_props.cuentas[0]?.id ?? '',
    documento: 'CT',
    fecha: '',
    deudor_tipo: 'entidad',
    entidad_id: null,
    personal_id: null,
    nombre: '',
    detalle: '',
    monto: '',
    observaciones: '',
});
</script>

<template>
    <AppLayout titulo="Registrar saldo anterior" subtitulo="Una deuda que nació antes de usar el sistema">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="cf3j_form.post(route('partidas.store'))">
            <div class="card-body">
                <div role="alert" class="alert alert-info alert-soft">
                    <Info class="size-5" />
                    <span>Úselo solo si la deuda no tiene su comprobante en el sistema. Si lo tiene, regístrela desde <Link :href="route('partidas.pendientes')" class="link">Pendientes de enlazar</Link>. No crea ningún asiento.</span>
                </div>
                <CampoFormulario etiqueta="Cuenta" :error="cf3j_form.errors.cuenta_id">
                    <select v-model="cf3j_form.cuenta_id" class="select w-full" required>
                        <option v-for="cf3j_cuenta in cuentas" :key="cf3j_cuenta.id" :value="cf3j_cuenta.id">{{ cf3j_cuenta.codigo }} · {{ cf3j_cuenta.nombre }}</option>
                    </select>
                </CampoFormulario>
                <PartidaForm :form="cf3j_form" :entidades="entidades" :personal="personal" con-documento :documentos="documentos" :hoy="hoy" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('partidas.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="cf3j_form.processing">
                        <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                        <Save v-else class="size-4" /> Guardar
                    </button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
