<script setup>
// Editar una cuenta (CuentaController@edit / @update): nivel y padre no cambian; el correlativo solo en cuentas sin subcuentas ni movimientos
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import CuentaForm from '@/components/cuentas/CuentaForm.vue';
import CampoCodigoCuenta from '@/components/cuentas/CampoCodigoCuenta.vue';

const props = defineProps({
    cuenta: { type: Object, required: true },
    padre: { type: Object, default: null },
    puedeCambiarCodigo: { type: Boolean, default: false },
    ocupados: { type: Array, default: () => [] }, // correlativos de las cuentas hermanas
});

const form = useForm({
    correlativo: props.cuenta.correlativo,
    nombre_cuenta: props.cuenta.nombre_cuenta,
    descripcion_uso: props.cuenta.descripcion_uso ?? '',
});

// El correlativo solo se envía si la cuenta permite cambiar su código
const guardar = () =>
    form
        .transform(({ correlativo, ...datos }) => (props.puedeCambiarCodigo ? { ...datos, correlativo } : datos))
        .put(route('plan_cuentas.update', props.cuenta.id));
</script>

<template>
    <AppLayout :titulo="`Editar cuenta ${cuenta.codigo_cuenta}`">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <div class="grid sm:grid-cols-3 gap-4">
                    <div v-if="padre" class="sm:col-span-3">
                        <p class="text-sm text-base-content/60">Cuenta padre (nivel {{ padre.nivel }})</p>
                        <p class="font-medium">
                            <span class="font-mono">{{ padre.codigo_cuenta }}</span> — {{ padre.nombre_cuenta }}
                        </p>
                    </div>
                    <div v-if="puedeCambiarCodigo && padre" class="sm:col-span-3">
                        <CampoCodigoCuenta
                            :form="form"
                            :prefijo="padre.codigo_cuenta"
                            :digitos="cuenta.correlativo.length"
                            :sugerido="cuenta.correlativo"
                            :ocupados="ocupados"
                            editando
                        />
                    </div>
                    <div v-else>
                        <p class="text-sm text-base-content/60">Código</p>
                        <p class="font-mono font-medium">{{ cuenta.codigo_cuenta }}</p>
                        <p v-if="padre" class="text-xs text-base-content/60">Fijo: la cuenta tiene subcuentas o movimientos</p>
                    </div>
                    <div>
                        <p class="text-sm text-base-content/60">Nivel</p>
                        <p class="font-medium">{{ cuenta.nivel }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-base-content/60">Movimientos</p>
                        <p class="font-medium">{{ cuenta.acepta_movimiento ? 'Acepta' : 'No acepta (agrupadora)' }}</p>
                    </div>
                </div>

                <CuentaForm :form="form" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('plan_cuentas.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="form.processing">Guardar cambios</button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
