<script setup>
// Ver una cuenta en modo solo lectura (CuentaController@show): mismos datos que el formulario de creación y sus subcuentas
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Eye, Lock } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CuentaForm from '@/components/cuentas/CuentaForm.vue';

const cf3j_props = defineProps({
    cuenta: { type: Object, required: true },
    padre: { type: Object, default: null }, // null en las cuentas de nivel 1
    flujo: { type: String, default: null }, // actividad en el flujo de efectivo; null si no se clasifica
    subcuentas: { type: Array, required: true }, // subcuentas directas, activas e inactivas
});

// CuentaForm recibe un objeto con la forma de useForm; aquí solo se muestran los valores
const cf3j_datosCuenta = {
    nombre_cuenta: cf3j_props.cuenta.nombre_cuenta,
    descripcion_uso: cf3j_props.cuenta.descripcion_uso ?? '',
    errors: {},
};
</script>

<template>
    <AppLayout :titulo="`Cuenta ${cuenta.codigo_cuenta}`" :subtitulo="cuenta.nombre_cuenta">
        <template #acciones>
            <Link :href="route('plan_cuentas.index')" class="btn btn-ghost btn-sm"><ArrowLeft class="size-4" /> Volver al plan de cuentas</Link>
        </template>

        <div class="flex flex-col gap-4 max-w-3xl">
            <div class="card bg-base-100 border border-base-300">
                <div class="card-body">
                    <div class="grid sm:grid-cols-4 gap-4">
                        <div class="sm:col-span-4">
                            <p class="text-sm text-base-content/60">Cuenta padre</p>
                            <p v-if="padre" class="font-medium">
                                <Link :href="route('plan_cuentas.show', padre.id)" class="link link-hover">
                                    <span class="font-mono">{{ padre.codigo_cuenta }}</span> — {{ padre.nombre_cuenta }}
                                </Link>
                                <span v-if="!padre.estado" class="badge badge-error badge-sm ml-2">Inactiva</span>
                            </p>
                            <p v-else class="font-medium flex items-center gap-1">
                                <Lock class="size-3.5 opacity-60" /> Cuenta principal de nivel 1 (fija)
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-base-content/60">Código</p>
                            <p class="font-mono font-medium">{{ cuenta.codigo_cuenta }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-base-content/60">Nivel</p>
                            <p class="font-medium">{{ cuenta.nivel }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-base-content/60">Estado</p>
                            <span v-if="cuenta.estado" class="badge badge-outline">Activa</span>
                            <span v-else class="badge badge-error">Inactiva</span>
                        </div>
                        <div>
                            <p class="text-sm text-base-content/60">Acepta movimientos</p>
                            <span v-if="cuenta.acepta_movimiento" class="badge badge-success">Sí</span>
                            <span v-else class="badge badge-ghost">No</span>
                        </div>
                        <div v-if="flujo" class="sm:col-span-2">
                            <p class="text-sm text-base-content/60">Flujo de efectivo</p>
                            <p class="font-medium">{{ flujo }}</p>
                        </div>
                    </div>

                    <CuentaForm :form="cf3j_datosCuenta" solo-lectura />
                </div>
            </div>

            <div class="card bg-base-100 border border-base-300">
                <div class="card-body">
                    <h2 class="card-title text-base">Subcuentas ({{ subcuentas.length }})</h2>

                    <div v-if="subcuentas.length" class="overflow-x-auto">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Nombre</th>
                                    <th class="text-center">Movimiento</th>
                                    <th class="text-center">Estado</th>
                                    <th class="text-right">Ver</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="cf3j_subcuenta in subcuentas" :key="cf3j_subcuenta.id" class="hover:bg-base-200" :class="{ 'opacity-50': !cf3j_subcuenta.estado }">
                                    <td class="font-mono whitespace-nowrap">{{ cf3j_subcuenta.codigo_cuenta }}</td>
                                    <td>{{ cf3j_subcuenta.nombre_cuenta }}</td>
                                    <td class="text-center">
                                        <span v-if="cf3j_subcuenta.acepta_movimiento" class="badge badge-success badge-sm">Sí</span>
                                        <span v-else class="badge badge-ghost badge-sm">No</span>
                                    </td>
                                    <td class="text-center">
                                        <span v-if="cf3j_subcuenta.estado" class="badge badge-outline badge-sm">Activa</span>
                                        <span v-else class="badge badge-error badge-sm">Inactiva</span>
                                    </td>
                                    <td class="text-right">
                                        <Link :href="route('plan_cuentas.show', cf3j_subcuenta.id)" class="btn btn-ghost btn-xs btn-square" title="Ver cuenta">
                                            <Eye class="size-4" />
                                        </Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="text-sm text-base-content/60">
                        Esta cuenta no tiene subcuentas{{ cuenta.acepta_movimiento ? ': es la que recibe los movimientos.' : '.' }}
                    </p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
