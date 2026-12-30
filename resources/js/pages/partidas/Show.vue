<script setup>
// Ficha de una deuda (PartidaController@show): sus cobros y el registro de uno nuevo
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Link2, Pencil, Trash2, X } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import CampoAutocompletar from '@/components/ui/CampoAutocompletar.vue';
import { usePartidas } from '@/composables/usePartidas';
import { usePermission } from '@/composables/usePermission';
import { aCentavos, filtrarMonto } from '@/utils/montos';

const cf3j_props = defineProps({
    partida: { type: Object, required: true },
    candidatos: { type: Array, default: null }, // comprobantes que pueden cobrarla; null si no se puede cobrar
});

const { can } = usePermission();
const { eliminarPartida, quitarCobro } = usePartidas();

const cf3j_form = useForm({ comprobante_id: null, monto: '' });

// Al elegir el comprobante propone cobrar todo lo posible
const elegir = (cf3j_id) => {
    cf3j_form.comprobante_id = cf3j_id;
    const cf3j_elegido = cf3j_props.candidatos.find((cf3j_candidato) => cf3j_candidato.id === cf3j_id);
    if (cf3j_elegido) {
        cf3j_form.monto = aCentavos(cf3j_elegido.disponible) < aCentavos(cf3j_props.partida.saldo) ? cf3j_elegido.disponible : cf3j_props.partida.saldo;
    }
};
const cf3j_error = computed(() => cf3j_form.errors['cobros.0.monto'] || cf3j_form.errors.cobros);

const cobrar = () =>
    cf3j_form
        .transform((cf3j_datos) => ({ comprobante_id: cf3j_datos.comprobante_id, cobros: [{ partida_id: cf3j_props.partida.id, monto: cf3j_datos.monto.replace(/\.$/, '') }] }))
        .post(route('partidas.cobros.store'), { preserveScroll: true, onSuccess: () => cf3j_form.reset() });
</script>

<template>
    <AppLayout :titulo="partida.nombre_deudor" :subtitulo="`${partida.cuenta.codigo} · ${partida.cuenta.nombre}`">
        <template #acciones>
            <Link :href="route('partidas.index')" class="btn btn-ghost"><ArrowLeft class="size-4" /> Volver</Link>
            <Link v-if="can('partidas.editar') && partida.editable" :href="route('partidas.edit', partida.id)" class="btn btn-primary"><Pencil class="size-4" /> Editar</Link>
            <button v-if="can('partidas.eliminar') && !partida.motivo_bloqueo && !partida.tiene_cobros" type="button" class="btn btn-error btn-outline" @click="eliminarPartida(partida)">
                <Trash2 class="size-4" /> Eliminar
            </button>
        </template>

        <div v-if="partida.anulada" role="alert" class="alert alert-error alert-soft mb-4">El comprobante de esta deuda está anulado: ya no cuenta en el Estado de Cuenta.</div>

        <div class="grid lg:grid-cols-3 gap-4">
            <div class="card bg-base-100 border border-base-300">
                <div class="card-body">
                    <dl class="space-y-3">
                        <div>
                            <dt class="text-sm text-base-content/60">Saldo por cobrar</dt>
                            <dd class="font-mono text-2xl font-semibold">{{ partida.saldo_texto }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Deuda original / cobrado</dt>
                            <dd class="font-mono">{{ partida.monto_texto }} / {{ partida.cobrado_texto }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Documento</dt>
                            <dd>
                                <Link v-if="partida.comprobante?.visible && can('comprobantes.ver')" :href="route('comprobantes.show', partida.comprobante.id)" class="link link-primary font-mono">{{ partida.comprobante.numero }}</Link>
                                <span v-else-if="partida.comprobante" class="font-mono">{{ partida.comprobante.numero }}</span>
                                <span v-else>Saldo anterior al sistema</span>
                                · {{ partida.fecha_texto }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Detalle</dt>
                            <dd>{{ partida.detalle }}</dd>
                        </div>
                        <div v-if="partida.observaciones">
                            <dt class="text-sm text-base-content/60">Observaciones</dt>
                            <dd>{{ partida.observaciones }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Registrada por</dt>
                            <dd>{{ partida.registrada_por }}, {{ partida.registrada_en }}</dd>
                        </div>
                    </dl>
                    <p v-if="partida.motivo_bloqueo" class="mt-3 text-sm text-base-content/60">{{ partida.motivo_bloqueo }}</p>
                </div>
            </div>

            <div class="lg:col-span-2 flex flex-col gap-4">
                <div class="card bg-base-100 border border-base-300">
                    <div class="card-body">
                        <h2 class="card-title text-base">Cobros</h2>
                        <p v-if="!partida.cobros.length" class="text-sm text-base-content/60">Todavía no se cobró nada.</p>
                        <div v-else class="overflow-x-auto">
                            <table class="table table-sm">
                                <thead>
                                    <tr><th>Comprobante</th><th>Fecha</th><th>Relacionado por</th><th class="text-right">Monto</th><th></th></tr>
                                </thead>
                                <tbody>
                                    <tr v-for="cf3j_cobro in partida.cobros" :key="cf3j_cobro.id" :class="{ 'opacity-60': cf3j_cobro.anulado }">
                                        <td>
                                            <Link v-if="cf3j_cobro.comprobante.visible && can('comprobantes.ver')" :href="route('comprobantes.show', cf3j_cobro.comprobante.id)" class="link link-primary font-mono">{{ cf3j_cobro.comprobante.numero }}</Link>
                                            <span v-else class="font-mono">{{ cf3j_cobro.comprobante.numero }}</span>
                                            <span v-if="cf3j_cobro.anulado" class="badge badge-error badge-soft badge-xs ms-1">Anulado: no cuenta</span>
                                        </td>
                                        <td>{{ cf3j_cobro.comprobante.fecha }}</td>
                                        <td>{{ cf3j_cobro.por }}</td>
                                        <td class="text-right font-mono" :class="{ 'line-through': cf3j_cobro.anulado }">{{ cf3j_cobro.monto }}</td>
                                        <td class="text-right">
                                            <button v-if="can('partidas.cobrar') && !cf3j_cobro.motivo_bloqueo" type="button" class="btn btn-ghost btn-xs btn-square text-error" title="Quitar cobro" @click="quitarCobro(cf3j_cobro)">
                                                <X class="size-4" />
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <form v-if="candidatos" class="card bg-base-100 border border-base-300" @submit.prevent="cobrar">
                    <div class="card-body">
                        <h2 class="card-title text-base">Registrar cobro</h2>
                        <p v-if="!candidatos.length" class="text-sm text-base-content/60">
                            No hay comprobantes con «{{ partida.cuenta.nombre }}» al haber y sin enlazar desde el {{ partida.fecha_texto }}. Registre primero el comprobante del cobro.
                        </p>
                        <template v-else>
                            <CampoFormulario etiqueta="Comprobante del cobro" :error="cf3j_form.errors.comprobante_id">
                                <CampoAutocompletar
                                    :model-value="cf3j_form.comprobante_id"
                                    :opciones="candidatos"
                                    :buscar-en="(cf3j_opcion) => `${cf3j_opcion.numero} ${cf3j_opcion.fecha} ${cf3j_opcion.nombre} ${cf3j_opcion.glosa}`"
                                    :mostrar="(cf3j_opcion) => `${cf3j_opcion.numero} · ${cf3j_opcion.fecha} · ${cf3j_opcion.nombre}`"
                                    :error="!!cf3j_form.errors.comprobante_id"
                                    placeholder="Número, fecha, nombre o glosa"
                                    @update:model-value="elegir"
                                >
                                    <template #opcion="{ opcion: cf3j_opcion }">
                                        <div class="flex flex-col items-start text-left">
                                            <span><span class="font-mono">{{ cf3j_opcion.numero }}</span> · {{ cf3j_opcion.fecha }} · {{ cf3j_opcion.nombre }} · Bs. {{ cf3j_opcion.disponible }}</span>
                                            <span class="text-xs text-base-content/50">{{ cf3j_opcion.glosa }}</span>
                                        </div>
                                    </template>
                                </CampoAutocompletar>
                            </CampoFormulario>
                            <CampoFormulario etiqueta="Monto que paga de esta deuda (Bs)" :error="cf3j_error">
                                <input v-model="cf3j_form.monto" type="text" inputmode="decimal" class="input w-full sm:w-56 font-mono text-right" :class="{ 'input-error': cf3j_error }" placeholder="0.00" required @input="cf3j_form.monto = filtrarMonto(cf3j_form.monto)" />
                            </CampoFormulario>
                            <div class="card-actions justify-end">
                                <button class="btn btn-primary" :disabled="cf3j_form.processing || !cf3j_form.comprobante_id">
                                    <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                                    <Link2 v-else class="size-4" /> Registrar cobro
                                </button>
                            </div>
                        </template>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
