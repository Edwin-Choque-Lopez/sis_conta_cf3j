<script setup>
// Partidas por cobrar (PartidaController@index): cada deuda con lo cobrado y su saldo de hoy
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Eye, Link2, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoBusqueda from '@/components/ui/CampoBusqueda.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import { usePartidas } from '@/composables/usePartidas';
import { usePermission } from '@/composables/usePermission';
import { COLORES_ACCION } from '@/utils/coloresAcciones';

const cf3j_props = defineProps({
    partidas: { type: Object, required: true }, // paginate() de Laravel
    filtros: { type: Object, required: true },
    estados: { type: Object, required: true },
    cuentas: { type: Array, required: true },
    sinEnlazar: { type: Number, required: true }, // comprobantes que faltan relacionar
});

const { can } = usePermission();
const { eliminarPartida } = usePartidas();

const cf3j_filtros = reactive({ ...cf3j_props.filtros });
const filtrar = () => {
    const cf3j_parametros = Object.fromEntries(Object.entries(cf3j_filtros).filter(([, cf3j_valor]) => cf3j_valor));
    router.get(route('partidas.index'), cf3j_parametros, { preserveState: true, preserveScroll: true, replace: true });
};
</script>

<template>
    <AppLayout titulo="Partidas por cobrar" subtitulo="Deudas con la empresa y sus cobros; de aquí sale el Estado de Cuenta">
        <template #acciones>
            <Link :href="route('partidas.pendientes')" class="btn btn-outline">
                <Link2 class="size-4" /> Pendientes de enlazar
                <span v-if="sinEnlazar" class="badge badge-warning badge-sm">{{ sinEnlazar }}</span>
            </Link>
            <Link v-if="can('partidas.crear')" :href="route('partidas.create')" class="btn btn-primary"><Plus class="size-4" /> Saldo anterior</Link>
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-col lg:flex-row gap-3 lg:items-center">
                    <CampoBusqueda v-model="cf3j_filtros.buscar" placeholder="Nombre, CI, NIT o detalle" @buscar="filtrar" />
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 lg:ms-auto">
                        <select v-model="cf3j_filtros.cuenta" class="select" aria-label="Cuenta" @change="filtrar">
                            <option value="">Todas las cuentas</option>
                            <option v-for="cf3j_cuenta in cuentas" :key="cf3j_cuenta.id" :value="String(cf3j_cuenta.id)">{{ cf3j_cuenta.nombre }}</option>
                        </select>
                        <select v-model="cf3j_filtros.estado" class="select" aria-label="Estado" @change="filtrar">
                            <option v-for="(cf3j_texto, cf3j_clave) in estados" :key="cf3j_clave" :value="cf3j_clave">{{ cf3j_texto }}</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th class="w-12">N°</th>
                                <th>Documento</th>
                                <th>Nombre / detalle</th>
                                <th>Cuenta</th>
                                <th class="text-right">Deuda</th>
                                <th class="text-right">Cobrado</th>
                                <th class="text-right">Saldo</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(cf3j_partida, cf3j_indice) in partidas.data" :key="cf3j_partida.id" :class="{ 'opacity-60': cf3j_partida.anulada }">
                                <td class="text-base-content/60">{{ partidas.from + cf3j_indice }}</td>
                                <td class="whitespace-nowrap font-mono text-sm">{{ cf3j_partida.texto_documento }}</td>
                                <td>
                                    <Link :href="route('partidas.show', cf3j_partida.id)" class="font-medium link link-hover">{{ cf3j_partida.nombre_deudor }}</Link>
                                    <span v-if="cf3j_partida.anulada" class="badge badge-error badge-soft badge-xs ms-1">Comprobante anulado</span>
                                    <span class="block text-xs text-base-content/60">{{ cf3j_partida.detalle }}</span>
                                </td>
                                <td class="text-sm">{{ cf3j_partida.cuenta.nombre }}</td>
                                <td class="text-right font-mono">{{ cf3j_partida.monto_texto }}</td>
                                <td class="text-right font-mono">{{ cf3j_partida.cobrado_texto }}</td>
                                <td class="text-right font-mono font-semibold">{{ cf3j_partida.saldo_texto }}</td>
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <Link :href="route('partidas.show', cf3j_partida.id)" class="btn btn-ghost btn-sm btn-square" :class="COLORES_ACCION.ver" title="Ver deuda y cobros"><Eye class="size-4" /></Link>
                                        <Link
                                            v-if="can('partidas.editar') && cf3j_partida.editable"
                                            :href="route('partidas.edit', cf3j_partida.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.editar"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            v-if="can('partidas.eliminar') && !cf3j_partida.motivo_bloqueo && !cf3j_partida.tiene_cobros"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.eliminar"
                                            title="Eliminar"
                                            @click="eliminarPartida(cf3j_partida)"
                                        >
                                            <Trash2 class="size-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="partidas.data.length === 0">
                                <td colspan="8" class="text-center text-base-content/60 py-8">No se encontraron deudas.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Paginacion :datos="partidas" />
            </div>
        </div>
    </AppLayout>
</template>
