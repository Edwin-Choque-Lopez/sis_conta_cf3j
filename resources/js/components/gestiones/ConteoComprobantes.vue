<script setup>
// Comprobantes de una gestión por tipo: los vigentes, los anulados, el total y los que faltan escanear
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ESTILOS_TIPO } from '@/components/comprobantes/tiposComprobante';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    anio: { type: Number, required: true },
    porTipo: { type: Array, required: true }, // [{ tipo, vigentes, anulados, sin_escaneado }]
    totales: { type: Object, required: true }, // { vigentes, anulados, sin_escaneado }
});

const { can } = usePermission();

const cf3j_nombres = { INGRESO: 'Ingresos', EGRESO: 'Egresos', TRASPASO: 'Traspasos' };

// Los tipos y, al final, la suma de todos (sin tipo)
const cf3j_filas = computed(() => [...cf3j_props.porTipo, { tipo: '', ...cf3j_props.totales }]);

// Columnas que abren la lista de comprobantes con su estado
const cf3j_estados = { vigentes: 'VIGENTE', anulados: 'ANULADO' };

const enlace = (cf3j_fila, cf3j_columna) =>
    route('comprobantes.index', { gestion: cf3j_props.anio, estado: cf3j_estados[cf3j_columna], ...(cf3j_fila.tipo ? { tipo: cf3j_fila.tipo } : {}) });
</script>

<template>
    <!-- Relleno corto para que las cinco columnas entren en la tarjeta -->
    <div class="overflow-x-auto rounded-box border border-base-300">
        <table class="table table-sm [&_td]:px-2 [&_th]:px-2">
            <thead>
                <tr class="align-bottom text-xs">
                    <th>Tipo</th>
                    <th class="text-right">Comprobantes</th>
                    <th class="text-right">Anulados</th>
                    <th class="text-right">Total</th>
                    <th class="text-right whitespace-normal" title="Comprobantes sin anular que aún no tienen su escaneado firmado">Sin escaneado</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="cf3j_fila in cf3j_filas" :key="cf3j_fila.tipo" :class="{ 'bg-base-200 font-semibold': !cf3j_fila.tipo }">
                    <th class="whitespace-nowrap" :class="cf3j_fila.tipo ? 'font-medium' : 'font-semibold'">
                        <span v-if="cf3j_fila.tipo" class="flex items-center gap-2">
                            <component :is="ESTILOS_TIPO[cf3j_fila.tipo].icono" class="size-4" :class="ESTILOS_TIPO[cf3j_fila.tipo].texto" />
                            {{ cf3j_nombres[cf3j_fila.tipo] }}
                        </span>
                        <template v-else>Total</template>
                    </th>
                    <td v-for="(cf3j_estado, cf3j_columna) in cf3j_estados" :key="cf3j_estado" class="text-right">
                        <Link v-if="cf3j_fila[cf3j_columna] && can('comprobantes.ver')" :href="enlace(cf3j_fila, cf3j_columna)" class="link link-hover link-primary" title="Ver estos comprobantes">
                            {{ cf3j_fila[cf3j_columna] }}
                        </Link>
                        <span v-else :class="{ 'text-base-content/40': !cf3j_fila[cf3j_columna] }">{{ cf3j_fila[cf3j_columna] }}</span>
                    </td>
                    <td class="text-right" :class="{ 'text-base-content/40': !(cf3j_fila.vigentes + cf3j_fila.anulados) }">{{ cf3j_fila.vigentes + cf3j_fila.anulados }}</td>
                    <td class="text-right" :class="cf3j_fila.sin_escaneado ? 'font-semibold text-warning' : 'text-base-content/40'">{{ cf3j_fila.sin_escaneado }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
