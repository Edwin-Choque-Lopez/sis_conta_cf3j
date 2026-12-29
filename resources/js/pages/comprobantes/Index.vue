<script setup>
// Listado de comprobantes de una gestión (la en curso o la anterior; ComprobanteController@index): búsqueda, filtros, paginación y acciones
import { COLORES_ACCION } from '@/utils/coloresAcciones';
import { reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Ban, Building2, Copy, Eye, FileCheck, FileText, Lock, Pencil, Plus, Printer, Upload, User } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoBusqueda from '@/components/ui/CampoBusqueda.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import ModalAnular from '@/components/comprobantes/ModalAnular.vue';
import ModalEscaneado from '@/components/comprobantes/ModalEscaneado.vue';
import { ESTILOS_TIPO } from '@/components/comprobantes/tiposComprobante';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    comprobantes: { type: Object, required: true }, // paginate() de Laravel
    filtros: { type: Object, default: () => ({}) },
    gestion: { type: Number, required: true },
    gestionCerrada: { type: Boolean, default: false },
    gestiones: { type: Array, required: true }, // [{ anio, cerrada }]: la en curso y la anterior
    tipos: { type: Object, required: true },
    meses: { type: Object, required: true }, // meses transcurridos de la gestión (los doce en la anterior)
});

const { can } = usePermission();

const cf3j_filtros = reactive({
    buscar: cf3j_props.filtros.buscar ?? '',
    tipo: cf3j_props.filtros.tipo ?? '',
    estado: cf3j_props.filtros.estado ?? '',
    mes: cf3j_props.filtros.mes ?? '',
    gestion: String(cf3j_props.gestion),
    por_pagina: cf3j_props.filtros.por_pagina ?? '',
});

// Comprobante que se está anulando (null: modal cerrado)
const cf3j_anulando = ref(null);

// Comprobante al que se sube el escaneado (null: modal cerrado)
const cf3j_subiendo = ref(null);

// Etiqueta corta y color de cada tipo

// Envía solo los filtros con valor
const filtrar = () => {
    const cf3j_parametros = Object.fromEntries(Object.entries(cf3j_filtros).filter(([, cf3j_valor]) => cf3j_valor));
    router.get(route('comprobantes.index'), cf3j_parametros, { preserveState: true, preserveScroll: true, replace: true });
};

// Al cambiar de gestión, el mes elegido puede no existir en la otra: se limpia
const cambiarGestion = () => {
    cf3j_filtros.mes = '';
    filtrar();
};

const anular = (cf3j_comprobante) => {
    cf3j_anulando.value = { id: cf3j_comprobante.id, titulo: `${cf3j_props.tipos[cf3j_comprobante.tipo_comprobante]} N° ${cf3j_comprobante.numero}` };
};
</script>

<template>
    <AppLayout titulo="Comprobantes" :subtitulo="`Gestión ${gestion}${gestionCerrada ? ' (cerrada)' : ''}: ingresos, egresos y traspasos`">
        <template #acciones>
            <Link v-if="can('comprobantes.crear')" :href="route('comprobantes.create')" class="btn btn-primary">
                <Plus class="size-4" /> Nuevo comprobante
            </Link>
        </template>

        <!-- Gestión cerrada: solo consulta -->
        <div v-if="gestionCerrada" role="alert" class="alert alert-warning alert-soft mb-4">
            <Lock class="size-5" />
            <span>La gestión {{ gestion }} está cerrada: sus comprobantes solo se consultan e imprimen.</span>
        </div>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-col lg:flex-row gap-3 lg:items-center">
                    <CampoBusqueda v-model="cf3j_filtros.buscar" placeholder="Nro. Doc. (1-070001), glosa, NIT/CI o nombre" @buscar="filtrar" />

                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-2 lg:ms-auto">
                        <select v-model="cf3j_filtros.gestion" class="select" aria-label="Gestión" @change="cambiarGestion">
                            <option v-for="cf3j_opcion in gestiones" :key="cf3j_opcion.anio" :value="String(cf3j_opcion.anio)">
                                Gestión {{ cf3j_opcion.anio }}{{ cf3j_opcion.cerrada ? ' (cerrada)' : '' }}
                            </option>
                        </select>
                        <select v-model="cf3j_filtros.tipo" class="select" @change="filtrar">
                            <option value="">Todos los tipos</option>
                            <option v-for="(cf3j_etiqueta, cf3j_valor) in tipos" :key="cf3j_valor" :value="cf3j_valor">{{ cf3j_etiqueta }}</option>
                        </select>
                        <select v-model="cf3j_filtros.mes" class="select" @change="filtrar">
                            <option value="">Todos los meses</option>
                            <option v-for="(cf3j_nombre, cf3j_numero) in meses" :key="cf3j_numero" :value="String(cf3j_numero)">{{ cf3j_nombre }}</option>
                        </select>
                        <select v-model="cf3j_filtros.estado" class="select" @change="filtrar">
                            <option value="">Vigentes y anulados</option>
                            <option value="VIGENTE">Solo vigentes</option>
                            <option value="ANULADO">Solo anulados</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th class="w-12">N°</th>
                                <th>Tipo</th>
                                <th>Nro. Doc.</th>
                                <th>Fecha</th>
                                <th>Para</th>

                                <th class="text-right">Total</th>
                                <th class="text-center">Estado</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(cf3j_comprobante, cf3j_indice) in comprobantes.data" :key="cf3j_comprobante.id" :class="{ 'opacity-60': cf3j_comprobante.estado === 'ANULADO' }">
                                <td class="text-base-content/60">{{ comprobantes.from + cf3j_indice }}</td>
                                <td>
                                    <span class="badge badge-soft badge-sm whitespace-nowrap" :class="ESTILOS_TIPO[cf3j_comprobante.tipo_comprobante]?.badge">
                                        {{ tipos[cf3j_comprobante.tipo_comprobante].replace('Comprobante de ', '') }}
                                    </span>
                                    <span v-if="cf3j_comprobante.clase_asiento" class="badge badge-neutral badge-soft badge-sm ml-1">{{ cf3j_comprobante.clase_asiento }}</span>
                                </td>
                                <td>
                                    <Link :href="route('comprobantes.show', cf3j_comprobante.id)" class="font-mono link link-hover">{{ cf3j_comprobante.numero }}</Link>
                                    <FileCheck v-if="cf3j_comprobante.tiene_escaneado" class="inline size-4 ml-1 text-success" aria-label="Escaneado subido" title="Escaneado subido" />
                                </td>
                                <td class="whitespace-nowrap">{{ cf3j_comprobante.fecha }}</td>
                                <td>
                                    <span class="flex items-center gap-2">
                                        <User v-if="cf3j_comprobante.destinatario.tipo === 'personal'" class="size-4 shrink-0 opacity-60" title="Personal" />
                                        <Building2 v-else class="size-4 shrink-0 opacity-60" title="Entidad" />
                                        {{ cf3j_comprobante.destinatario.nombre }}
                                    </span>
                                </td>

                                <td class="text-right font-mono whitespace-nowrap">{{ cf3j_comprobante.total }} <span class="text-xs opacity-60">{{ cf3j_comprobante.moneda }}</span></td>
                                <td class="text-center">
                                    <span class="badge badge-sm" :class="cf3j_comprobante.estado === 'ANULADO' ? 'badge-error badge-soft' : 'badge-success badge-soft'">
                                        {{ cf3j_comprobante.estado === 'ANULADO' ? 'Anulado' : 'Vigente' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <Link :href="route('comprobantes.show', cf3j_comprobante.id)" class="btn btn-ghost btn-sm btn-square" :class="COLORES_ACCION.ver" title="Ver">
                                            <Eye class="size-4" />
                                        </Link>
                                        <Link
                                            v-if="cf3j_comprobante.modificable && can('comprobantes.editar')"
                                            :href="route('comprobantes.edit', cf3j_comprobante.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.editar"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <Link
                                            v-if="can('comprobantes.copiar') && can('comprobantes.crear')"
                                            :href="route('comprobantes.copiar', cf3j_comprobante.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.copiar"
                                            title="Copiar"
                                        >
                                            <Copy class="size-4" />
                                        </Link>
                                        <!-- Escaneado firmado: verlo si ya se subió, o subirlo -->
                                        <a
                                            v-if="cf3j_comprobante.tiene_escaneado && can('comprobantes_escaneados.ver')"
                                            :href="route('comprobantes.escaneado.ver', cf3j_comprobante.id)"
                                            target="_blank"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.documento"
                                            title="Ver escaneado"
                                        >
                                            <FileText class="size-4" />
                                        </a>
                                        <button
                                            v-else-if="!cf3j_comprobante.tiene_escaneado && !gestionCerrada && can('comprobantes_escaneados.subir')"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.subir"
                                            title="Subir escaneado"
                                            @click="cf3j_subiendo = { id: cf3j_comprobante.id, titulo: `${tipos[cf3j_comprobante.tipo_comprobante]} N° ${cf3j_comprobante.numero}`, reemplazar: false }"
                                        >
                                            <Upload class="size-4" />
                                        </button>
                                        <a
                                            v-if="can('comprobantes.imprimir')"
                                            :href="route('comprobantes.pdf', cf3j_comprobante.id)"
                                            target="_blank"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="COLORES_ACCION.documento"
                                            title="Imprimir PDF"
                                        >
                                            <Printer class="size-4" />
                                        </a>
                                        <button
                                            v-if="cf3j_comprobante.modificable && can('comprobantes.anular')"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square" :class="COLORES_ACCION.eliminar"
                                            title="Anular"
                                            @click="anular(cf3j_comprobante)"
                                        >
                                            <Ban class="size-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="comprobantes.data.length === 0">
                                <td colspan="9" class="text-center text-base-content/60 py-8">No hay comprobantes en la gestión {{ gestion }} con estos filtros.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Paginacion :datos="comprobantes" />
            </div>
        </div>

        <ModalAnular :comprobante="cf3j_anulando" @cerrar="cf3j_anulando = null" />
        <ModalEscaneado :comprobante="cf3j_subiendo" @cerrar="cf3j_subiendo = null" />
    </AppLayout>
</template>
