<script setup>
// Estado de Cuenta (ReporteController@estadoCuenta): lo que falta cobrar al cierre de un mes, una tabla por cuenta
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ListChecks, TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import ModalCuentasEstado from '@/components/reportes/ModalCuentasEstado.vue';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    bloques: { type: Array, required: true }, // { id, codigo, nombre, filas, total, mayor, diferencia }
    descripcion: { type: String, required: true },
    avisos: { type: Array, required: true },
    sinEnlazar: { type: Number, required: true },
    filtros: { type: Object, required: true }, // { gestion, mes, cuentas: [ids] }
    gestiones: { type: Array, required: true },
    meses: { type: Object, required: true },
    desde: { type: String, required: true },
    hasta: { type: String, required: true },
    cuentas: { type: Array, required: true }, // la lista del reporte
    elegibles: { type: Array, required: true },
});

const { can } = usePermission();

const cf3j_gestion = ref(cf3j_props.filtros.gestion);
const cf3j_mes = ref(cf3j_props.filtros.mes);
const cf3j_marcadas = ref([...cf3j_props.filtros.cuentas]);
const cf3j_eligiendo = ref(false);

// El servidor puede corregir los filtros: se muestran los que usó
watch(() => cf3j_props.filtros, (cf3j_nuevos) => {
    cf3j_gestion.value = cf3j_nuevos.gestion;
    cf3j_mes.value = cf3j_nuevos.mes;
    cf3j_marcadas.value = [...cf3j_nuevos.cuentas];
});

// Con todas marcadas no se envía la lista
const parametros = (cf3j_datos) => ({
    gestion: cf3j_datos.gestion,
    mes: cf3j_datos.mes,
    ...(cf3j_datos.cuentas.length < cf3j_props.cuentas.length ? { cuentas: cf3j_datos.cuentas.join(',') } : {}),
});
const cf3j_parametrosActuales = computed(() => parametros(cf3j_props.filtros));

const filtrar = () => {
    if (!cf3j_marcadas.value.length) return;
    router.get(route('reportes.estado_cuenta'), parametros({ gestion: cf3j_gestion.value, mes: cf3j_mes.value, cuentas: cf3j_marcadas.value }), { preserveState: true, preserveScroll: true, replace: true });
};

const urlMayor = (cf3j_id) => route('reportes.libro_mayor', { cuenta: cf3j_id, desde: cf3j_props.desde, hasta: cf3j_props.hasta });
</script>

<template>
    <AppLayout titulo="Estado de Cuenta" :subtitulo="`${descripcion} (Expresado en Bolivianos)`">
        <template #acciones>
            <button v-if="can('reportes.estado_cuenta_cuentas')" type="button" class="btn btn-outline btn-sm" @click="cf3j_eligiendo = true"><ListChecks class="size-4" /> Elegir cuentas</button>
            <BotonExportar v-if="can('reportes.exportar')" ruta="reportes.estado_cuenta.exportar" :parametros="cf3j_parametrosActuales" :formatos="['xlsx', 'pdf']" />
        </template>

        <div v-if="sinEnlazar" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ sinEnlazar === 1 ? 'Falta enlazar 1 movimiento' : `Faltan enlazar ${sinEnlazar} movimientos` }} de esta gestión: el reporte está incompleto.</span>
            <Link v-if="can('partidas.ver')" :href="route('partidas.pendientes')" class="btn btn-sm">Ver pendientes</Link>
        </div>
        <div v-for="cf3j_aviso in avisos" :key="cf3j_aviso" role="alert" class="alert alert-warning alert-soft mb-4">
            <TriangleAlert class="size-5" />
            <span>{{ cf3j_aviso }}</span>
        </div>

        <div class="card bg-base-100 border border-base-300 mb-4">
            <div class="card-body">
                <div class="flex flex-wrap items-center gap-3">
                    <label class="select w-full sm:w-52">
                        <span class="label">Mes</span>
                        <select v-model.number="cf3j_mes" @change="filtrar">
                            <option v-for="(cf3j_nombre, cf3j_numero) in meses" :key="cf3j_numero" :value="Number(cf3j_numero)">{{ cf3j_nombre }}</option>
                        </select>
                    </label>
                    <label class="select w-full sm:w-56">
                        <span class="label">Gestión</span>
                        <select v-model="cf3j_gestion" @change="filtrar">
                            <option v-for="cf3j_opcion in gestiones" :key="cf3j_opcion.anio" :value="cf3j_opcion.anio">{{ cf3j_opcion.anio }}{{ cf3j_opcion.cerrada ? ' (cerrada)' : '' }}</option>
                        </select>
                    </label>
                    <p class="text-sm text-base-content/60">Todo lo pendiente al último día del mes, también de años anteriores.</p>
                </div>
                <div class="flex flex-wrap gap-x-5 gap-y-2 mt-1">
                    <label v-for="cf3j_cuenta in cuentas" :key="cf3j_cuenta.id" class="flex cursor-pointer items-center gap-2 text-sm">
                        <input v-model="cf3j_marcadas" type="checkbox" class="checkbox checkbox-primary checkbox-sm" :value="cf3j_cuenta.id" @change="filtrar" />
                        {{ cf3j_cuenta.nombre }}
                    </label>
                </div>
                <p v-if="!cf3j_marcadas.length" class="text-sm text-error">Marque al menos una cuenta.</p>
            </div>
        </div>

        <section v-for="cf3j_bloque in bloques" :key="cf3j_bloque.id" class="card bg-base-100 border border-base-300 mb-4">
            <div class="card-body">
                <h2 class="card-title text-base">{{ cf3j_bloque.nombre }} <span class="font-mono text-sm font-normal text-base-content/60">{{ cf3j_bloque.codigo }}</span></h2>
                <div class="overflow-x-auto">
                    <table class="table table-sm table-zebra">
                        <thead>
                            <tr>
                                <th>Nº documento</th>
                                <th>Nombre</th>
                                <th>Detalle</th>
                                <th class="text-right">Saldo a cobrar</th>
                                <th>Observaciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="cf3j_fila in cf3j_bloque.filas" :key="cf3j_fila.id">
                                <td class="whitespace-nowrap font-mono text-xs">{{ cf3j_fila.documento }}</td>
                                <td>
                                    <Link v-if="can('partidas.ver')" :href="route('partidas.show', cf3j_fila.id)" class="link link-hover" title="Ver la deuda y sus cobros">{{ cf3j_fila.nombre }}</Link>
                                    <template v-else>{{ cf3j_fila.nombre }}</template>
                                </td>
                                <td>{{ cf3j_fila.detalle }}</td>
                                <td class="text-right font-mono">{{ cf3j_fila.saldo }}</td>
                                <td>{{ cf3j_fila.observaciones }}</td>
                            </tr>
                            <tr v-if="!cf3j_bloque.filas.length"><td colspan="5" class="text-center text-base-content/60 py-4">Sin deudas por cobrar: esta cuenta no sale en el PDF ni en el Excel.</td></tr>
                        </tbody>
                        <tfoot v-if="cf3j_bloque.filas.length">
                            <tr class="font-semibold text-base-content">
                                <td colspan="3" class="text-right">Total</td>
                                <td class="text-right font-mono">{{ cf3j_bloque.total }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p v-if="cf3j_bloque.diferencia" class="flex flex-wrap items-center gap-2 text-sm text-warning">
                    <TriangleAlert class="size-4" />
                    El Libro Mayor tiene {{ cf3j_bloque.mayor }} a esta fecha: diferencia de {{ cf3j_bloque.diferencia }}.
                    <Link v-if="can('reportes.libro_mayor')" :href="urlMayor(cf3j_bloque.id)" class="link">Ver en el Libro Mayor</Link>
                </p>
                <p v-else class="text-sm text-base-content/60">Coincide con el Libro Mayor.</p>
            </div>
        </section>

        <ModalCuentasEstado :abierto="cf3j_eligiendo" :elegibles="elegibles" :elegidas="cuentas.map((cf3j_cuenta) => cf3j_cuenta.id)" :gestion="filtros.gestion" :mes="filtros.mes" @cerrar="cf3j_eligiendo = false" />
    </AppLayout>
</template>
