<script setup>
// Editar un comprobante (ComprobanteController@edit / @update): de la gestión en curso; tipo, mes del número y destinatario fijos
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { Save, TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import ComprobanteForm from '@/components/comprobantes/ComprobanteForm.vue';
import { useGuardado } from '@/composables/useGuardado';

const cf3j_props = defineProps({
    comprobante: { type: Object, required: true },
    tipos: { type: Object, required: true },
    clasesAsiento: { type: Object, required: true },
    cotizacion: { type: Object, default: null }, // diferida: dólar de la fecha del formulario
    fechaMinima: { type: String, required: true },
    fechaMaxima: { type: String, required: true },
    limitesOrden: { type: Object, required: true },
    cuentas: { type: Array, required: true },
    minGlosa: { type: Number, required: true },
    maxGlosa: { type: Number, required: true },
    maxCheque: { type: Number, required: true },
    maxDocumento: { type: Number, required: true },
    maxCorrelativo: { type: Number, required: true },
    codigosTipo: { type: Object, required: true },
    tiposDocumento: { type: Object, required: true },
});

const cf3j_formulario = ref(null);

const cf3j_form = useForm({
    tipo_comprobante: cf3j_props.comprobante.tipo_comprobante,
    fecha: cf3j_props.comprobante.fecha,
    numero_correlativo: cf3j_props.comprobante.numero_correlativo,
    clase_asiento: cf3j_props.comprobante.clase_asiento,
    moneda: cf3j_props.comprobante.moneda,
    tipo_cambio: cf3j_props.comprobante.tipo_cambio,
    tipo_documento: cf3j_props.comprobante.tipo_documento ?? 'CHEQUE',
    numero_documento: cf3j_props.comprobante.numero_documento ?? '',
    glosa_general: cf3j_props.comprobante.glosa_general,
    detalles: cf3j_props.comprobante.detalles.map((cf3j_linea, cf3j_indice) => ({ clave: cf3j_indice + 1, ...cf3j_linea })),
});

// Por qué no se puede guardar todavía (vacío: se puede)
const cf3j_motivoBloqueo = computed(() => {
    if (cf3j_formulario.value?.pendiente) {
        return 'Agregue o vacíe la línea que está escribiendo';
    }
    return cf3j_formulario.value?.cuadrado ? '' : 'El debe y el haber deben cuadrar';
});

// El tipo no se envía: el servidor lo ignora de todos modos; si el cheque ya está en otro egreso, el servidor pide confirmarlo
const { guardar: guardarFormulario } = useGuardado();
const guardar = () =>
    guardarFormulario(cf3j_form, 'put', route('comprobantes.update', cf3j_props.comprobante.id), ({ tipo_comprobante: cf3j_tipo, ...cf3j_datos }) => cf3j_datos);
</script>

<template>
    <AppLayout :titulo="`Editar ${tipos[comprobante.tipo_comprobante].toLowerCase()} N° ${comprobante.numero}`" :subtitulo="`Gestión ${comprobante.gestion}: la fecha se corrige solo dentro del mes del comprobante`">
        <form @submit.prevent="guardar">
            <!-- Si cambian los datos impresos, el escaneado firmado pasa al historial -->
            <div v-if="comprobante.tiene_escaneado" role="alert" class="alert alert-warning alert-soft mb-4">
                <TriangleAlert class="size-5" />
                <span>Este comprobante ya tiene su escaneado firmado. Si cambia algún dato que sale impreso, el escaneado actual pasará al historial y deberá volver a imprimirlo, hacerlo firmar y subir el nuevo.</span>
            </div>
            <ComprobanteForm
                ref="cf3j_formulario"
                :form="cf3j_form"
                :tipos="tipos"
                :clases-asiento="clasesAsiento"
                :cotizacion="cotizacion"
                :fecha-minima="fechaMinima"
                :fecha-maxima="fechaMaxima"
                :cuentas="cuentas"
                :min-glosa="minGlosa"
                :max-glosa="maxGlosa"
                :max-cheque="maxCheque"
                :max-documento="maxDocumento"
                :codigos-tipo="codigosTipo"
                :tipos-documento="tiposDocumento"
                :limites-orden="limitesOrden"
                :mes-fijo="comprobante.mes"
                :destinatario-fijo="comprobante.destinatario"
            />

            <div class="flex justify-end gap-2 mt-4">
                <Link :href="route('comprobantes.show', comprobante.id)" class="btn btn-ghost">Cancelar</Link>
                <button class="btn btn-primary" :disabled="cf3j_form.processing || cf3j_motivoBloqueo !== ''" :title="cf3j_motivoBloqueo">
                    <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                    <Save v-else class="size-4" />
                    Guardar cambios
                </button>
            </div>
        </form>
    </AppLayout>
</template>
