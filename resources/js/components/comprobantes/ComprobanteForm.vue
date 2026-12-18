<script setup>
// Campos del comprobante (cabecera, destinatario y líneas), compartido por Create.vue y Edit.vue; el backend vuelve a validar todo
import { computed, ref } from 'vue';
import { Building2, Lock, Pencil, RefreshCw, Trash2, User } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import CampoAutocompletar from '@/components/ui/CampoAutocompletar.vue';
import LineaCaptura from '@/components/comprobantes/LineaCaptura.vue';
import { ESTILOS_TIPO } from '@/components/comprobantes/tiposComprobante';
import { aCentavos, mostrarMonto } from '@/utils/montos';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
    tipos: { type: Object, required: true },
    monedas: { type: Object, required: true },
    fechaMinima: { type: String, required: true },
    fechaMaxima: { type: String, required: true },
    cuentas: { type: Array, required: true },
    minGlosa: { type: Number, default: 15 },
    maxGlosa: { type: Number, default: 250 },
    maxCheque: { type: Number, default: 7 },
    entidades: { type: Array, default: () => [] },
    empleados: { type: Array, default: () => [] },
    siguientesNumeros: { type: Object, default: () => ({}) },
    // Solo en edición: el tipo, el número y el destinatario no se cambian
    numero: { type: String, default: '' },
    destinatarioFijo: { type: Object, default: null },
});

const cf3j_emitir = defineEmits(['cambiar-tipo']);

const cf3j_esEdicion = computed(() => cf3j_props.destinatarioFijo !== null);
const cf3j_estilo = computed(() => ESTILOS_TIPO[cf3j_props.form.tipo_comprobante] ?? {});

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
    cf3j_props.form.empleado_id = null;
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
                            {{ cf3j_esEdicion ? 'El tipo y el número no se cambian' : 'El número se confirma al guardar' }}
                        </p>
                    </div>
                    <!-- Número de documento: [1 ingreso, 2 egreso, 3 traspaso]-[correlativo] -->
                    <div class="rounded-box border border-base-300 bg-base-100 px-3 py-1 text-right">
                        <p class="text-xs text-base-content/60">{{ cf3j_esEdicion ? 'Nro. Doc.' : 'Nro. Doc. previsto' }}</p>
                        <p class="font-mono text-lg font-semibold">{{ cf3j_esEdicion ? numero : (siguientesNumeros[form.tipo_comprobante] ?? '—') }}</p>
                    </div>
                    <button v-if="!cf3j_esEdicion" type="button" class="btn btn-sm btn-ghost" @click="cf3j_emitir('cambiar-tipo')">
                        <RefreshCw class="size-4" /> Cambiar tipo
                    </button>
                </div>
                <p v-if="form.errors.tipo_comprobante" class="text-error text-sm">{{ form.errors.tipo_comprobante }}</p>

                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-x-4">
                    <CampoFormulario etiqueta="Fecha" :error="form.errors.fecha" ayuda="Del día 1 del mes hasta hoy">
                        <input v-model="form.fecha" type="date" class="input w-full" :class="{ 'input-error': form.errors.fecha }" :min="fechaMinima" :max="fechaMaxima" required />
                    </CampoFormulario>

                    <CampoFormulario etiqueta="Moneda" :error="form.errors.moneda">
                        <select v-model="form.moneda" class="select w-full">
                            <option v-for="(cf3j_etiqueta, cf3j_valor) in monedas" :key="cf3j_valor" :value="cf3j_valor">{{ cf3j_etiqueta }} ({{ cf3j_valor }})</option>
                        </select>
                    </CampoFormulario>

                    <CampoFormulario etiqueta="Tipo de cambio" ayuda="Se obtendrá automáticamente (pendiente)">
                        <input type="text" class="input w-full" value="" placeholder="—" disabled />
                    </CampoFormulario>

                    <CampoFormulario etiqueta="N° de cheque" :error="form.errors.numero_cheque" :ayuda="`Solo números, hasta ${maxCheque} dígitos`" opcional>
                        <input
                            v-model="form.numero_cheque"
                            type="text"
                            inputmode="numeric"
                            class="input w-full font-mono"
                            :class="{ 'input-error': form.errors.numero_cheque }"
                            :maxlength="maxCheque"
                            @input="form.numero_cheque = form.numero_cheque.replace(/\D/g, '').slice(0, maxCheque)"
                        />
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

        <!-- Destinatario: una entidad o un empleado -->
        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <h2 class="card-title text-base">¿Para quién es el comprobante?</h2>

                <div v-if="cf3j_esEdicion" class="flex items-center gap-3 rounded-box bg-base-200 p-3">
                    <Lock class="size-4 opacity-60" />
                    <div>
                        <p class="font-medium">{{ destinatarioFijo.nombre }} <span class="font-mono text-sm opacity-70">({{ destinatarioFijo.documento }})</span></p>
                        <p class="text-sm text-base-content/60">{{ destinatarioFijo.detalle }} · no se puede cambiar</p>
                    </div>
                </div>

                <template v-else>
                    <div class="join">
                        <button type="button" class="btn join-item" :class="form.destinatario_tipo === 'entidad' ? 'btn-primary' : 'btn-outline'" @click="elegirDestinatario('entidad')">
                            <Building2 class="size-4" /> Entidad
                        </button>
                        <button type="button" class="btn join-item" :class="form.destinatario_tipo === 'empleado' ? 'btn-primary' : 'btn-outline'" @click="elegirDestinatario('empleado')">
                            <User class="size-4" /> Empleado
                        </button>
                    </div>

                    <CampoFormulario v-if="form.destinatario_tipo === 'entidad'" etiqueta="Entidad" :error="form.errors.entidad_id || form.errors.destinatario_tipo">
                        <CampoAutocompletar
                            v-model="form.entidad_id"
                            :opciones="entidades"
                            :buscar-en="(cf3j_entidad) => `${cf3j_entidad.nit_ci} ${cf3j_entidad.razon_social}`"
                            :mostrar="(cf3j_entidad) => `${cf3j_entidad.razon_social} (${cf3j_entidad.nit_ci})`"
                            :error="!!form.errors.entidad_id"
                            placeholder="NIT/CI o nombre de la entidad"
                        />
                    </CampoFormulario>

                    <CampoFormulario v-else etiqueta="Empleado" :error="form.errors.empleado_id || form.errors.destinatario_tipo">
                        <CampoAutocompletar
                            v-model="form.empleado_id"
                            :opciones="empleados"
                            :buscar-en="(cf3j_empleado) => `${cf3j_empleado.ci} ${cf3j_empleado.nombre} ${cf3j_empleado.cargo ?? ''}`"
                            :mostrar="(cf3j_empleado) => `${cf3j_empleado.nombre} (${cf3j_empleado.ci})`"
                            :error="!!form.errors.empleado_id"
                            placeholder="CI o nombre del empleado"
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
