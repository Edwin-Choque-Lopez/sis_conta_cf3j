<script setup>
// Relaciona un comprobante con el Estado de Cuenta (PartidaController@enlazar): registra sus deudas (debe) y elige las que cobra (haber)
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, CircleCheck, X } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import RegistrarDeuda from '@/components/partidas/RegistrarDeuda.vue';
import ElegirDeudas from '@/components/partidas/ElegirDeudas.vue';
import { usePartidas } from '@/composables/usePartidas';
import { usePermission } from '@/composables/usePermission';
import { aCentavos, mostrarMonto } from '@/utils/montos';

defineProps({
    comprobante: { type: Object, required: true },
    movimientos: { type: Array, required: true }, // una entrada por cuenta del reporte que usa el comprobante
    entidades: { type: Array, required: true },
    personal: { type: Array, required: true },
});

const { can } = usePermission();
const { quitarCobro } = usePartidas();

const queda = (cf3j_monto) => aCentavos(cf3j_monto) > 0n;
</script>

<template>
    <AppLayout :titulo="`Enlazar ${comprobante.titulo}`" :subtitulo="`${comprobante.fecha} · ${comprobante.destinatario.nombre}`">
        <template #acciones>
            <Link v-if="can('comprobantes.ver')" :href="route('comprobantes.show', comprobante.id)" class="btn btn-ghost"><ArrowLeft class="size-4" /> Ver comprobante</Link>
            <Link v-if="can('partidas.ver')" :href="route('partidas.pendientes')" class="btn btn-outline">Pendientes de enlazar</Link>
        </template>

        <p class="mb-4 text-sm text-base-content/70">{{ comprobante.glosa }}</p>
        <p v-if="!movimientos.length" class="text-sm">Este comprobante no usa ninguna de las cuentas del Estado de Cuenta.</p>

        <section v-for="cf3j_movimiento in movimientos" :key="cf3j_movimiento.cuenta.id" class="card bg-base-100 border border-base-300 mb-4 max-w-5xl">
            <div class="card-body">
                <h2 class="card-title text-base">{{ cf3j_movimiento.cuenta.nombre }} <span class="font-mono text-sm font-normal text-base-content/60">{{ cf3j_movimiento.cuenta.codigo }}</span></h2>

                <!-- Lo ya relacionado -->
                <ul v-if="cf3j_movimiento.registradas.length || cf3j_movimiento.cobradas.length" class="flex flex-col gap-1 text-sm">
                    <li v-for="cf3j_partida in cf3j_movimiento.registradas" :key="`deuda-${cf3j_partida.id}`" class="flex flex-wrap items-center gap-2">
                        <span class="badge badge-info badge-soft badge-sm">Deuda</span>
                        <Link v-if="can('partidas.ver')" :href="route('partidas.show', cf3j_partida.id)" class="link link-hover">{{ cf3j_partida.nombre_deudor }}</Link>
                        <span v-else>{{ cf3j_partida.nombre_deudor }}</span>
                        <span class="font-mono">{{ cf3j_partida.monto_texto }}</span>
                    </li>
                    <li v-for="cf3j_cobro in cf3j_movimiento.cobradas" :key="`cobro-${cf3j_cobro.id}`" class="flex flex-wrap items-center gap-2">
                        <span class="badge badge-success badge-soft badge-sm">Cobro</span>
                        <Link v-if="can('partidas.ver')" :href="route('partidas.show', cf3j_cobro.partida_id)" class="link link-hover">{{ cf3j_cobro.nombre }} ({{ cf3j_cobro.documento }})</Link>
                        <span v-else>{{ cf3j_cobro.nombre }} ({{ cf3j_cobro.documento }})</span>
                        <span class="font-mono">{{ cf3j_cobro.monto }}</span>
                        <button v-if="can('partidas.cobrar')" type="button" class="btn btn-ghost btn-xs btn-square text-error" title="Quitar cobro" @click="quitarCobro(cf3j_cobro)"><X class="size-4" /></button>
                    </li>
                </ul>

                <p v-if="!queda(cf3j_movimiento.por_registrar) && !queda(cf3j_movimiento.por_cobrar)" class="flex items-center gap-2 text-sm text-success"><CircleCheck class="size-4" /> No falta enlazar nada en esta cuenta.</p>

                <div v-if="queda(cf3j_movimiento.por_registrar)">
                    <h3 class="font-semibold mt-2">Registrar deuda · Bs. <span class="font-mono">{{ mostrarMonto(aCentavos(cf3j_movimiento.por_registrar)) }}</span> al debe</h3>
                    <!-- La clave cambia al registrar una parte: el formulario vuelve a proponer lo que falta -->
                    <RegistrarDeuda v-if="can('partidas.crear')" :key="cf3j_movimiento.por_registrar" :comprobante="comprobante" :movimiento="cf3j_movimiento" :entidades="entidades" :personal="personal" />
                    <p v-else class="text-sm text-base-content/60">No tiene permiso para registrar deudas.</p>
                </div>

                <div v-if="queda(cf3j_movimiento.por_cobrar)">
                    <h3 class="font-semibold mt-2">Elegir deuda · Bs. <span class="font-mono">{{ mostrarMonto(aCentavos(cf3j_movimiento.por_cobrar)) }}</span> al haber</h3>
                    <ElegirDeudas v-if="can('partidas.cobrar')" :comprobante-id="comprobante.id" :disponible="cf3j_movimiento.por_cobrar" :deudas="cf3j_movimiento.deudas" />
                    <p v-else class="text-sm text-base-content/60">No tiene permiso para registrar cobros.</p>
                </div>
            </div>
        </section>
    </AppLayout>
</template>
