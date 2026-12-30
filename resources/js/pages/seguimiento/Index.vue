<script setup>
// Seguimiento (SeguimientoController@index): quién cambió los comprobantes y las gestiones. Solo consulta
import { computed, reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Eye } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import CampoBusqueda from '@/components/ui/CampoBusqueda.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import { COLORES_ACCION_SEGUIMIENTO } from '@/components/seguimiento/acciones';
import { usePermission } from '@/composables/usePermission';
import { COLORES_ACCION } from '@/utils/coloresAcciones';

const cf3j_props = defineProps({
    registros: { type: Object, required: true }, // paginate() de Laravel
    filtros: { type: Object, default: () => ({}) },
    modulos: { type: Object, required: true },
    moduloDefecto: { type: String, required: true },
    acciones: { type: Object, required: true },
    usuarios: { type: Array, required: true },
});

const { can } = usePermission();

const cf3j_filtros = reactive({
    modulo: cf3j_props.filtros.modulo,
    usuario: cf3j_props.filtros.usuario ?? '',
    accion: cf3j_props.filtros.accion ?? '',
    desde: cf3j_props.filtros.desde ?? '',
    hasta: cf3j_props.filtros.hasta ?? '',
    buscar: cf3j_props.filtros.buscar ?? '',
    por_pagina: cf3j_props.filtros.por_pagina ?? '',
});

// Solo los filtros con valor; el módulo por defecto no hace falta en la dirección
const parametros = (cf3j_valores) =>
    Object.fromEntries(Object.entries(cf3j_valores).filter(([cf3j_clave, cf3j_valor]) => cf3j_valor && !(cf3j_clave === 'modulo' && cf3j_valor === cf3j_props.moduloDefecto)));

const filtrar = () => {
    router.get(route('seguimiento.index'), parametros(cf3j_filtros), { preserveState: true, preserveScroll: true, replace: true });
};

// Se exporta lo que se ve: los filtros ya aplicados, sin la paginación
const cf3j_parametrosExportar = computed(() => parametros({ ...cf3j_props.filtros, por_pagina: '' }));

// Al editar, los campos que cambiaron; al cerrar, si fue manual o automático; en lo demás, el motivo
const resumenCampos = (cf3j_registro) => {
    if (cf3j_registro.accion === 'EDITAR') return cf3j_registro.campos.join(', ');

    return cf3j_registro.tipo_cierre ? `Cierre ${cf3j_registro.tipo_cierre.toLowerCase()}` : cf3j_registro.motivo;
};
</script>

<template>
    <AppLayout titulo="Seguimiento" subtitulo="Quién cambió los comprobantes y las gestiones">
        <template #acciones>
            <BotonExportar v-if="can('seguimiento.exportar')" ruta="seguimiento.exportar" :parametros="cf3j_parametrosExportar" :formatos="['xlsx', 'pdf']" />
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-wrap gap-2 *:min-w-60 *:flex-1">
                    <CampoBusqueda v-model="cf3j_filtros.buscar" placeholder="Nro. Doc. o gestión" @buscar="filtrar" />
                    <select v-model="cf3j_filtros.modulo" class="select" aria-label="Módulo" @change="filtrar">
                        <option v-for="(cf3j_etiqueta, cf3j_clave) in modulos" :key="cf3j_clave" :value="cf3j_clave">{{ cf3j_etiqueta }}</option>
                    </select>
                    <select v-model="cf3j_filtros.usuario" class="select" aria-label="Usuario" @change="filtrar">
                        <option value="">Todos los usuarios</option>
                        <option v-for="cf3j_usuario in usuarios" :key="cf3j_usuario.valor" :value="cf3j_usuario.valor">{{ cf3j_usuario.nombre }}</option>
                    </select>
                    <select v-model="cf3j_filtros.accion" class="select" aria-label="Acción" @change="filtrar">
                        <option value="">Todas las acciones</option>
                        <option v-for="(cf3j_etiqueta, cf3j_clave) in acciones" :key="cf3j_clave" :value="cf3j_clave">{{ cf3j_etiqueta }}</option>
                    </select>
                    <label class="input">
                        <span class="label">Desde</span>
                        <input v-model="cf3j_filtros.desde" type="date" @change="filtrar" />
                    </label>
                    <label class="input">
                        <span class="label">Hasta</span>
                        <input v-model="cf3j_filtros.hasta" type="date" @change="filtrar" />
                    </label>
                </div>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th class="w-12">N°</th>
                                <th>Fecha y hora</th>
                                <th>Usuario</th>
                                <th>Acción</th>
                                <th>Afectado</th>
                                <th>Qué cambió o motivo</th>
                                <th class="text-right">Ver</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(cf3j_registro, cf3j_indice) in registros.data" :key="cf3j_registro.id">
                                <td class="text-base-content/60">{{ registros.from + cf3j_indice }}</td>
                                <td class="whitespace-nowrap">{{ cf3j_registro.fecha_hora }}</td>
                                <td>{{ cf3j_registro.usuario }}</td>
                                <td>
                                    <span class="badge badge-soft badge-sm whitespace-nowrap" :class="COLORES_ACCION_SEGUIMIENTO[cf3j_registro.accion]">{{ cf3j_registro.accion_texto }}</span>
                                </td>
                                <td>
                                    <span class="font-medium">{{ cf3j_registro.referencia }}</span>
                                    <span class="block text-xs text-base-content/60">
                                        {{ cf3j_registro.tabla }}<template v-if="cf3j_registro.gestion"> · Gestión {{ cf3j_registro.gestion }}</template>
                                    </span>
                                </td>
                                <td class="max-w-md">{{ resumenCampos(cf3j_registro) || '—' }}</td>
                                <td class="text-right">
                                    <Link :href="route('seguimiento.show', cf3j_registro.id)" class="btn btn-ghost btn-sm btn-square" :class="COLORES_ACCION.ver" title="Ver antes y después">
                                        <Eye class="size-4" />
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="registros.data.length === 0">
                                <td colspan="7" class="text-center text-base-content/60 py-8">No hay acciones con estos filtros.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Paginacion :datos="registros" />
            </div>
        </div>
    </AppLayout>
</template>
