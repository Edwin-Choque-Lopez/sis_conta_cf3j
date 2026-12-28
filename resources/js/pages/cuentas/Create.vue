<script setup>
// Crear una subcuenta (CuentaController@create / @store): el código se sugiere y se puede cambiar su correlativo; el nivel lo asigna el sistema
import { Link, useForm } from '@inertiajs/vue3';
import { TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CuentaForm from '@/components/cuentas/CuentaForm.vue';
import CampoCodigoCuenta from '@/components/cuentas/CampoCodigoCuenta.vue';

const cf3j_props = defineProps({
    padre: { type: Object, required: true },
    nivel: { type: Number, required: true },
    correlativoSugerido: { type: String, required: true }, // vacío si solo quedan padres de bloque (100 … 900)
    avisoSinSugerencia: { type: String, default: '' },
    flujos: { type: Object, default: null }, // clasificaciones del flujo de efectivo; null en ingresos y egresos
    flujoSugerido: { type: String, default: null }, // la de la cuenta padre
    digitos: { type: Number, required: true },
    prefijo: { type: String, default: '' }, // parte fija del código de la subcuenta
    permitidos: { type: Array, default: () => [] }, // correlativos válidos
    reglaCorrelativo: { type: String, default: '' },
    ocupados: { type: Array, default: () => [] }, // correlativos de las subcuentas que ya existen
});

const cf3j_form = useForm({
    cuenta_padre_id: cf3j_props.padre.id,
    correlativo: cf3j_props.correlativoSugerido,
    nombre_cuenta: '',
    descripcion_uso: '',
    flujo_efectivo: cf3j_props.flujoSugerido ?? '',
});

// Si el usuario dejó el correlativo sugerido, se envía vacío para que el servidor elija el libre al guardar
const guardar = () =>
    cf3j_form
        .transform((cf3j_datos) => ({
            ...cf3j_datos,
            correlativo: cf3j_datos.correlativo === cf3j_props.correlativoSugerido ? '' : cf3j_datos.correlativo,
        }))
        .post(route('plan_cuentas.store'));
</script>

<template>
    <AppLayout titulo="Nueva subcuenta">
        <form class="card bg-base-100 border border-base-300 max-w-3xl" @submit.prevent="guardar">
            <div class="card-body">
                <div class="grid sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-3">
                        <p class="text-sm text-base-content/60">Cuenta padre (nivel {{ padre.nivel }})</p>
                        <p class="font-medium">
                            <span class="font-mono">{{ padre.codigo_cuenta }}</span> — {{ padre.nombre_cuenta }}
                        </p>
                    </div>
                    <div class="sm:col-span-2">
                        <CampoCodigoCuenta
                            :form="cf3j_form"
                            :prefijo="prefijo"
                            :permitidos="permitidos"
                            :regla-correlativo="reglaCorrelativo"
                            :digitos="digitos"
                            :sugerido="correlativoSugerido"
                            :aviso-sin-sugerencia="avisoSinSugerencia"
                            :ocupados="ocupados"
                        />
                    </div>
                    <div>
                        <p class="text-sm text-base-content/60">Nivel</p>
                        <p class="font-medium">{{ nivel }}</p>
                    </div>
                </div>

                <div v-if="padre.acepta_movimiento" role="alert" class="alert alert-warning alert-soft mt-2">
                    <TriangleAlert class="size-4" />
                    <span>
                        La cuenta {{ padre.codigo_cuenta }} dejará de aceptar movimientos: a partir de ahora los
                        movimientos se registran en sus subcuentas.
                    </span>
                </div>

                <p v-if="cf3j_form.errors.cuenta_padre_id" class="text-error text-sm mt-2">{{ cf3j_form.errors.cuenta_padre_id }}</p>

                <CuentaForm :form="cf3j_form" :flujos="flujos" />

                <div class="card-actions justify-end mt-4">
                    <Link :href="route('plan_cuentas.index')" class="btn btn-ghost">Cancelar</Link>
                    <button class="btn btn-primary" :disabled="cf3j_form.processing">Guardar</button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
