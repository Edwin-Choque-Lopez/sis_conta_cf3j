<script setup>
// Comprobantes de las gestiones abiertas que usan una cuenta del Estado de Cuenta y falta relacionar (PartidaController@pendientes)
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Link2 } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import { usePermission } from '@/composables/usePermission';

defineProps({ movimientos: { type: Object, required: true } }); // paginate() de Laravel

const { can } = usePermission();
</script>

<template>
    <AppLayout titulo="Pendientes de enlazar" subtitulo="Comprobantes a los que les falta registrar la deuda o elegir qué deuda cobran">
        <template #acciones>
            <Link :href="route('partidas.index')" class="btn btn-ghost"><ArrowLeft class="size-4" /> Volver</Link>
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <p class="text-sm text-base-content/60">Del más antiguo al más reciente: registre primero las deudas para poder elegirlas en los cobros.</p>
                <div class="overflow-x-auto mt-2">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th class="w-12">N°</th>
                                <th>Comprobante</th>
                                <th>Nombre / glosa</th>
                                <th>Cuenta</th>
                                <th class="text-right">Deuda sin registrar</th>
                                <th class="text-right">Cobro sin deuda</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(cf3j_movimiento, cf3j_indice) in movimientos.data" :key="`${cf3j_movimiento.comprobante_id}-${cf3j_movimiento.cuenta_id}`">
                                <td class="text-base-content/60">{{ movimientos.from + cf3j_indice }}</td>
                                <td class="whitespace-nowrap">
                                    <Link v-if="can('comprobantes.ver')" :href="route('comprobantes.show', cf3j_movimiento.comprobante_id)" class="font-mono link link-hover">{{ cf3j_movimiento.numero }}</Link>
                                    <span v-else class="font-mono">{{ cf3j_movimiento.numero }}</span>
                                    <span class="block text-xs text-base-content/60">{{ cf3j_movimiento.fecha }}</span>
                                </td>
                                <td>
                                    {{ cf3j_movimiento.destinatario }}
                                    <span class="block text-xs text-base-content/60">{{ cf3j_movimiento.glosa }}</span>
                                </td>
                                <td class="text-sm">{{ cf3j_movimiento.cuenta }}</td>
                                <td class="text-right font-mono">{{ cf3j_movimiento.por_registrar ?? '—' }}</td>
                                <td class="text-right font-mono">{{ cf3j_movimiento.por_cobrar ?? '—' }}</td>
                                <td class="text-right">
                                    <Link v-if="can('partidas.crear') || can('partidas.cobrar')" :href="route('partidas.enlazar', cf3j_movimiento.comprobante_id)" class="btn btn-primary btn-soft btn-sm">
                                        <Link2 class="size-4" /> Enlazar
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="movimientos.data.length === 0">
                                <td colspan="7" class="text-center text-base-content/60 py-8">Todo está enlazado.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Paginacion :datos="movimientos" />
            </div>
        </div>
    </AppLayout>
</template>
