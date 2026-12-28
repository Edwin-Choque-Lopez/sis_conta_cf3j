<script setup>
// Editar una cuenta (CuentaController@edit / @update): nivel y padre no cambian; el correlativo solo en cuentas sin subcuentas ni movimientos
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import CuentaForm from '@/components/cuentas/CuentaForm.vue';
import CampoCodigoCuenta from '@/components/cuentas/CampoCodigoCuenta.vue';
import { useGuardado } from '@/composables/useGuardado';

const cf3j_props = defineProps({
    cuenta: { type: Object, required: true },
    padre: { type: Object, default: null },
    puedeCambiarCodigo: { type: Boolean, default: false },
    prefijo: { type: String, default: '' }, // parte fija del código de la subcuenta
    permitidos: { type: Array, default: () => [] }, // correlativos válidos
    reglaCorrelativo: { type: String, default: '' },
    flujos: { type: Object, default: null }, // clasificaciones del flujo de efectivo; null si no se edita
    ocupados: { type: Array, default: () => [] }, // correlativos de las cuentas hermanas
});

const cf3j_form = useForm({
    correlativo: cf3j_props.cuenta.correlativo,
    nombre_cuenta: cf3j_props.cuenta.nombre_cuenta,
    descripcion_uso: cf3j_props.cuenta.descripcion_uso ?? '',
    flujo_efectivo: cf3j_props.cuenta.flujo_efectivo ?? '',
});

// El correlativo solo se envía si la cuenta permite cambiar su código; si el nombre ya sale en comprobantes, el servidor pide confirmarlo
const { guardar: guardarFormulario } = useGuardado();
const guardar = () =>
    guardarFormulario(cf3j_form, 'put', route('plan_cuentas.update', cf3j_props.cuenta.id), ({ correlativo: cf3j_correlativo, ...cf3j_datos }) =>
        cf3j_props.puedeCambiarCodigo ? { ...cf3j_datos, correlativo: cf3j_correlativo } : cf3j_datos,
    );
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
                            :form="cf3j_form"
                            :prefijo="prefijo"
                            :permitidos="permitidos"
                            :regla-correlativo="reglaCorrelativo"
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

                <CuentaForm :form="cf3j_form" :flujos="flujos" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('plan_cuentas.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="cf3j_form.processing">Guardar cambios</button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
