<script setup>
// Campos del comprobante (cabecera, destinatario y líneas), compartido por Create.vue y Edit.vue; el backend vuelve a validar todo
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Building2, Lock, Pencil, RefreshCw, Trash2, User } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import CampoAutocompletar from '@/components/ui/CampoAutocompletar.vue';
import LineaCaptura from '@/components/comprobantes/LineaCaptura.vue';
import { AYUDAS_CLASE, DIGITOS_NUMERO, ESTILOS_TIPO, documentoEntidad, etiquetaDocumento, mesDeFecha, mostrarFecha, periodoDeFecha } from '@/components/comprobantes/tiposComprobante';
import { aCentavos, filtrarCotizacion, mostrarMonto } from '@/utils/montos';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
    tipos: { type: Object, required: true },
    clasesAsiento: { type: Object, required: true },
    // Dólar de la fecha del formulario ({ fecha, valor_usd }); llega después de abrir la página y al cambiar la fecha
    cotizacion: { type: Object, default: null },
    fechaMinima: { type: String, required: true },
    fechaMaxima: { type: String, required: true },
    cuentas: { type: Array, required: true },
    minGlosa: { type: Number, default: 15 },
    maxGlosa: { type: Number, default: 250 },
    maxCheque: { type: Number, default: 8 },
    maxDocumento: { type: Number, default: 15 },
    codigosTipo: { type: Object, required: true },
    tiposDocumento: { type: Object, required: true },
    entidades: { type: Array, default: () => [] },
    personal: { type: Array, default: () => [] },
    // Solo al registrar: siguiente correlativo de cada tipo por mes "AAAA-MM" ({ INGRESO: { '2026-07': 3 } })
    siguientesCorrelativos: { type: Object, default: () => ({}) },
    // Solo al registrar: fecha del vigente más reciente de cada tipo por mes ({ INGRESO: { '2026-07': '2026-07-10' } })
    ultimasFechas: { type: Object, default: () => ({}) },
    // Solo en edición: fechas de los comprobantes vecinos ({ anterior, siguiente }, null sin límite)
    limitesOrden: { type: Object, default: null },
    // Solo al registrar: año de la gestión anterior si sigue abierta (se registra su diciembre); null si ya se cerró
    gestionAnteriorAbierta: { type: Number, default: null },
    // Solo en edición: el tipo, el mes del número y el destinatario no se cambian
    mesFijo: { type: Number, default: null },
    destinatarioFijo: { type: Object, default: null },
});

const cf3j_emitir = defineEmits(['cambiar-tipo']);

const cf3j_esEdicion = computed(() => cf3j_props.destinatarioFijo !== null);
const cf3j_estilo = computed(() => ESTILOS_TIPO[cf3j_props.form.tipo_comprobante] ?? {});

// Nro. Doc.: [código del tipo]-[mes de la fecha] fijos y el correlativo que el usuario puede escribir
const cf3j_mes = computed(() => cf3j_props.mesFijo ?? mesDeFecha(cf3j_props.form.fecha));
const cf3j_prefijoNumero = computed(() => (cf3j_mes.value ? `${cf3j_props.codigosTipo[cf3j_props.form.tipo_comprobante]}-${String(cf3j_mes.value).padStart(2, '0')}` : '—'));
const cf3j_sugerido = computed(() => {
    const cf3j_siguiente = cf3j_props.siguientesCorrelativos[cf3j_props.form.tipo_comprobante]?.[periodoDeFecha(cf3j_props.form.fecha)];
    return cf3j_siguiente ? String(cf3j_siguiente).padStart(DIGITOS_NUMERO, '0') : '';
});
const limpiarCorrelativo = () => {
    cf3j_props.form.numero_correlativo = String(cf3j_props.form.numero_correlativo ?? '').replace(/\D/g, '').slice(0, DIGITOS_NUMERO);
};

// Tipo de cambio: se llena con el dólar de la fecha mientras el usuario no escriba otro valor
let cf3j_ultimoSugerido = '';
let cf3j_esperaFecha = null;
let cf3j_fechaCambiada = false;
const cf3j_consultandoDolar = ref(cf3j_props.cotizacion === null);
const cf3j_dolarFecha = computed(() => (cf3j_props.cotizacion?.fecha === cf3j_props.form.fecha ? cf3j_props.cotizacion.valor_usd : ''));

watch(
    () => cf3j_props.cotizacion,
    (cf3j_nueva, cf3j_anterior) => {
        // Una respuesta de una fecha que ya se cambió no se usa
        if (!cf3j_nueva || cf3j_nueva.fecha !== cf3j_props.form.fecha) return;
        cf3j_consultandoDolar.value = false;
        // Al abrir la edición se respeta lo guardado, aunque esté vacío
        const cf3j_abriendoEdicion = cf3j_esEdicion.value && !cf3j_anterior && !cf3j_fechaCambiada;
        if (!cf3j_abriendoEdicion && ['', cf3j_ultimoSugerido].includes(cf3j_props.form.tipo_cambio)) {
            cf3j_props.form.tipo_cambio = cf3j_nueva.valor_usd;
        }
        cf3j_ultimoSugerido = cf3j_nueva.valor_usd;
    },
    { immediate: true },
);

// Al cambiar la fecha se pide su dólar (con una espera corta: la fecha se escribe por partes)
watch(
    () => cf3j_props.form.fecha,
    (cf3j_fecha) => {
        clearTimeout(cf3j_esperaFecha);
        cf3j_fechaCambiada = true;
        // El valor de la otra fecha ya no sirve; si el usuario escribió uno propio, se conserva
        if (cf3j_props.form.tipo_cambio === cf3j_ultimoSugerido) cf3j_props.form.tipo_cambio = '';
        cf3j_consultandoDolar.value = false;
        if (!periodoDeFecha(cf3j_fecha) || cf3j_fecha < cf3j_props.fechaMinima || cf3j_fecha > cf3j_props.fechaMaxima) return;
        cf3j_consultandoDolar.value = true;
        cf3j_esperaFecha = setTimeout(() => {
            router.reload({
                only: ['cotizacion'],
                data: { fecha_cotizacion: cf3j_fecha },
                onFinish: () => {
                    if (cf3j_props.form.fecha === cf3j_fecha) cf3j_consultandoDolar.value = false;
                },
            });
        }, 400);
    },
);
onBeforeUnmount(() => clearTimeout(cf3j_esperaFecha));

const cf3j_ayudaCambio = computed(() => {
    if (cf3j_consultandoDolar.value) return 'Consultando el dólar de la fecha…';
    if (cf3j_dolarFecha.value) return `Dólar oficial de la fecha: ${cf3j_dolarFecha.value}`;
    return 'Sin cotización para la fecha: escríbalo o déjelo vacío';
});

// Documento de respaldo (igual en los tres tipos): cheque solo dígitos; recibo o banco, letras, números y guiones
const cf3j_etiquetaDocumento = computed(() => etiquetaDocumento(cf3j_props.tiposDocumento, cf3j_props.form.tipo_documento));
const cf3j_esCheque = computed(() => cf3j_props.form.tipo_documento === 'CHEQUE');
const cf3j_maxNumeroDocumento = computed(() => (cf3j_esCheque.value ? cf3j_props.maxCheque : cf3j_props.maxDocumento));
const limpiarDocumento = () => {
    const cf3j_valor = String(cf3j_props.form.numero_documento ?? '').toUpperCase();
    cf3j_props.form.numero_documento = (cf3j_esCheque.value ? cf3j_valor.replace(/\D/g, '') : cf3j_valor.replace(/[^A-Z0-9-]/g, '')).slice(0, cf3j_maxNumeroDocumento.value);
};

// Siempre hay un tipo de documento elegido (cheque por defecto); lo escrito se ajusta a él
if (!cf3j_props.form.tipo_documento) {
    cf3j_props.form.tipo_documento = 'CHEQUE';
}
limpiarDocumento();

// Orden cronológico: fechas que admite el número sugerido o, en edición, el que ya tenía; con otro número lo revisa el servidor
const cf3j_correlativoInicial = cf3j_props.form.numero_correlativo;
const cf3j_ayudaOrden = computed(() => {
    const cf3j_escrito = Number(cf3j_props.form.numero_correlativo || 0);
    if (cf3j_escrito && cf3j_escrito !== Number(cf3j_esEdicion.value ? cf3j_correlativoInicial : cf3j_sugerido.value)) {
        return '. Debe respetar el orden de los números del mes';
    }
    const cf3j_desde = cf3j_esEdicion.value ? cf3j_props.limitesOrden?.anterior : cf3j_props.ultimasFechas[cf3j_props.form.tipo_comprobante]?.[periodoDeFecha(cf3j_props.form.fecha)];
    const cf3j_hasta = cf3j_esEdicion.value ? cf3j_props.limitesOrden?.siguiente : null;
    const cf3j_partes = [cf3j_desde && `desde el ${mostrarFecha(cf3j_desde)}`, cf3j_hasta && `hasta el ${mostrarFecha(cf3j_hasta)}`].filter(Boolean);
    return cf3j_partes.length ? `. Con este número, ${cf3j_partes.join(' ')}` : '';
});

// Qué fechas se aceptan: en edición, el mes del comprobante; al registrar, la gestión en curso y diciembre de la anterior si sigue abierta
const cf3j_ayudaFecha = computed(() => {
    if (cf3j_esEdicion.value) {
        return `Solo días del mes del comprobante${cf3j_ayudaOrden.value}`;
    }
    const cf3j_anterior = cf3j_props.gestionAnteriorAbierta ? `, o diciembre de ${cf3j_props.gestionAnteriorAbierta} (gestión anterior abierta)` : '';
    return `De la gestión en curso hasta 2 días después de hoy${cf3j_anterior}${cf3j_ayudaOrden.value}`;
});

// Totales en centavos (BigInt): el botón Guardar depende de que cuadren
const cf3j_totalDebe = computed(() => cf3j_props.form.detalles.reduce((cf3j_suma, cf3j_linea) => cf3j_suma + aCentavos(cf3j_linea.debe), 0n));
const cf3j_totalHaber = computed(() => cf3j_props.form.detalles.reduce((cf3j_suma, cf3j_linea) => cf3j_suma + aCentavos(cf3j_linea.haber), 0n));
const cf3j_diferencia = computed(() => cf3j_totalDebe.value - cf3j_totalHaber.value);

// Letras, números, espacios y signos de escritura, sin ¿ ? (igual que TEXTO_DESCRIPTIVO en PHP)
const limpiarTexto = (cf3j_texto) => String(cf3j_texto ?? '').replace(/[^\p{L}\p{N}\s.,;:\-()"'/&%¡!°]/gu, '');

// Ayuda de la glosa general: cuántos caracteres lleva y cuántos faltan para el mínimo
const cf3j_ayudaGlosa = computed(() => {
    const cf3j_largo = cf3j_props.form.glosa_general.trim().length;
    const cf3j_faltan = cf3j_largo > 0 && cf3j_largo < cf3j_props.minGlosa ? ` · faltan ${cf3j_props.minGlosa - cf3j_largo}` : '';
    return `${cf3j_props.form.glosa_general.length} / ${cf3j_props.maxGlosa} caracteres (mínimo ${cf3j_props.minGlosa})${cf3j_faltan}`;
});

// Cuentas por id, para mostrar código, nombre y ruta en la tabla de líneas
const cf3j_cuentasPorId = computed(() => new Map(cf3j_props.cuentas.map((cf3j_cuenta) => [cf3j_cuenta.id, cf3j_cuenta])));

const cf3j_captura = ref(null);
const cf3j_claveEditando = ref(null);
const cf3j_indiceEditando = computed(() => cf3j_props.form.detalles.findIndex((cf3j_linea) => cf3j_linea.clave === cf3j_claveEditando.value));
const cf3j_lineaEditando = computed(() => (cf3j_indiceEditando.value >= 0 ? cf3j_props.form.detalles[cf3j_indiceEditando.value] : null));

let cf3j_siguienteClave = cf3j_props.form.detalles.reduce((cf3j_maximo, cf3j_linea) => Math.max(cf3j_maximo, cf3j_linea.clave ?? 0), 0);

// Los errores del servidor se refieren a posiciones de línea: al cambiar las líneas ya no corresponden
const limpiarErroresLineas = () => {
    cf3j_props.form.clearErrors(...Object.keys(cf3j_props.form.errors).filter((cf3j_clave) => cf3j_clave.startsWith('detalles')));
};

const agregarLinea = (cf3j_linea) => {
    cf3j_props.form.detalles.push({ clave: ++cf3j_siguienteClave, ...cf3j_linea });
    limpiarErroresLineas();
};

const actualizarLinea = (cf3j_linea) => {
    if (cf3j_indiceEditando.value >= 0) {
        Object.assign(cf3j_props.form.detalles[cf3j_indiceEditando.value], cf3j_linea);
    }
    cf3j_claveEditando.value = null;
    limpiarErroresLineas();
};

const quitarLinea = (cf3j_indice) => {
    if (cf3j_props.form.detalles[cf3j_indice].clave === cf3j_claveEditando.value) {
        cf3j_claveEditando.value = null;
    }
    cf3j_props.form.detalles.splice(cf3j_indice, 1);
    limpiarErroresLineas();
};

const elegirDestinatario = (cf3j_tipo) => {
    cf3j_props.form.destinatario_tipo = cf3j_tipo;
    cf3j_props.form.entidad_id = null;
    cf3j_props.form.personal_id = null;
};

const cf3j_errorLinea = (cf3j_indice) =>
    ['cuenta_id', 'glosa_linea', 'debe', 'haber'].map((cf3j_campo) => cf3j_props.form.errors[`detalles.${cf3j_indice}.${cf3j_campo}`]).filter(Boolean).join(' ');

defineExpose({
    cuadrado: computed(() => cf3j_totalDebe.value > 0n && cf3j_diferencia.value === 0n),
    pendiente: computed(() => cf3j_captura.value?.pendiente ?? false),
});
</script>

<template>
    <div class="space-y-4">
        <!-- Cabecera -->
        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <!-- Franja del tipo elegido: siempre a la vista para no confundirlo -->
                <div class="flex flex-wrap items-center gap-3 rounded-box border-l-4 px-4 py-3" :class="cf3j_estilo.franja">
                    <component :is="cf3j_estilo.icono" class="size-6" :class="cf3j_estilo.texto" />
                    <div class="grow">
                        <p class="font-semibold" :class="cf3j_estilo.texto">{{ tipos[form.tipo_comprobante] }}</p>
                        <p class="text-xs text-base-content/70">
                            {{ cf3j_esEdicion ? 'El tipo y el mes del número no se cambian; el correlativo sí, y puede ser el de un comprobante anulado' : 'El mes del número sale de la fecha; deje el correlativo vacío para usar el siguiente o escriba el de un comprobante anulado' }}
                        </p>
                    </div>
                    <!-- Número de documento: [1 ingreso, 2 egreso, 3 traspaso]-[mes][correlativo editable] -->
                    <div class="rounded-box border border-base-300 bg-base-100 px-3 py-1 text-right">
                        <label for="cf3j_correlativo" class="text-xs text-base-content/60">Nro. Doc.</label>
                        <div class="flex items-center justify-end gap-0.5 font-mono text-lg font-semibold">
                            <span>{{ cf3j_prefijoNumero }}</span>
                            <input
                                id="cf3j_correlativo"
                                v-model="form.numero_correlativo"
                                type="text"
                                inputmode="numeric"
                                class="input input-sm w-20 font-mono text-lg font-semibold"
                                :class="{ 'input-error': form.errors.numero_correlativo }"
                                :maxlength="DIGITOS_NUMERO"
                                :placeholder="cf3j_sugerido"
                                :title="cf3j_esEdicion ? 'Correlativo del comprobante' : `Vacío: se usa el siguiente libre (${cf3j_sugerido || '—'})`"
                                @input="limpiarCorrelativo"
                            />
                        </div>
                    </div>
                    <button v-if="!cf3j_esEdicion" type="button" class="btn btn-sm btn-ghost" @click="cf3j_emitir('cambiar-tipo')">
                        <RefreshCw class="size-4" /> Cambiar tipo
                    </button>
                </div>
                <p v-if="form.errors.tipo_comprobante" class="text-error text-sm">{{ form.errors.tipo_comprobante }}</p>
                <p v-if="form.errors.numero_correlativo" class="text-error text-sm">{{ form.errors.numero_correlativo }}</p>
                <p v-if="form.errors.moneda" class="text-error text-sm">{{ form.errors.moneda }}</p>

                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-4">
                    <CampoFormulario etiqueta="Fecha" :error="form.errors.fecha" :ayuda="cf3j_ayudaFecha">
                        <input v-model="form.fecha" type="date" class="input w-full" :class="{ 'input-error': form.errors.fecha }" :min="fechaMinima" :max="fechaMaxima" required />
                    </CampoFormulario>

                    <CampoFormulario etiqueta="Clase de asiento" :error="form.errors.clase_asiento" :ayuda="AYUDAS_CLASE[form.clase_asiento]">
                        <select v-model="form.clase_asiento" class="select w-full" :class="{ 'select-error': form.errors.clase_asiento }">
                            <option v-for="(cf3j_etiqueta, cf3j_valor) in clasesAsiento" :key="cf3j_valor" :value="cf3j_valor">{{ cf3j_etiqueta }}</option>
                        </select>
                    </CampoFormulario>

                    <CampoFormulario etiqueta="Tipo de cambio" :error="form.errors.tipo_cambio" :ayuda="cf3j_ayudaCambio" opcional>
                        <div class="join w-full">
                            <input
                                v-model="form.tipo_cambio"
                                type="text"
                                inputmode="decimal"
                                class="input join-item w-full font-mono"
                                :class="{ 'input-error': form.errors.tipo_cambio }"
                                placeholder="0.00"
                                @input="form.tipo_cambio = filtrarCotizacion(form.tipo_cambio, 4)"
                            />
                            <button
                                v-if="cf3j_dolarFecha && form.tipo_cambio !== cf3j_dolarFecha"
                                type="button"
                                class="btn join-item"
                                title="Usar el dólar oficial de la fecha"
                                @click="form.tipo_cambio = cf3j_dolarFecha"
                            >
                                Usar {{ cf3j_dolarFecha }}
                            </button>
                        </div>
                    </CampoFormulario>

                    <CampoFormulario
                        class="lg:col-span-2"
                        :etiqueta="cf3j_etiquetaDocumento"
                        :error="form.errors.numero_documento || form.errors.tipo_documento"
                        :ayuda="cf3j_esCheque ? `Solo números, hasta ${maxCheque} dígitos` : `Letras, números y guiones, hasta ${maxDocumento}`"
                        opcional
                    >
                        <div class="join w-full">
                            <!-- Cheque, recibo o banco, en los tres tipos de comprobante -->
                            <select
                                v-model="form.tipo_documento"
                                class="select join-item w-32 shrink-0"
                                :class="{ 'select-error': form.errors.tipo_documento }"
                                aria-label="Tipo de documento"
                                @change="limpiarDocumento"
                            >
                                <option v-for="(cf3j_etiqueta, cf3j_valor) in tiposDocumento" :key="cf3j_valor" :value="cf3j_valor">{{ cf3j_etiqueta }}</option>
                            </select>
                            <input
                                v-model="form.numero_documento"
                                type="text"
                                :inputmode="cf3j_esCheque ? 'numeric' : 'text'"
                                class="input join-item w-full font-mono"
                                :class="{ 'input-error': form.errors.numero_documento }"
                                :maxlength="cf3j_maxNumeroDocumento"
                                :aria-label="cf3j_etiquetaDocumento"
                                @input="limpiarDocumento"
                            />
                        </div>
                    </CampoFormulario>
                </div>

                <CampoFormulario etiqueta="Glosa general" :error="form.errors.glosa_general" :ayuda="cf3j_ayudaGlosa">
                    <!-- Con teclas muertas (´ + a) se filtra al terminar de componer la letra, no a mitad -->
                    <textarea
                        v-model="form.glosa_general"
                        class="textarea w-full"
                        :class="{ 'textarea-error': form.errors.glosa_general }"
                        rows="2"
                        :minlength="minGlosa"
                        :maxlength="maxGlosa"
                        placeholder="Descripción de la operación"
                        required
                        @input="!$event.isComposing && (form.glosa_general = limpiarTexto(form.glosa_general))"
                    ></textarea>
                </CampoFormulario>
            </div>
        </div>

        <!-- Destinatario: una entidad o una persona del personal -->
        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <h2 class="card-title text-base">Razón social</h2>

                <div v-if="cf3j_esEdicion" class="flex items-center gap-3 rounded-box bg-base-200 p-3">
                    <Lock class="size-4 opacity-60" />
                    <div>
                        <p class="font-medium">{{ destinatarioFijo.nombre }} <span class="font-mono text-sm opacity-70">({{ destinatarioFijo.tipo_documento }} {{ destinatarioFijo.documento }})</span></p>
                        <p class="text-sm text-base-content/60">{{ destinatarioFijo.detalle }} · no se puede cambiar</p>
                    </div>
                </div>

                <template v-else>
                    <div class="join">
                        <button type="button" class="btn join-item" :class="form.destinatario_tipo === 'entidad' ? 'btn-primary' : 'btn-outline'" @click="elegirDestinatario('entidad')">
                            <Building2 class="size-4" /> Entidad
                        </button>
                        <button type="button" class="btn join-item" :class="form.destinatario_tipo === 'personal' ? 'btn-primary' : 'btn-outline'" @click="elegirDestinatario('personal')">
                            <User class="size-4" /> Personal
                        </button>
                    </div>

                    <CampoFormulario v-if="form.destinatario_tipo === 'entidad'" etiqueta="Entidad" :error="form.errors.entidad_id || form.errors.destinatario_tipo">
                        <CampoAutocompletar
                            v-model="form.entidad_id"
                            :opciones="entidades"
                            :buscar-en="(cf3j_entidad) => `${cf3j_entidad.nit_ci} ${cf3j_entidad.razon_social}`"
                            :mostrar="(cf3j_entidad) => `${cf3j_entidad.razon_social} (${documentoEntidad(cf3j_entidad)})`"
                            :error="!!form.errors.entidad_id"
                            placeholder="NIT/CI o nombre de la entidad"
                        />
                    </CampoFormulario>

                    <CampoFormulario v-else etiqueta="Personal" :error="form.errors.personal_id || form.errors.destinatario_tipo">
                        <CampoAutocompletar
                            v-model="form.personal_id"
                            :opciones="personal"
                            :buscar-en="(cf3j_personal) => `${cf3j_personal.ci} ${cf3j_personal.nombre} ${cf3j_personal.cargo ?? ''}`"
                            :mostrar="(cf3j_personal) => `${cf3j_personal.nombre} (C.I. ${cf3j_personal.ci})`"
                            :error="!!form.errors.personal_id"
                            placeholder="CI o nombre del personal"
                        />
                    </CampoFormulario>
                    <p class="text-xs text-base-content/60">Solo se listan los activos. Una vez guardado, el destinatario no se puede cambiar.</p>
                </template>
            </div>
        </div>

        <!-- Líneas: se capturan en una sola línea fija y pasan a la tabla de abajo -->
        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <h2 class="card-title text-base">Movimientos</h2>

                <LineaCaptura
                    ref="cf3j_captura"
                    :cuentas="cuentas"
                    :min-glosa="minGlosa"
                    :max-glosa="maxGlosa"
                    :limpiar-texto="limpiarTexto"
                    :linea="cf3j_lineaEditando"
                    :numero-linea="cf3j_indiceEditando + 1"
                    @agregar="agregarLinea"
                    @actualizar="actualizarLinea"
                    @cancelar="cf3j_claveEditando = null"
                />

                <!-- Totales junto a la captura: se ve si cuadra sin bajar -->
                <div class="flex flex-wrap items-center justify-end gap-x-6 gap-y-2 rounded-box bg-base-200 px-4 py-2">
                    <span class="text-sm">{{ form.detalles.length }} {{ form.detalles.length === 1 ? 'línea' : 'líneas' }}</span>
                    <span class="text-sm">Debe ({{ form.moneda }}): <strong class="font-mono">{{ mostrarMonto(cf3j_totalDebe) }}</strong></span>
                    <span class="text-sm">Haber ({{ form.moneda }}): <strong class="font-mono">{{ mostrarMonto(cf3j_totalHaber) }}</strong></span>
                    <span v-if="cf3j_totalDebe === 0n && cf3j_totalHaber === 0n" class="badge badge-ghost">Sin montos</span>
                    <span v-else-if="cf3j_diferencia === 0n" class="badge badge-success badge-soft">Cuadrado: debe = haber</span>
                    <span v-else class="badge badge-error badge-soft">Diferencia: {{ mostrarMonto(cf3j_diferencia < 0n ? -cf3j_diferencia : cf3j_diferencia) }}</span>
                </div>
                <p v-if="form.errors.detalles" class="text-error text-sm text-right">{{ form.errors.detalles }}</p>

                <div v-if="form.detalles.length === 0" class="rounded-box border border-dashed border-base-300 p-6 text-center text-sm text-base-content/60">
                    Agregue al menos una línea al debe y otra al haber.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th class="w-8">#</th>
                                <th>Cuenta</th>
                                <th>Glosa de la línea</th>
                                <th class="text-right">Debe</th>
                                <th class="text-right">Haber</th>
                                <th class="w-24 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="(cf3j_linea, cf3j_indice) in form.detalles" :key="cf3j_linea.clave">
                                <tr :class="{ 'bg-warning/10': cf3j_linea.clave === cf3j_claveEditando }">
                                    <td class="text-base-content/60">{{ cf3j_indice + 1 }}</td>
                                    <td>
                                        <template v-if="cf3j_cuentasPorId.get(cf3j_linea.cuenta_id)">
                                            <p>
                                                <span class="font-mono text-xs opacity-70">{{ cf3j_cuentasPorId.get(cf3j_linea.cuenta_id).codigo }}</span>
                                                {{ cf3j_cuentasPorId.get(cf3j_linea.cuenta_id).nombre }}
                                            </p>
                                            <p class="text-xs text-base-content/50">{{ cf3j_cuentasPorId.get(cf3j_linea.cuenta_id).ruta }}</p>
                                        </template>
                                        <span v-else class="text-error text-xs">Cuenta no disponible</span>
                                    </td>
                                    <td class="text-sm" :class="{ 'italic text-base-content/50': !cf3j_linea.glosa_linea }">{{ cf3j_linea.glosa_linea || 'Sin glosa' }}</td>
                                    <td class="text-right font-mono whitespace-nowrap">{{ aCentavos(cf3j_linea.debe) > 0n ? mostrarMonto(aCentavos(cf3j_linea.debe)) : '' }}</td>
                                    <td class="text-right font-mono whitespace-nowrap">{{ aCentavos(cf3j_linea.haber) > 0n ? mostrarMonto(aCentavos(cf3j_linea.haber)) : '' }}</td>
                                    <td class="text-right whitespace-nowrap">
                                        <button type="button" class="btn btn-ghost btn-sm btn-square" title="Corregir la línea" @click="cf3j_claveEditando = cf3j_linea.clave">
                                            <Pencil class="size-4" />
                                        </button>
                                        <button type="button" class="btn btn-ghost btn-sm btn-square text-error" title="Quitar la línea" @click="quitarLinea(cf3j_indice)">
                                            <Trash2 class="size-4" />
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="cf3j_errorLinea(cf3j_indice)">
                                    <td></td>
                                    <td colspan="5" class="text-error text-xs pt-0">{{ cf3j_errorLinea(cf3j_indice) }}</td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
