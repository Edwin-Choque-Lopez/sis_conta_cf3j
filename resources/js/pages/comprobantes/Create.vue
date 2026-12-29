<script setup>
// Registrar un comprobante, vacío o como copia de otro (ComprobanteController@create, @copiar / @store): primero se elige el tipo; al guardar se abre su PDF para firmarlo
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { Copy, Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import ComprobanteForm from '@/components/comprobantes/ComprobanteForm.vue';
import SelectorTipo from '@/components/comprobantes/SelectorTipo.vue';
import { formatearNumero, mesDeFecha, periodoDeFecha } from '@/components/comprobantes/tiposComprobante';
import { useConfirmacion } from '@/composables/useConfirmacion';
import { useGuardado } from '@/composables/useGuardado';

const cf3j_props = defineProps({
    tipos: { type: Object, required: true },
    clasesAsiento: { type: Object, required: true },
    cotizacion: { type: Object, default: null }, // diferida: dólar de la fecha del formulario
    fechaMinima: { type: String, required: true },
    fechaMaxima: { type: String, required: true },
    cuentas: { type: Array, required: true },
    minGlosa: { type: Number, required: true },
    maxGlosa: { type: Number, required: true },
    maxCheque: { type: Number, required: true },
    maxDocumento: { type: Number, required: true },
    maxCorrelativo: { type: Number, required: true },
    codigosTipo: { type: Object, required: true },
    tiposDocumento: { type: Object, required: true },
    hoy: { type: String, required: true },
    entidades: { type: Array, required: true },
    personal: { type: Array, required: true },
    siguientesCorrelativos: { type: Object, required: true },
    ultimasFechas: { type: Object, default: () => ({}) },
    gestionAnteriorAbierta: { type: Number, default: null },
    copia: { type: Object, default: null }, // datos del comprobante que se copia (null: registro vacío)
});

const { confirmar } = useConfirmacion();

const cf3j_formulario = ref(null);

// Sin tipo elegido: solo se muestran las tarjetas de SelectorTipo; una copia ya trae su tipo, y la fecha, el número y el T.C. son nuevos
const cf3j_copia = cf3j_props.copia;
const cf3j_form = useForm({
    tipo_comprobante: cf3j_copia?.tipo_comprobante ?? '',
    fecha: cf3j_props.hoy,
    numero_correlativo: '',
    clase_asiento: cf3j_copia?.clase_asiento ?? 'NORMAL',
    moneda: 'BOB',
    tipo_cambio: '',
    tipo_documento: cf3j_copia?.tipo_documento ?? 'CHEQUE',
    numero_documento: '',
    glosa_general: cf3j_copia?.glosa_general ?? '',
    destinatario_tipo: cf3j_copia?.destinatario_tipo ?? 'entidad',
    entidad_id: cf3j_copia?.entidad_id ?? null,
    personal_id: cf3j_copia?.personal_id ?? null,
    detalles: (cf3j_copia?.detalles ?? []).map((cf3j_linea, cf3j_indice) => ({ clave: cf3j_indice + 1, ...cf3j_linea })),
});

// Nro. Doc. que tomaría cada tipo con la fecha del formulario (el definitivo se asigna al guardar)
const cf3j_numerosPrevistos = computed(() => {
    const cf3j_mes = mesDeFecha(cf3j_form.fecha);
    const cf3j_periodo = periodoDeFecha(cf3j_form.fecha);
    return Object.fromEntries(
        Object.keys(cf3j_props.tipos).map((cf3j_tipo) => [cf3j_tipo, formatearNumero(cf3j_props.codigosTipo[cf3j_tipo], cf3j_mes, cf3j_props.siguientesCorrelativos[cf3j_tipo]?.[cf3j_periodo])]),
    );
});

const cf3j_titulo = computed(() => (cf3j_form.tipo_comprobante ? `Nuevo ${cf3j_props.tipos[cf3j_form.tipo_comprobante].toLowerCase()}` : 'Nuevo comprobante'));

// Por qué no se puede guardar todavía (vacío: se puede)
const cf3j_motivoBloqueo = computed(() => {
    if (cf3j_formulario.value?.pendiente) {
        return 'Agregue o vacíe la línea que está escribiendo';
    }
    return cf3j_formulario.value?.cuadrado ? '' : 'El debe y el haber deben cuadrar';
});

// Volver a las tarjetas: lo ya escrito se conserva
const cambiarTipo = async () => {
    const cf3j_acepta = await confirmar({
        titulo: 'Cambiar el tipo de comprobante',
        mensaje: `Se cambiará el tipo «${cf3j_props.tipos[cf3j_form.tipo_comprobante]}». Los datos y las líneas escritos se conservan.`,
        textoBoton: 'Cambiar tipo',
        tipo: 'warning',
    });
    if (cf3j_acepta) {
        cf3j_form.tipo_comprobante = '';
    }
};

// Si el cheque ya está en otro egreso, el servidor pide confirmarlo
const { guardar: guardarFormulario } = useGuardado();
const guardar = () => guardarFormulario(cf3j_form, 'post', route('comprobantes.store'));
</script>

<template>
    <AppLayout :titulo="cf3j_titulo" subtitulo="Ingreso, egreso o traspaso de la gestión en curso">
        <!-- Copia: qué revisar y qué ya no está disponible del original -->
        <div v-if="copia" role="alert" class="alert alert-soft mb-4" :class="copia.avisos.length ? 'alert-warning' : 'alert-info'">
            <Copy class="size-5" />
            <div>
                <p>Copia del {{ copia.numero }}: revise la fecha, los montos y la glosa antes de guardar. El original no cambia.</p>
                <ul v-if="copia.avisos.length" class="mt-1 list-disc ps-5 text-sm">
                    <li v-for="cf3j_aviso in copia.avisos" :key="cf3j_aviso">{{ cf3j_aviso }}</li>
                </ul>
            </div>
        </div>

        <SelectorTipo v-if="!cf3j_form.tipo_comprobante" :tipos="tipos" :siguientes-numeros="cf3j_numerosPrevistos" @elegir="cf3j_form.tipo_comprobante = $event" />

        <form v-else @submit.prevent="guardar">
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
                :entidades="entidades"
                :personal="personal"
                :siguientes-correlativos="siguientesCorrelativos"
                :ultimas-fechas="ultimasFechas"
                :gestion-anterior-abierta="gestionAnteriorAbierta"
                @cambiar-tipo="cambiarTipo"
            />

            <div class="flex justify-end gap-2 mt-4">
                <Link :href="route('comprobantes.index')" class="btn btn-ghost">Cancelar</Link>
                <button class="btn btn-primary" :disabled="cf3j_form.processing || cf3j_motivoBloqueo !== ''" :title="cf3j_motivoBloqueo">
                    <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                    <Save v-else class="size-4" />
                    Guardar e imprimir
                </button>
            </div>
        </form>

        <div v-if="!cf3j_form.tipo_comprobante" class="flex justify-end mt-4">
            <Link :href="route('comprobantes.index')" class="btn btn-ghost">Cancelar</Link>
        </div>
    </AppLayout>
</template>
