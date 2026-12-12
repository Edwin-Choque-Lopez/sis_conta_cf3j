<!-- [EJEMPLO] Listado del plan de cuentas con búsqueda y paginación (CuentaController@index) -->
<script setup>
import { ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Plus, Pencil, Trash2, Search } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Paginacion from '@/components/Paginacion.vue';
import { usePermission } from '@/composables/usePermission';

const props = defineProps({
    cuentas: { type: Object, required: true }, // paginado: { data, links, total, ... }
    filtros: { type: Object, default: () => ({}) },
});

const { can } = usePermission();
const buscar = ref(props.filtros.buscar ?? '');

// Búsqueda con espera de 400 ms para no consultar en cada tecla
let temporizador;
watch(buscar, (valor) => {
    clearTimeout(temporizador);
    temporizador = setTimeout(() => {
        router.get(route('cuentas.index'), { buscar: valor || undefined }, { preserveState: true, replace: true });
    }, 400);
});

const eliminar = (cuenta) => {
    if (confirm(`¿Eliminar la cuenta ${cuenta.codigo} - ${cuenta.nombre}?`)) {
        router.delete(route('cuentas.destroy', cuenta.id), { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout titulo="Plan de cuentas">
        <div class="card bg-base-100 shadow">
            <div class="card-body">
                <div class="flex flex-wrap gap-2 justify-between items-center">
                    <label class="input">
                        <Search class="size-4 opacity-60" />
                        <input v-model="buscar" type="search" placeholder="Buscar por código o nombre" />
                    </label>
                    <Link v-if="can('cuentas.crear')" :href="route('cuentas.create')" class="btn btn-primary">
                        <Plus class="size-4" /> Nueva cuenta
                    </Link>
                </div>

                <div class="overflow-x-auto mt-4">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Nombre</th>
                                <th>Tipo</th>
                                <th>Movimiento</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="cuenta in cuentas.data" :key="cuenta.id">
                                <td class="font-mono">{{ cuenta.codigo }}</td>
                                <td :style="{ paddingLeft: `${cuenta.nivel}rem` }">{{ cuenta.nombre }}</td>
                                <td><span class="badge badge-ghost capitalize">{{ cuenta.tipo }}</span></td>
                                <td>
                                    <span v-if="cuenta.es_de_movimiento" class="badge badge-success badge-sm">Sí</span>
                                    <span v-else class="badge badge-sm">No</span>
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <Link
                                        v-if="can('cuentas.editar')"
                                        :href="route('cuentas.edit', cuenta.id)"
                                        class="btn btn-ghost btn-sm btn-square"
                                        title="Editar"
                                    >
                                        <Pencil class="size-4" />
                                    </Link>
                                    <button
                                        v-if="can('cuentas.eliminar')"
                                        class="btn btn-ghost btn-sm btn-square text-error"
                                        title="Eliminar"
                                        @click="eliminar(cuenta)"
                                    >
                                        <Trash2 class="size-4" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="cuentas.data.length === 0">
                                <td colspan="5" class="text-center text-base-content/60">No hay cuentas registradas.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap gap-2 justify-between items-center mt-4">
                    <span class="text-sm text-base-content/60">Total: {{ cuentas.total }}</span>
                    <Paginacion :links="cuentas.links" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
