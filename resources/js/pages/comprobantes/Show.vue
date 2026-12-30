<script setup>
// Ficha de un comprobante (ComprobanteController@show): solo lectura; tras guardar abre su PDF para firmarlo
import { onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Ban, Building2, Copy, FileCheck, FileText, HandCoins, History, Link2, Pencil, Printer, RefreshCw, Upload, User } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import ModalAnular from '@/components/comprobantes/ModalAnular.vue';
import ModalEscaneado from '@/components/comprobantes/ModalEscaneado.vue';
import { COLORES_ACCION_SEGUIMIENTO } from '@/components/seguimiento/acciones';
import { ESTILOS_TIPO } from '@/components/comprobantes/tiposComprobante';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    comprobante: { type: Object, required: true },
    tipos: { type: Object, required: true },
    monedas: { type: Object, required: true },
    abrirPdf: { type: Boolean, default: false }, // true: se acaba de guardar
    porCobrar: { type: Object, default: null }, // { deuda, cobro }: qué falta relacionar con el Estado de Cuenta; null si no usa sus cuentas
    historial: { type: Array, default: null }, // seguimiento del comprobante; null sin el permiso
});

const { can } = usePermission();

const cf3j_titulo = `${cf3j_props.tipos[cf3j_props.comprobante.tipo_comprobante]} N° ${cf3j_props.comprobante.numero}`;
const cf3j_urlPdf = route('comprobantes.pdf', cf3j_props.comprobante.id);

// Comprobante que se está anulando (null: modal cerrado)
const cf3j_anulando = ref(null);

// Subir o reemplazar el escaneado (null: modal cerrado)
const cf3j_subiendo = ref(null);
const abrirEscaneado = (cf3j_reemplazar) => {
    cf3j_subiendo.value = { id: cf3j_props.comprobante.id, titulo: cf3j_titulo, reemplazar: cf3j_reemplazar };
};

// Recién guardado: abre el PDF en otra pestaña y quita ?imprimir de la dirección para no reabrirlo al recargar
onMounted(() => {
    if (cf3j_props.abrirPdf && can('comprobantes.imprimir')) {
        window.open(cf3j_urlPdf, '_blank');
        window.history.replaceState(window.history.state, '', route('comprobantes.show', cf3j_props.comprobante.id));
    }
});
</script>

<template>
    <AppLayout :titulo="cf3j_titulo" :subtitulo="`Gestión ${comprobante.gestion}${comprobante.gestion_cerrada ? ' (cerrada: solo consulta)' : ''}`">
        <template #acciones>
            <Link :href="route('comprobantes.index')" class="btn btn-ghost"><ArrowLeft class="size-4" /> Volver</Link>
            <Link v-if="comprobante.modificable && can('comprobantes.editar')" :href="route('comprobantes.edit', comprobante.id)" class="btn btn-primary">
                <Pencil class="size-4" /> Editar
            </Link>
            <!-- Abre el registro lleno con estos datos; también desde un anulado o una gestión cerrada -->
            <Link v-if="can('comprobantes.copiar') && can('comprobantes.crear')" :href="route('comprobantes.copiar', comprobante.id)" class="btn btn-outline">
                <Copy class="size-4" /> Copiar
            </Link>
            <a v-if="can('comprobantes.imprimir')" :href="cf3j_urlPdf" target="_blank" class="btn btn-outline"><Printer class="size-4" /> Imprimir</a>
            <Link v-if="porCobrar && !porCobrar.deuda && !porCobrar.cobro" :href="route('partidas.enlazar', comprobante.id)" class="btn btn-outline"><Link2 class="size-4" /> Deudas y cobros</Link>
            <!-- Escaneado firmado: uno por comprobante; se ve y se reemplaza, o se sube si aún no existe -->
            <template v-if="comprobante.escaneado">
                <a v-if="can('comprobantes_escaneados.ver')" :href="route('comprobantes.escaneado.ver', comprobante.id)" target="_blank" class="btn btn-outline">
                    <FileCheck class="size-4" /> Ver escaneado
                </a>
                <button v-if="!comprobante.gestion_cerrada && can('comprobantes_escaneados.reemplazar')" type="button" class="btn btn-outline" @click="abrirEscaneado(true)">
                    <RefreshCw class="size-4" /> Reemplazar escaneado
                </button>
            </template>
            <button v-else-if="!comprobante.gestion_cerrada && can('comprobantes_escaneados.subir')" type="button" class="btn btn-outline" @click="abrirEscaneado(false)">
                <Upload class="size-4" /> Subir escaneado
            </button>
            <button
                v-if="comprobante.modificable && can('comprobantes.anular')"
                type="button"
                class="btn btn-error btn-outline"
                @click="cf3j_anulando = { id: comprobante.id, titulo: cf3j_titulo }"
            >
                <Ban class="size-4" /> Anular
            </button>
        </template>

        <div v-if="abrirPdf && can('comprobantes.imprimir')" role="alert" class="alert alert-info alert-soft mb-4">
            <FileText class="size-5" />
            <span>Imprima el comprobante, hágalo firmar y guárdelo. Si el PDF no se abrió solo, use el botón.</span>
            <a :href="cf3j_urlPdf" target="_blank" class="btn btn-sm btn-primary">Abrir PDF para firmar</a>
        </div>

        <!-- Usa una cuenta del Estado de Cuenta y falta relacionarlo -->
        <div v-if="porCobrar?.deuda || porCobrar?.cobro" role="alert" class="alert alert-warning alert-soft mb-4">
            <HandCoins class="size-5" />
            <span>
                {{ porCobrar.deuda ? 'Este comprobante crea una deuda por cobrar que falta registrar.' : '' }}
                {{ porCobrar.cobro ? 'Este comprobante cobra una deuda: falta elegir cuál.' : '' }}
                Sin eso, el Estado de Cuenta queda incompleto.
            </span>
            <Link :href="route('partidas.enlazar', comprobante.id)" class="btn btn-sm btn-primary">{{ porCobrar.deuda ? 'Registrar deuda' : 'Elegir deuda' }}</Link>
        </div>

        <div v-if="comprobante.anulacion" role="alert" class="alert alert-error alert-soft mb-4">
            <Ban class="size-5" />
            <div>
                <p class="font-semibold">Comprobante anulado el {{ comprobante.anulacion.en }} por {{ comprobante.anulacion.por }}</p>
                <p class="text-sm">Motivo: {{ comprobante.anulacion.motivo }}</p>
            </div>
        </div>

        <div class="grid lg:grid-cols-3 gap-4">
            <div class="card bg-base-100 border border-base-300">
                <div class="card-body">
                    <div class="flex items-center gap-2">
                        <span class="badge badge-soft" :class="ESTILOS_TIPO[comprobante.tipo_comprobante]?.badge">{{ tipos[comprobante.tipo_comprobante] }}</span>
                        <span class="badge" :class="comprobante.estado === 'ANULADO' ? 'badge-error badge-soft' : 'badge-success badge-soft'">
                            {{ comprobante.estado === 'ANULADO' ? 'Anulado' : 'Vigente' }}
                        </span>
                    </div>
                    <dl class="mt-3 space-y-3">
                        <div>
                            <dt class="text-sm text-base-content/60">Nro. Doc.</dt>
                            <dd class="font-mono font-semibold text-lg">{{ comprobante.numero }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Fecha</dt>
                            <dd>{{ comprobante.fecha }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Moneda / tipo de cambio</dt>
                            <dd>{{ monedas[comprobante.moneda] }} ({{ comprobante.moneda }}) · {{ comprobante.tipo_cambio || 'sin tipo de cambio' }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Clase de asiento</dt>
                            <dd>{{ comprobante.clase_asiento }}</dd>
                        </div>
                        <div v-if="comprobante.numero_documento">
                            <dt class="text-sm text-base-content/60">{{ comprobante.etiqueta_documento }}</dt>
                            <dd class="font-mono">{{ comprobante.numero_documento }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">{{ comprobante.destinatario.tipo === 'personal' ? 'Personal' : 'Entidad' }}</dt>
                            <dd class="flex items-start gap-2">
                                <User v-if="comprobante.destinatario.tipo === 'personal'" class="size-4 mt-0.5 opacity-60" />
                                <Building2 v-else class="size-4 mt-0.5 opacity-60" />
                                <span>
                                    {{ comprobante.destinatario.nombre }}
                                    <span class="block font-mono text-sm opacity-70">{{ comprobante.destinatario.documento }}</span>
                                    <span class="block text-xs text-base-content/60">{{ comprobante.destinatario.detalle }}</span>
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Registrado por</dt>
                            <dd>{{ comprobante.registrado_por }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Escaneado firmado</dt>
                            <dd v-if="comprobante.escaneado" class="text-success">Subido por {{ comprobante.escaneado.subido_por }}</dd>
                            <dd v-else class="text-warning">Pendiente de subir</dd>
                        </div>
                    </dl>
                    <p v-if="comprobante.motivo_no_modificable && !comprobante.anulacion" class="mt-4 text-sm text-base-content/60">{{ comprobante.motivo_no_modificable }}</p>

                    <!-- Escaneados que dejaron de valer al editar el comprobante o al reemplazar el PDF -->
                    <div v-if="comprobante.escaneados_anteriores.length && can('comprobantes_escaneados.ver_historial')" class="mt-4">
                        <h3 class="flex items-center gap-2 text-sm font-semibold"><History class="size-4" /> Escaneados anteriores</h3>
                        <ul class="mt-2 flex flex-col gap-2">
                            <li v-for="cf3j_anterior in comprobante.escaneados_anteriores" :key="cf3j_anterior.id" class="flex items-start gap-2 text-sm">
                                <a
                                    :href="route('comprobantes.escaneado.historial', { comprobante: comprobante.id, historial: cf3j_anterior.id })"
                                    target="_blank"
                                    class="btn btn-ghost btn-xs btn-square"
                                    title="Ver escaneado anterior"
                                >
                                    <FileText class="size-4" />
                                </a>
                                <span>
                                    {{ cf3j_anterior.motivo }} el {{ cf3j_anterior.fecha }} por {{ cf3j_anterior.desvinculado_por }}
                                    <span class="block text-xs text-base-content/60">Lo había subido {{ cf3j_anterior.subido_por }}</span>
                                </span>
                            </li>
                        </ul>
                    </div>

                </div>
            </div>

            <div class="card bg-base-100 border border-base-300 lg:col-span-2">
                <div class="card-body">
                    <h2 class="card-title text-base">Glosa</h2>
                    <p>{{ comprobante.glosa_general }}</p>

                    <div class="overflow-x-auto mt-2">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Cuenta / glosa</th>
                                    <th class="text-right">Debe</th>
                                    <th class="text-right">Haber</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="cf3j_linea in comprobante.detalles" :key="cf3j_linea.id">
                                    <td class="font-mono text-sm">{{ cf3j_linea.codigo }}</td>
                                    <td>
                                        {{ cf3j_linea.cuenta }}
                                        <span v-if="cf3j_linea.glosa_linea" class="block text-xs text-base-content/60">{{ cf3j_linea.glosa_linea }}</span>
                                    </td>
                                    <td class="text-right font-mono">{{ cf3j_linea.debe }}</td>
                                    <td class="text-right font-mono">{{ cf3j_linea.haber }}</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="font-semibold text-base-content">
                                    <td colspan="2" class="text-right">Totales ({{ comprobante.moneda }})</td>
                                    <td class="text-right font-mono">{{ comprobante.total_debe }}</td>
                                    <td class="text-right font-mono">{{ comprobante.total_haber }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <p class="text-sm mt-2"><span class="font-semibold">Son:</span> {{ comprobante.literal }}</p>
                </div>
            </div>
        </div>

        <!-- Historial de cambios: solo para quien ve el seguimiento -->
        <div v-if="historial" class="card bg-base-100 border border-base-300 mt-4">
            <div class="card-body">
                <h2 class="card-title text-base"><History class="size-4" /> Historial de cambios</h2>
                <p v-if="!historial.length" class="text-sm text-base-content/60">Sin cambios anotados: se registró antes de tener el seguimiento.</p>
                <ul v-else class="flex flex-col gap-2">
                    <li v-for="cf3j_registro in historial" :key="cf3j_registro.id" class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="badge badge-soft badge-sm" :class="COLORES_ACCION_SEGUIMIENTO[cf3j_registro.accion]">{{ cf3j_registro.accion_texto }}</span>
                        <span>{{ cf3j_registro.usuario }}, {{ cf3j_registro.fecha_hora }}</span>
                        <span v-if="cf3j_registro.accion === 'EDITAR'" class="text-base-content/60">{{ cf3j_registro.campos.join(', ') }}</span>
                        <span v-else-if="cf3j_registro.tabla !== 'Comprobante'" class="text-base-content/60">{{ cf3j_registro.tabla }}</span>
                        <Link :href="route('seguimiento.show', cf3j_registro.id)" class="link link-primary">Ver detalle</Link>
                    </li>
                </ul>
            </div>
        </div>

        <ModalAnular :comprobante="cf3j_anulando" @cerrar="cf3j_anulando = null" />
        <ModalEscaneado :comprobante="cf3j_subiendo" @cerrar="cf3j_subiendo = null" />
    </AppLayout>
</template>
